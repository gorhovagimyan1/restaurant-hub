<?php

namespace Tests\Feature\Dashboard;

use App\Enums\Role;
use App\Enums\TableStatus;
use App\Events\RestaurantActivity;
use App\Models\Category;
use App\Models\Menu;
use App\Models\Order;
use App\Models\Product;
use App\Models\Restaurant;
use App\Models\RestaurantSettings;
use App\Models\RestaurantTable;
use App\Models\TableQrCode;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Broadcast;
use Illuminate\Support\Facades\Event;
use Tests\TestCase;

/**
 * Live boards: every change the kitchen / orders board shows is pushed over
 * the WebSocket the moment it happens, and only the restaurant's own staff
 * can listen in.
 */
class LiveBoardBroadcastTest extends TestCase
{
    use RefreshDatabase;

    private Restaurant $restaurant;

    private User $waiter;

    private RestaurantTable $table;

    private TableQrCode $qr;

    private Product $burger;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesAndPermissionsSeeder::class);

        $this->restaurant = Restaurant::factory()->create(['is_active' => true]);
        RestaurantSettings::create([
            'restaurant_id' => $this->restaurant->id,
            'currency' => 'AMD',
            'tax_percentage' => 0,
            'service_charge' => 0,
            'allow_guest_orders' => true,
            'enable_waiter_call' => true,
            'enable_bill_request' => true,
        ]);

        $this->waiter = $this->staff($this->restaurant, Role::Waiter);

        $this->table = $this->restaurant->tables()->create([
            'name' => 'Table 1', 'capacity' => 4, 'status' => TableStatus::Available,
        ]);
        $this->qr = $this->table->qrCode()->create([]);

        $menu = Menu::factory()->create(['restaurant_id' => $this->restaurant->id]);
        $this->burger = Product::factory()->create([
            'category_id' => Category::factory()->create(['menu_id' => $menu->id])->id,
            'price' => 1000,
            'is_available' => true,
        ]);
    }

    private function staff(Restaurant $restaurant, Role $role): User
    {
        $user = User::factory()->create();
        $user->assignRole($role->value);
        $restaurant->users()->attach($user->id, ['is_active' => true, 'joined_at' => now()]);

        return $user;
    }

    private function sessionToken(): string
    {
        return $this->postJson("/api/public/tables/{$this->qr->token}/session")->json('data.session_token');
    }

    private function placeOrder(): Order
    {
        $this->postJson("/api/public/tables/{$this->qr->token}/orders", [
            'session_token' => $this->sessionToken(),
            'items' => [['product_id' => $this->burger->id, 'quantity' => 1]],
        ])->assertCreated();

        return Order::latest('id')->firstOrFail();
    }

    private function assertPushed(string $type = RestaurantActivity::ORDERS): void
    {
        Event::assertDispatched(
            RestaurantActivity::class,
            fn (RestaurantActivity $e) => $e->restaurantId === $this->restaurant->id && $e->type === $type,
        );
    }

    /* ---------------- What gets pushed ---------------- */

    public function test_a_new_order_is_pushed_to_the_boards(): void
    {
        Event::fake([RestaurantActivity::class]);

        $this->placeOrder();

        $this->assertPushed();
    }

    public function test_status_changes_are_pushed(): void
    {
        $order = $this->placeOrder();
        Event::fake([RestaurantActivity::class]);

        $this->actingAs($this->waiter, 'sanctum')
            ->patchJson("/api/dashboard/orders/{$order->id}/status", ['status' => 'preparing'])
            ->assertOk();
        $this->assertPushed();

        Event::fake([RestaurantActivity::class]);
        $item = $order->items()->firstOrFail();
        $this->actingAs($this->waiter, 'sanctum')
            ->patchJson("/api/dashboard/order-items/{$item->id}/status", ['status' => 'ready'])
            ->assertOk();
        $this->assertPushed();
    }

    public function test_waiter_calls_and_settling_are_pushed(): void
    {
        $this->placeOrder();
        Event::fake([RestaurantActivity::class]);

        $this->postJson("/api/public/tables/{$this->qr->token}/call-waiter", [
            'session_token' => $this->table->openSession()->first()->session_token,
        ])->assertOk();
        $this->assertPushed(RestaurantActivity::SERVICE_CALLS);

        Event::fake([RestaurantActivity::class]);
        $this->actingAs($this->waiter, 'sanctum')
            ->postJson("/api/dashboard/tables/{$this->table->id}/settle")
            ->assertOk();
        $this->assertPushed();
    }

    public function test_a_failing_broadcast_never_fails_the_order(): void
    {
        Broadcast::shouldReceive('queue')->andThrow(new \RuntimeException('Reverb is down'));

        $this->placeOrder();

        $this->assertSame(1, Order::count());
    }

    /* ---------------- Who may listen ---------------- */

    public function test_the_boards_learn_their_channel(): void
    {
        $this->actingAs($this->waiter, 'sanctum')
            ->getJson('/api/dashboard/realtime')
            ->assertOk()
            ->assertJsonPath('data.channel', "restaurant.{$this->restaurant->id}");
    }

    public function test_only_the_restaurants_own_staff_may_join_its_channel(): void
    {
        $channel = "restaurant.{$this->restaurant->id}";
        $other = Restaurant::factory()->create(['is_active' => true]);
        $outsider = $this->staff($other, Role::Waiter);

        $this->assertTrue($this->authorise($this->waiter, $channel));
        $this->assertFalse($this->authorise($outsider, $channel));
        $this->assertTrue($this->authorise($outsider, "restaurant.{$other->id}"));
    }

    /**
     * Run the channel's own authorisation callback (routes/channels.php) the
     * way the /broadcasting/auth endpoint does. The test broadcaster is "null",
     * which skips the check, so ask a real broadcaster instead.
     */
    private function authorise(User $user, string $channel): bool
    {
        config([
            'broadcasting.default' => 'reverb',
            'broadcasting.connections.reverb' => [
                'driver' => 'reverb', 'key' => 'key', 'secret' => 'secret', 'app_id' => 'app',
                'options' => ['host' => 'localhost', 'port' => 8080, 'scheme' => 'http', 'useTLS' => false],
            ],
        ]);
        Broadcast::forgetDrivers();
        require base_path('routes/channels.php');

        return $this->actingAs($user, 'sanctum')
            ->postJson('/api/broadcasting/auth', ['socket_id' => '1234.5678', 'channel_name' => "private-{$channel}"])
            ->isOk();
    }
}

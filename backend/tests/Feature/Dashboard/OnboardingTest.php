<?php

namespace Tests\Feature\Dashboard;

use App\Enums\OrderStatus;
use App\Enums\Role;
use App\Enums\TableStatus;
use App\Models\Category;
use App\Models\Menu;
use App\Models\Product;
use App\Models\Restaurant;
use App\Models\RestaurantTable;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class OnboardingTest extends TestCase
{
    use RefreshDatabase;

    private Restaurant $restaurant;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesAndPermissionsSeeder::class);
        $this->restaurant = Restaurant::factory()->create(['is_active' => true]);
        $this->owner = $this->member(Role::RestaurantOwner);
    }

    private function member(Role $role): User
    {
        $user = User::factory()->create();
        $user->assignRole($role->value);
        $this->restaurant->users()->attach($user->id, ['is_active' => true, 'joined_at' => now()]);

        return $user;
    }

    private function table(): RestaurantTable
    {
        // As TableController does: every table gets its QR code on creation.
        $table = $this->restaurant->tables()->create(['name' => 'T1', 'capacity' => 4, 'status' => TableStatus::Available]);
        $table->qrCode()->create([]);

        return $table;
    }

    private function product(): Product
    {
        $menu = Menu::factory()->create(['restaurant_id' => $this->restaurant->id]);
        $category = Category::factory()->create(['menu_id' => $menu->id]);

        return Product::factory()->create(['category_id' => $category->id, 'is_available' => true]);
    }

    private function onboarding()
    {
        return $this->actingAs($this->owner)->getJson('/api/dashboard/onboarding')->assertOk();
    }

    public function test_a_new_restaurant_starts_with_nothing_done(): void
    {
        $this->onboarding()
            ->assertJsonPath('data.steps', ['menu' => false, 'tables' => false, 'qr' => false, 'order' => false])
            ->assertJsonPath('data.completed', 0)
            ->assertJsonPath('data.total', 4)
            ->assertJsonPath('data.dismissed', false)
            ->assertJsonPath('data.test_table_token', null);
    }

    public function test_steps_tick_off_from_the_restaurants_data(): void
    {
        $this->product();
        $table = $this->table();

        $this->onboarding()
            ->assertJsonPath('data.steps.menu', true)
            ->assertJsonPath('data.steps.tables', true)
            ->assertJsonPath('data.steps.qr', false)
            ->assertJsonPath('data.test_table_token', $table->qrCode->token);
        $this->assertNotEmpty($table->qrCode->token);

        $this->actingAs($this->owner)->postJson('/api/dashboard/onboarding/qr_printed')->assertOk()
            ->assertJsonPath('data.steps.qr', true)
            ->assertJsonPath('data.completed', 3);

        $this->restaurant->orders()->create([
            'restaurant_table_id' => $table->id,
            'status' => OrderStatus::Pending->value,
            'subtotal' => 0, 'tax' => 0, 'service_charge' => 0, 'total' => 0,
        ]);

        $this->onboarding()->assertJsonPath('data.steps.order', true)->assertJsonPath('data.completed', 4);
    }

    public function test_an_order_means_the_qr_codes_are_out_too(): void
    {
        $table = $this->table();
        $this->restaurant->orders()->create([
            'restaurant_table_id' => $table->id,
            'status' => OrderStatus::Pending->value,
            'subtotal' => 0, 'tax' => 0, 'service_charge' => 0, 'total' => 0,
        ]);

        $this->onboarding()->assertJsonPath('data.steps.qr', true);
    }

    public function test_the_owner_can_hide_the_checklist_and_it_stays_hidden(): void
    {
        $this->actingAs($this->owner)->postJson('/api/dashboard/onboarding/dismissed')->assertOk()
            ->assertJsonPath('data.dismissed', true);

        $this->onboarding()->assertJsonPath('data.dismissed', true);
    }

    public function test_only_known_steps_can_be_marked(): void
    {
        $this->actingAs($this->owner)->postJson('/api/dashboard/onboarding/order')->assertNotFound();
    }

    public function test_another_restaurant_has_its_own_checklist(): void
    {
        $this->actingAs($this->owner)->postJson('/api/dashboard/onboarding/dismissed')->assertOk();

        $other = Restaurant::factory()->create(['is_active' => true]);
        $stranger = User::factory()->create();
        $stranger->assignRole(Role::RestaurantOwner->value);
        $other->users()->attach($stranger->id, ['is_active' => true, 'joined_at' => now()]);

        $this->actingAs($stranger)->getJson('/api/dashboard/onboarding')->assertOk()
            ->assertJsonPath('data.dismissed', false);
    }

    public function test_an_example_menu_can_be_added_in_three_languages(): void
    {
        $this->restaurant->update(['currency' => 'AMD']);

        $this->actingAs($this->owner)->postJson('/api/dashboard/onboarding/sample-menu')
            ->assertCreated()
            ->assertJsonPath('data.steps.menu', true)
            ->assertJsonPath('data.has_sample_menu', true);

        $this->assertSame(6, $this->restaurant->categories()->count());
        $this->assertSame(12, $this->restaurant->products()->where('is_available', true)->count());

        $fries = $this->restaurant->products()->where('name', 'Truffle Fries')->sole();
        $this->assertEquals(2200, $fries->price);
        $this->assertNotEmpty($fries->translations['ru']['name']);
        $this->assertNotEmpty($fries->translations['hy']['name']);
        $this->assertNotNull($fries->images()->first());

        // Drinks go to the bar screen, food to the kitchen.
        $this->assertSame('bar', $this->restaurant->categories()->where('name', 'Hot Drinks')->sole()->prep_station->value);
        $this->assertSame('kitchen', $this->restaurant->categories()->where('name', 'Starters')->sole()->prep_station->value);
    }

    public function test_example_prices_follow_the_restaurants_currency(): void
    {
        $this->restaurant->update(['currency' => 'USD']);

        $this->actingAs($this->owner)->postJson('/api/dashboard/onboarding/sample-menu')->assertCreated();

        // 2200 AMD is about 5.64 USD: shown as 5.50.
        $this->assertEquals(5.5, $this->restaurant->products()->where('name', 'Truffle Fries')->sole()->price);
    }

    public function test_the_example_menu_is_added_once(): void
    {
        $this->actingAs($this->owner)->postJson('/api/dashboard/onboarding/sample-menu')->assertCreated();
        $this->actingAs($this->owner)->postJson('/api/dashboard/onboarding/sample-menu')->assertStatus(409);

        $this->assertSame(12, $this->restaurant->products()->count());
    }

    public function test_removing_the_example_menu_keeps_the_owners_own_dishes_and_past_orders(): void
    {
        $own = $this->product();
        $this->actingAs($this->owner)->postJson('/api/dashboard/onboarding/sample-menu')->assertCreated();

        $sampleDish = $this->restaurant->products()->where('name', 'Tiramisu')->sole();
        $table = $this->table();
        $order = $this->restaurant->orders()->create([
            'restaurant_table_id' => $table->id,
            'status' => OrderStatus::Completed->value,
            'subtotal' => 2700, 'tax' => 0, 'service_charge' => 0, 'total' => 2700,
        ]);
        $order->items()->create([
            'product_id' => $sampleDish->id, 'product_name' => 'Tiramisu',
            'quantity' => 1, 'unit_price' => 2700, 'total_price' => 2700,
        ]);

        $this->actingAs($this->owner)->deleteJson('/api/dashboard/onboarding/sample-menu')->assertOk()
            ->assertJsonPath('data.has_sample_menu', false);

        $this->assertSame([$own->id], $this->restaurant->products()->pluck('id')->all());
        $this->assertSame(1, $order->items()->count());
    }

    public function test_staff_without_menu_rights_cannot_add_the_example_menu(): void
    {
        $waiter = $this->member(Role::Waiter);

        $this->actingAs($waiter)->postJson('/api/dashboard/onboarding/sample-menu')->assertForbidden();
    }
}

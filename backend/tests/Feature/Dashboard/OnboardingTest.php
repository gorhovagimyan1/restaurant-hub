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
}

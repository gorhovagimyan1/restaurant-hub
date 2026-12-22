<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Enums\TableStatus;
use App\Models\Category;
use App\Models\Menu;
use App\Models\Product;
use App\Models\Restaurant;
use App\Models\RestaurantSettings;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class SecurityHardeningTest extends TestCase
{
    use RefreshDatabase;

    private Restaurant $restaurant;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);

        $this->restaurant = Restaurant::factory()->create(['is_active' => true, 'timezone' => 'Asia/Yerevan']);
        RestaurantSettings::create([
            'restaurant_id' => $this->restaurant->id, 'currency' => 'AMD',
            'tax_percentage' => 0, 'service_charge' => 0, 'allow_guest_orders' => true,
        ]);
        $this->owner = $this->member(Role::RestaurantOwner);
    }

    private function member(Role $role): User
    {
        $user = User::factory()->create();
        $user->assignRole($role->value);
        $this->restaurant->users()->attach($user->id, ['is_active' => true, 'joined_at' => now()]);

        return $user;
    }

    /** A table with an open dining session; returns [qr token, session token]. */
    private function seatedTable(): array
    {
        $table = $this->restaurant->tables()->create(['name' => 'T1', 'capacity' => 2, 'status' => TableStatus::Available]);
        $qr = $table->qrCode()->create([]);
        $session = $this->postJson("/api/public/tables/{$qr->token}/session")->assertSuccessful()->json('data.session_token');

        return [$qr->token, $session];
    }

    private function product(bool $categoryActive = true, bool $menuActive = true): Product
    {
        $menu = Menu::factory()->create(['restaurant_id' => $this->restaurant->id, 'is_active' => $menuActive]);
        $category = Category::factory()->create(['menu_id' => $menu->id, 'is_active' => $categoryActive]);

        return Product::factory()->create(['category_id' => $category->id, 'price' => 1000, 'is_available' => true]);
    }

    private function order(string $qr, string $session, Product $product)
    {
        return $this->postJson("/api/public/tables/{$qr}/orders", [
            'session_token' => $session,
            'items' => [['product_id' => $product->id, 'quantity' => 1]],
        ]);
    }

    // --- Guest ordering -----------------------------------------------------

    public function test_a_dish_in_a_hidden_category_cannot_be_ordered(): void
    {
        [$qr, $session] = $this->seatedTable();

        $this->order($qr, $session, $this->product(categoryActive: false))->assertStatus(422);
        $this->order($qr, $session, $this->product(menuActive: false))->assertStatus(422);
        $this->order($qr, $session, $this->product())->assertCreated();
    }

    public function test_orders_are_refused_outside_opening_hours_once_hours_are_set(): void
    {
        [$qr, $session] = $this->seatedTable();
        $product = $this->product();

        // Every day 10:00–22:00; it is 23:30 in Yerevan.
        foreach (range(1, 7) as $dow) {
            $this->restaurant->businessHours()->create(['day_of_week' => $dow, 'is_closed' => false, 'open_time' => '10:00', 'close_time' => '22:00']);
        }
        $this->travelTo(Carbon::parse('2026-12-22 23:30', 'Asia/Yerevan'));

        $this->order($qr, $session, $product)
            ->assertStatus(422)
            ->assertJsonPath('message', 'The restaurant is closed right now, so it cannot take orders.');

        $this->travelTo(Carbon::parse('2026-12-23 12:00', 'Asia/Yerevan'));
        $this->order($qr, $session, $product)->assertCreated();
    }

    // --- Suspension ---------------------------------------------------------

    public function test_a_suspended_restaurant_is_locked_out_of_its_dashboard(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole(Role::SuperAdmin->value);
        $this->owner->createToken('phone');

        $this->actingAs($admin, 'sanctum')
            ->patchJson("/api/admin/restaurants/{$this->restaurant->uuid}/status", ['status' => 'suspended'])
            ->assertOk();

        // Signed out everywhere...
        $this->assertSame(0, $this->owner->tokens()->count());

        // ...can't sign back in...
        $this->postJson('/api/auth/login', ['email' => $this->owner->email, 'password' => 'password'])
            ->assertForbidden();

        // ...and any request still made is refused with a code the app understands.
        $this->actingAs($this->owner->fresh(), 'sanctum')
            ->getJson('/api/dashboard/onboarding')
            ->assertForbidden()
            ->assertJsonPath('errors.code', 'restaurant_suspended');
    }

    // --- Employees ------------------------------------------------------------

    public function test_a_manager_cannot_create_or_manage_other_managers(): void
    {
        $manager = $this->member(Role::RestaurantManager);
        $otherManager = $this->member(Role::RestaurantManager);
        $waiter = $this->member(Role::Waiter);

        $this->actingAs($manager, 'sanctum');

        $this->postJson('/api/dashboard/employees', [
            'first_name' => 'New', 'last_name' => 'Boss', 'email' => 'boss@example.test', 'role' => 'restaurant-manager',
        ])->assertForbidden();

        $this->putJson("/api/dashboard/employees/{$otherManager->uuid}", ['role' => 'waiter', 'is_active' => false])->assertForbidden();
        $this->deleteJson("/api/dashboard/employees/{$otherManager->uuid}")->assertForbidden();

        // Promoting a waiter to manager is the owner's call too; ordinary staff changes are fine.
        $this->putJson("/api/dashboard/employees/{$waiter->uuid}", ['role' => 'restaurant-manager', 'is_active' => true])->assertForbidden();
        $this->putJson("/api/dashboard/employees/{$waiter->uuid}", ['role' => 'kitchen-staff', 'is_active' => true])->assertOk();

        // The owner can.
        $this->actingAs($this->owner, 'sanctum')
            ->putJson("/api/dashboard/employees/{$otherManager->uuid}", ['role' => 'waiter', 'is_active' => true])
            ->assertOk();
    }

    // --- Account takeover -------------------------------------------------------

    public function test_changing_the_email_needs_the_current_password(): void
    {
        $this->actingAs($this->owner, 'sanctum');
        $details = ['first_name' => 'A', 'last_name' => 'B', 'phone' => null];

        $this->putJson('/api/auth/profile', $details + ['email' => 'attacker@example.test'])
            ->assertStatus(422)->assertJsonValidationErrors('current_password');

        $this->putJson('/api/auth/profile', $details + ['email' => 'attacker@example.test', 'current_password' => 'wrong'])
            ->assertStatus(422)->assertJsonValidationErrors('current_password');

        $this->putJson('/api/auth/profile', $details + ['email' => 'new@example.test', 'current_password' => 'password'])
            ->assertOk();

        // Same email, other fields: no password needed.
        $this->putJson('/api/auth/profile', ['first_name' => 'C', 'last_name' => 'D', 'phone' => null, 'email' => 'NEW@example.test'])
            ->assertOk();
    }

    public function test_password_reset_gives_one_answer_for_unknown_and_bad_tokens(): void
    {
        $unknown = $this->postJson('/api/auth/reset-password', [
            'email' => 'nobody@example.test', 'token' => 'x', 'password' => 'NewPass1!x', 'password_confirmation' => 'NewPass1!x',
        ])->assertStatus(422)->json('errors.email.0');

        $badToken = $this->postJson('/api/auth/reset-password', [
            'email' => $this->owner->email, 'token' => 'x', 'password' => 'NewPass1!x', 'password_confirmation' => 'NewPass1!x',
        ])->assertStatus(422)->json('errors.email.0');

        $this->assertSame($unknown, $badToken);
    }

    public function test_a_super_admin_does_not_act_on_a_customers_restaurant(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole(Role::SuperAdmin->value);

        $this->actingAs($admin, 'sanctum')
            ->postJson('/api/dashboard/onboarding/sample-menu')
            ->assertStatus(422);

        $this->assertSame(0, $this->restaurant->categories()->count());
    }
}

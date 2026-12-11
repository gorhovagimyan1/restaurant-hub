<?php

namespace Tests\Feature\Billing;

use App\Enums\Role;
use App\Enums\SubscriptionStatus;
use App\Models\Restaurant;
use App\Models\RestaurantSettings;
use App\Models\User;
use Database\Seeders\PlansSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * BILLING_ENABLED=false: the platform is free. Nobody is locked out, and
 * nothing about plans or payments is reachable.
 */
class BillingDisabledTest extends TestCase
{
    use RefreshDatabase;

    private Restaurant $restaurant;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesAndPermissionsSeeder::class);
        $this->seed(PlansSeeder::class);

        $this->restaurant = Restaurant::factory()->create(['is_active' => true]);
        RestaurantSettings::create(['restaurant_id' => $this->restaurant->id]);

        $this->owner = User::factory()->create();
        $this->owner->assignRole(Role::RestaurantOwner->value);
        $this->restaurant->users()->attach($this->owner->id, ['is_active' => true, 'joined_at' => now()]);

        // A trial that ran out yesterday: with billing on, this owner is blocked.
        $this->restaurant->subscription()->delete();
        $this->restaurant->subscription()->create([
            'status' => SubscriptionStatus::Trialing,
            'trial_ends_at' => now()->subDay(),
        ]);

        config(['billing.enabled' => false]);
    }

    public function test_an_expired_trial_no_longer_blocks_the_dashboard(): void
    {
        foreach (['overview', 'products', 'tables', 'orders', 'settings'] as $path) {
            $this->actingAs($this->owner, 'sanctum')
                ->getJson("/api/dashboard/{$path}")
                ->assertOk();
        }
    }

    public function test_billing_endpoints_are_gone(): void
    {
        $this->actingAs($this->owner, 'sanctum')->getJson('/api/dashboard/subscription')->assertNotFound();
        $this->actingAs($this->owner, 'sanctum')->postJson('/api/dashboard/subscription/checkout')->assertNotFound();
        $this->postJson('/api/webhooks/stripe')->assertNotFound();

        $admin = User::factory()->create();
        $admin->assignRole(Role::SuperAdmin->value);
        $this->actingAs($admin, 'sanctum')->getJson('/api/admin/subscription-payments')->assertNotFound();
    }

    public function test_the_app_is_told_billing_is_off(): void
    {
        $user = $this->actingAs($this->owner, 'sanctum')->getJson('/api/auth/me')->assertOk();

        $user->assertJsonPath('data.features.billing', false);
        $this->assertNotContains('billing.manage', $user->json('data.permissions'));
        $this->assertContains('orders.view', $user->json('data.permissions'));
    }

    public function test_with_billing_on_nothing_changes(): void
    {
        config(['billing.enabled' => true]);

        $this->actingAs($this->owner, 'sanctum')->getJson('/api/dashboard/overview')->assertStatus(402);

        $user = $this->actingAs($this->owner, 'sanctum')->getJson('/api/auth/me')->assertOk();
        $user->assertJsonPath('data.features.billing', true);
        $this->assertContains('billing.manage', $user->json('data.permissions'));
    }
}

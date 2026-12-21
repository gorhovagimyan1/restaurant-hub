<?php

namespace Tests\Feature;

use App\Enums\Permission as PermissionEnum;
use App\Enums\Role as RoleEnum;
use App\Models\CategoryPreset;
use App\Models\Plan;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * A fresh database becomes usable on boot, and re-running never undoes what
 * a super-admin changed.
 */
class SeedReferenceDataTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_fresh_database_gets_everything_and_registration_works(): void
    {
        $this->artisan('app:seed-reference-data')->assertSuccessful();

        $this->assertSame(count(RoleEnum::cases()), Role::count());
        $this->assertSame(count(PermissionEnum::values()), Permission::count());
        $this->assertTrue(CategoryPreset::exists());
        $this->assertTrue(Plan::exists());

        $this->postJson('/api/auth/register', [
            'first_name' => 'Ani',
            'last_name' => 'Grigoryan',
            'email' => 'owner@example.test',
            'password' => 'Password-123',
            'password_confirmation' => 'Password-123',
            'restaurant_name' => 'Fresh Bistro',
        ])->assertCreated();
    }

    public function test_running_again_keeps_admin_edits(): void
    {
        $this->artisan('app:seed-reference-data')->assertSuccessful();

        // A super-admin takes reports away from managers and reprices a plan.
        $manager = Role::findByName(RoleEnum::RestaurantManager->value);
        $manager->revokePermissionTo(PermissionEnum::ViewReports->value);
        Plan::query()->update(['monthly_price' => 1]);

        $this->artisan('app:seed-reference-data')->assertSuccessful();

        $this->assertFalse($manager->fresh()->hasPermissionTo(PermissionEnum::ViewReports->value));
        $this->assertSame(1, (int) Plan::query()->value('monthly_price'));
    }

    public function test_a_newly_added_permission_reaches_the_roles_that_should_have_it(): void
    {
        $this->artisan('app:seed-reference-data')->assertSuccessful();

        // As if orders.view had just been introduced in a release.
        Permission::findByName(PermissionEnum::ViewOrders->value)->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $this->artisan('app:seed-reference-data')->assertSuccessful();

        $this->assertTrue(Role::findByName(RoleEnum::Waiter->value)->hasPermissionTo(PermissionEnum::ViewOrders->value));
        $this->assertTrue(Role::findByName(RoleEnum::RestaurantOwner->value)->hasPermissionTo(PermissionEnum::ViewOrders->value));
    }
}

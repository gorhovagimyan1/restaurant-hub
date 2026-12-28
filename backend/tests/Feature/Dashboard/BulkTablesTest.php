<?php

declare(strict_types=1);

namespace Tests\Feature\Dashboard;

use App\Enums\Role;
use App\Models\Restaurant;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class BulkTablesTest extends TestCase
{
    use RefreshDatabase;

    private Restaurant $restaurant;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        $this->restaurant = Restaurant::factory()->create(['is_active' => true]);
    }

    private function add(array $payload, Role $role = Role::RestaurantOwner): TestResponse
    {
        $user = User::factory()->create();
        $user->assignRole($role->value);
        $this->restaurant->users()->attach($user->id, ['is_active' => true, 'joined_at' => now()]);

        return $this->actingAs($user, 'sanctum')->postJson('/api/dashboard/tables/bulk', $payload);
    }

    public function test_it_creates_numbered_tables_each_with_its_own_qr_code(): void
    {
        $response = $this->add(['count' => 20, 'prefix' => 'Table', 'capacity' => 6])->assertCreated();

        $this->assertSame(array_map(fn ($n) => "Table {$n}", range(1, 20)), $response->json('data.*.name'));
        $this->assertCount(20, array_unique(array_filter($response->json('data.*.qr_token'))));
        $this->assertSame(20, $this->restaurant->tables()->where('capacity', 6)->count());
    }

    public function test_numbering_carries_on_after_the_highest_existing_table(): void
    {
        foreach (['Սեղան 2', 'Սեղան 7', 'Patio 30', 'Սեղան VIP'] as $name) {
            $this->restaurant->tables()->create(['name' => $name]);
        }
        Restaurant::factory()->create()->tables()->create(['name' => 'Սեղան 99']);

        $this->add(['count' => 2, 'prefix' => ' Սեղան '])
            ->assertCreated()
            ->assertJsonPath('data.*.name', ['Սեղան 8', 'Սեղան 9']);
    }

    public function test_it_rejects_too_many_tables_and_a_missing_name(): void
    {
        $this->add(['count' => 51, 'prefix' => ''])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['count', 'prefix']);

        $this->assertSame(0, $this->restaurant->tables()->count());
    }

    public function test_kitchen_staff_cannot_add_tables(): void
    {
        $this->add(['count' => 2, 'prefix' => 'Table'], Role::KitchenStaff)->assertForbidden();
    }
}

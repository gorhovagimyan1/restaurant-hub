<?php

namespace Database\Seeders;

use App\Enums\Role as RoleEnum;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        // Demo accounts all share the password "password": never on a real site.
        if (app()->environment('production', 'staging')) {
            $this->command?->error('Demo data is for local development only; refusing to seed '.app()->environment().'.');

            return;
        }

        $this->call(RolesAndPermissionsSeeder::class);
        $this->call(PlansSeeder::class);

        $admin = User::firstOrCreate(
            ['email' => 'admin@restaurant-hub.test'],
            [
                'first_name' => 'Super',
                'last_name' => 'Admin',
                'password' => Hash::make('password'),
                'email_verified_at' => now(),
                'is_active' => true,
            ]
        );

        $admin->assignRole(RoleEnum::SuperAdmin->value);

        $this->call(DemoRestaurantSeeder::class);
        $this->call(SecondRestaurantSeeder::class);
        $this->call(DemoTablesSeeder::class);
        $this->call(DemoStaffSeeder::class);
        $this->call(DemoTranslationsSeeder::class);
        // The category catalog; also links the demo categories to it.
        $this->call(CategoryPresetsSeeder::class);
    }
}

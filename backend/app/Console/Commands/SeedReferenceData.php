<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Enums\Permission as PermissionEnum;
use App\Models\CategoryPreset;
use App\Models\Plan;
use Database\Seeders\CategoryPresetsSeeder;
use Database\Seeders\PlansSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Console\Command;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * The data the app cannot work without — roles and permissions, the category
 * catalog, the plans on sale — filled in on every boot (see docker/start.sh),
 * so a brand-new database works without anyone remembering to seed it.
 *
 * Only ever adds what is missing. Role permissions edited under Admin → Roles,
 * presets and plan prices changed by a super-admin are left alone; the one
 * exception is a permission that did not exist until now, which is granted to
 * the roles that hold it by default.
 */
class SeedReferenceData extends Command
{
    protected $signature = 'app:seed-reference-data';

    protected $description = 'Create missing roles, permissions, category presets and plans (never overwrites edits)';

    public function handle(PermissionRegistrar $registrar): int
    {
        $registrar->forgetCachedPermissions();

        $existing = Permission::query()->pluck('name')->all();
        $newPermissions = array_values(array_diff(PermissionEnum::values(), $existing));
        foreach ($newPermissions as $name) {
            Permission::findOrCreate($name);
        }

        $createdRoles = [];
        foreach (RolesAndPermissionsSeeder::rolePermissions() as $name => $defaults) {
            $role = Role::query()->where('name', $name)->where('guard_name', 'web')->first();

            if ($role === null) {
                Role::findOrCreate($name)->syncPermissions($defaults);
                $createdRoles[] = $name;
            } elseif ($grant = array_values(array_intersect($defaults, $newPermissions))) {
                $role->givePermissionTo($grant);
            }
        }

        $registrar->forgetCachedPermissions();

        $this->line('Roles created: '.($createdRoles ? implode(', ', $createdRoles) : 'none'));
        $this->line('Permissions created: '.($newPermissions ? implode(', ', $newPermissions) : 'none'));

        if (CategoryPreset::query()->doesntExist()) {
            $this->callSilently('db:seed', ['--class' => CategoryPresetsSeeder::class, '--force' => true]);
            $this->line('Category catalog seeded.');
        }

        if (Plan::query()->doesntExist()) {
            $this->callSilently('db:seed', ['--class' => PlansSeeder::class, '--force' => true]);
            $this->line('Plans seeded.');
        }

        return self::SUCCESS;
    }
}

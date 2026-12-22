<?php

namespace Database\Seeders;

use App\Models\Permission;
use App\Models\Role;
use Illuminate\Database\Seeder;

class RolePermissionSeeder extends Seeder
{
    public function run(): void
    {
        $roles = [
            ['name' => 'admin', 'display_name' => 'Administrator', 'description' => 'Full platform governance and financial control'],
            ['name' => 'owner', 'display_name' => 'Owner', 'description' => 'List rental products, manage bookings and receive payouts'],
            ['name' => 'buyer', 'display_name' => 'Buyer', 'description' => 'Browse, book and rent products'],
        ];

        foreach ($roles as $roleData) {
            Role::updateOrCreate(['name' => $roleData['name']], $roleData);
        }

        $permissions = [
            ['name' => 'users.manage', 'module' => 'users', 'description' => 'Manage platform users'],
            ['name' => 'owners.verify', 'module' => 'owners', 'description' => 'Approve or reject owner KYC and accounts'],
            ['name' => 'products.moderate', 'module' => 'products', 'description' => 'Approve or reject product listings'],
            ['name' => 'products.manage_own', 'module' => 'products', 'description' => 'Create and manage own rental listings'],
            ['name' => 'bookings.manage_own', 'module' => 'bookings', 'description' => 'Create or manage own bookings'],
            ['name' => 'bookings.moderate', 'module' => 'bookings', 'description' => 'Administer all bookings and disputes'],
            ['name' => 'payouts.approve', 'module' => 'finance', 'description' => 'Approve or process owner payouts'],
            ['name' => 'settings.manage', 'module' => 'settings', 'description' => 'Modify platform settings'],
        ];

        $permissionIds = [];
        foreach ($permissions as $permData) {
            $perm = Permission::updateOrCreate(['name' => $permData['name']], $permData);
            $permissionIds[$perm->name] = $perm->id;
        }

        Role::where('name', 'admin')->first()?->permissions()->sync(array_values($permissionIds));
        Role::where('name', 'owner')->first()?->permissions()->sync([
            $permissionIds['products.manage_own'],
            $permissionIds['bookings.manage_own'],
        ]);
        Role::where('name', 'buyer')->first()?->permissions()->sync([
            $permissionIds['bookings.manage_own'],
        ]);
    }
}

<?php

namespace Database\Seeders;

use App\Enums\Scope;
use App\Models\Role;
use Illuminate\Database\Seeder;

/**
 * The starting roles. Safe to run again: roles an admin already edited are left alone.
 */
class RoleSeeder extends Seeder
{
    public function run(): void
    {
        $owner = Role::firstOrCreate(['name' => 'Owner'], [
            'description' => 'Full access to everything. Cannot be changed.',
            'permissions' => [],
            'scope' => Scope::All,
        ]);
        $owner->forceFill(['is_owner' => true])->save();

        $roles = [
            ['Manager', 'Runs day-to-day operations.', Scope::All, [
                'customers' => 'manage', 'suspend' => 'manage', 'packages' => 'manage',
                'network' => 'manage', 'upstream' => 'manage', 'billing' => 'manage',
                'refunds' => 'manage', 'settings' => 'view', 'staff' => 'manage', 'reports' => 'view',
                'activity' => 'view',
            ]],
            ['Billing officer', 'Invoices, payments and collections.', Scope::All, [
                'customers' => 'view', 'packages' => 'view', 'billing' => 'manage',
                'refunds' => 'view', 'reports' => 'view',
            ]],
            ['Support agent', 'Helps customers in their region.', Scope::Region, [
                'customers' => 'manage', 'suspend' => 'manage', 'packages' => 'view',
                'network' => 'view', 'billing' => 'view',
            ]],
            ['NOC engineer', 'Routers, bandwidth and upstream links.', Scope::All, [
                'customers' => 'view', 'suspend' => 'manage', 'network' => 'manage',
                'upstream' => 'manage', 'reports' => 'view',
            ]],
            ['Field technician', 'Installs and repairs connections.', Scope::Region, [
                'customers' => 'view', 'network' => 'view',
            ]],
            ['Cash collector', 'Records cash payments in their region.', Scope::Region, [
                'customers' => 'view', 'billing' => 'manage',
            ]],
            ['Reseller', 'Sells and manages their own customers.', Scope::Own, [
                'customers' => 'manage', 'packages' => 'view', 'billing' => 'view',
            ]],
        ];

        foreach ($roles as [$name, $description, $scope, $permissions]) {
            Role::firstOrCreate(['name' => $name], [
                'description' => $description,
                'permissions' => $permissions,
                'scope' => $scope,
            ]);
        }
    }
}

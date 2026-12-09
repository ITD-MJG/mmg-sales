<?php

use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

use function Pest\Laravel\seed;

uses(RefreshDatabase::class);

it('grants the leads dashboard to every role that can open the sales dashboard', function (): void {
    seed(RolesAndPermissionsSeeder::class);

    $salesOnly = Role::findOrCreate('Territory Lead', 'web');
    $salesOnly->givePermissionTo('view_sales_dashboard');

    $unrelated = Role::findOrCreate('Warehouse', 'web');
    Permission::findOrCreate('view_inventory', 'web');
    $unrelated->givePermissionTo('view_inventory');

    $migration = require database_path('migrations/2026_12_09_000002_grant_leads_dashboard_to_sales_dashboard_roles.php');
    $migration->up();

    expect($salesOnly->fresh()->hasPermissionTo('view_leads_dashboard'))->toBeTrue()
        ->and($unrelated->fresh()->hasPermissionTo('view_leads_dashboard'))->toBeFalse()
        ->and(Permission::where('name', 'view_leads_dashboard')->exists())->toBeTrue();
});

it('leaves grants untouched when the sales dashboard permission is absent', function (): void {
    seed(RolesAndPermissionsSeeder::class);

    Permission::where('name', 'view_sales_dashboard')->delete();

    $role = Role::findOrCreate('Territory Lead', 'web');

    $migration = require database_path('migrations/2026_12_09_000002_grant_leads_dashboard_to_sales_dashboard_roles.php');
    $migration->up();

    expect($role->fresh()->hasPermissionTo('view_leads_dashboard'))->toBeFalse();
});

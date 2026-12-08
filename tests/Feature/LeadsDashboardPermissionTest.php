<?php

use App\Filament\Pages\LeadsDashboard;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
});

test('the leads dashboard permission is seeded to the sales and marketing ladder', function () {
    expect(Permission::findByName('view_leads_dashboard'))->not->toBeNull();

    $roles = [
        'Sales Staff',
        'Sales Supervisor',
        'Area Sales Manager',
        'Regional Sales Manager',
        'Sales Manager',
        'Marketing Staff',
        'Marketing Manager',
        'Management Director',
    ];

    foreach ($roles as $name) {
        expect(Role::findByName($name)->hasPermissionTo('view_leads_dashboard'))
            ->toBeTrue("{$name} should be able to view the leads dashboard");
    }

    expect(Role::findByName('Logistics Staff')->hasPermissionTo('view_leads_dashboard'))->toBeFalse();
});

test('a user with sales reports access but no leads dashboard access cannot open the leads dashboard', function () {
    $user = User::factory()->create();
    $user->givePermissionTo('view_sales_reports');

    $this->actingAs($user);

    expect(LeadsDashboard::canAccess())->toBeFalse();
});

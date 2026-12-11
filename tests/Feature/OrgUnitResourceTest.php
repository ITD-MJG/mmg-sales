<?php

namespace Tests\Feature;

use App\Filament\Resources\OrgUnits\Pages\CreateOrgUnit;
use App\Filament\Resources\OrgUnits\Pages\EditOrgUnit;
use App\Filament\Resources\OrgUnits\Pages\ListOrgUnits;
use App\Models\OrgUnit;
use App\Models\Territory;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\seed;
use function Pest\Livewire\livewire;

uses(RefreshDatabase::class);

beforeEach(function () {
    seed(RolesAndPermissionsSeeder::class);
});

function orgAdmin(): User
{
    $user = User::factory()->create();
    $user->assignRole('Super Admin');

    return $user;
}

it('lets a super admin manage the tree', function () {
    $admin = orgAdmin();

    expect(Gate::forUser($admin)->allows('viewAny', OrgUnit::class))->toBeTrue()
        ->and(Gate::forUser($admin)->allows('create', OrgUnit::class))->toBeTrue()
        ->and(Gate::forUser($admin)->allows('delete', OrgUnit::class))->toBeTrue();
});

it('keeps everyone else out, including the sales managers', function () {
    foreach (['Sales Manager', 'Sales Supervisor', 'Marketing Manager'] as $role) {
        $user = User::factory()->create();
        $user->assignRole($role);

        expect(Gate::forUser($user)->allows('viewAny', OrgUnit::class))->toBeFalse()
            ->and(Gate::forUser($user)->allows('update', OrgUnit::class))->toBeFalse();
    }
});

it('lists the units for a super admin', function () {
    actingAs(orgAdmin());
    OrgUnit::factory()->create(['name' => 'Sales Division']);

    livewire(ListOrgUnits::class)
        ->assertSuccessful()
        ->assertSee('Sales Division');
});

it('creates a child unit with a parent and territories', function () {
    actingAs(orgAdmin());

    $root = OrgUnit::factory()->create(['name' => 'Sales Division', 'see_all' => true]);
    $barat = Territory::factory()->create(['name' => 'Barat']);
    $root->territories()->sync([$barat->id]);

    livewire(CreateOrgUnit::class)
        ->fillForm([
            'name' => 'RSM Barat',
            'parent_id' => $root->id,
            'territories' => [$barat->id],
            'sort' => 1,
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    $unit = OrgUnit::query()->where('name', 'RSM Barat')->sole();

    expect($unit->parent_id)->toBe($root->id)
        ->and($unit->territories->modelKeys())->toBe([$barat->id]);
});

it('refuses to put a unit beneath its own descendant', function () {
    actingAs(orgAdmin());

    $root = OrgUnit::factory()->create(['name' => 'Root']);
    $child = OrgUnit::factory()->create(['name' => 'Child', 'parent_id' => $root->id]);

    livewire(EditOrgUnit::class, ['record' => $root->getRouteKey()])
        ->fillForm(['parent_id' => $child->id])
        ->call('save')
        ->assertHasFormErrors(['parent_id']);

    expect($root->fresh()->parent_id)->toBeNull();
});

it('refuses a territory the parent does not hold', function () {
    actingAs(orgAdmin());

    $barat = Territory::factory()->create(['name' => 'Barat']);
    $timur = Territory::factory()->create(['name' => 'Timur']);

    $root = OrgUnit::factory()->create(['name' => 'Root']);
    $root->territories()->sync([$barat->id]);

    livewire(CreateOrgUnit::class)
        ->fillForm([
            'name' => 'Stray unit',
            'parent_id' => $root->id,
            'territories' => [$timur->id],
        ])
        ->call('create')
        ->assertHasFormErrors(['territories']);

    expect(OrgUnit::query()->where('name', 'Stray unit')->exists())->toBeFalse();
});

it('lets an untagged parent accept any territory', function () {
    actingAs(orgAdmin());

    $timur = Territory::factory()->create(['name' => 'Timur']);
    $root = OrgUnit::factory()->create(['name' => 'Root']);

    expect(OrgUnit::territoriesOutsideParent($root->id, [$timur->id]))->toBe([]);
});

it('refuses see_all on a child unit', function () {
    actingAs(orgAdmin());

    $root = OrgUnit::factory()->create(['name' => 'Root']);

    livewire(CreateOrgUnit::class)
        ->fillForm([
            'name' => 'Child',
            'parent_id' => $root->id,
            'see_all' => true,
        ])
        ->call('create')
        ->assertHasFormErrors(['see_all']);

    expect(OrgUnit::query()->where('name', 'Child')->exists())->toBeFalse();
});

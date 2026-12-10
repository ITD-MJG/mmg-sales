<?php

use App\Filament\Pages\UserHierarchy;
use App\Models\OrgUnit;
use App\Models\Position;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;

use function Pest\Laravel\seed;

uses(RefreshDatabase::class);

beforeEach(function () {
    seed(RolesAndPermissionsSeeder::class);

    $admin = User::factory()->create();
    $admin->assignRole('Super Admin');
    $this->actingAs($admin);
});

/** A user with position and org unit set, so the modal has something to prefill. */
function userInUnit(): array
{
    $position = Position::factory()->create(['name' => 'Area Sales Manager']);
    $unit = OrgUnit::factory()->create(['name' => 'Barat']);

    $user = User::factory()->create([
        'position_id' => $position->id,
        'org_unit_id' => $unit->id,
    ]);

    return [$user, $position, $unit];
}

it('prefills position and org unit when the edit modal opens', function () {
    [$user, $position, $unit] = userInUnit();

    Livewire::test(UserHierarchy::class)
        ->mountTableAction('editHierarchy', $user)
        ->assertTableActionDataSet([
            'position_id' => $position->id,
            'org_unit_id' => $unit->id,
        ]);
});

it('prefills nulls for a user with no hierarchy set', function () {
    $user = User::factory()->create([
        'position_id' => null,
        'org_unit_id' => null,
    ]);

    Livewire::test(UserHierarchy::class)
        ->mountTableAction('editHierarchy', $user)
        ->assertTableActionDataSet([
            'position_id' => null,
            'org_unit_id' => null,
        ]);
});

it('fills the modal from the row being edited, not a previously opened row', function () {
    [$first, $firstPosition] = userInUnit();
    [$second, $secondPosition] = userInUnit();

    expect($firstPosition->id)->not->toBe($secondPosition->id);

    Livewire::test(UserHierarchy::class)
        ->mountTableAction('editHierarchy', $first)
        ->assertTableActionDataSet(['position_id' => $firstPosition->id])
        ->unmountTableAction()
        ->mountTableAction('editHierarchy', $second)
        ->assertTableActionDataSet(['position_id' => $secondPosition->id]);
});

it('still saves the submitted hierarchy values', function () {
    [$user] = userInUnit();

    $newPosition = Position::factory()->create(['name' => 'Regional Sales Manager']);
    $newUnit = OrgUnit::factory()->create(['name' => 'Timur']);

    Livewire::test(UserHierarchy::class)
        ->mountTableAction('editHierarchy', $user)
        ->setTableActionData([
            'position_id' => $newPosition->id,
            'org_unit_id' => $newUnit->id,
        ])
        ->callMountedTableAction()
        ->assertHasNoTableActionErrors();

    expect($user->fresh())
        ->position_id->toBe($newPosition->id)
        ->org_unit_id->toBe($newUnit->id);
});

it('saves the prefilled values unchanged when the modal is submitted as-is', function () {
    [$user, $position, $unit] = userInUnit();

    Livewire::test(UserHierarchy::class)
        ->mountTableAction('editHierarchy', $user)
        ->callMountedTableAction()
        ->assertHasNoTableActionErrors();

    expect($user->fresh())
        ->position_id->toBe($position->id)
        ->org_unit_id->toBe($unit->id);
});

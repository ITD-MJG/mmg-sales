<?php

use App\Models\Department;
use App\Models\OrgUnit;
use App\Models\Territory;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
});

function orgUser(string $name, ?User $manager = null, ?Territory $territory = null, ?string $role = null): User
{
    $user = User::factory()->create([
        'name' => $name,
        'manager_id' => $manager?->id,
        'territory_id' => $territory?->id,
    ]);

    if ($role !== null) {
        $user->assignRole($role);
    }

    return $user;
}

it('builds one unit per leader and assigns members through the reporting line', function () {
    $director = orgUser('Donny');
    $manager = orgUser('Haps', $director, role: 'Regional Sales Manager');
    $repA = orgUser('Rafif', $manager);
    $repB = orgUser('Ari', $manager);

    $this->artisan('org:backfill-units', ['--force' => true])->assertSuccessful();

    $root = OrgUnit::query()->where('leader_user_id', $director->id)->sole();
    $team = OrgUnit::query()->where('leader_user_id', $manager->id)->sole();

    expect($root->see_all)->toBeTrue()
        ->and($root->parent_id)->toBeNull()
        ->and($team->see_all)->toBeFalse()
        ->and($team->parent_id)->toBe($root->id)
        ->and($manager->fresh()->org_unit_id)->toBe($team->id)
        ->and($repA->fresh()->org_unit_id)->toBe($team->id)
        ->and($repB->fresh()->org_unit_id)->toBe($team->id)
        ->and($director->fresh()->org_unit_id)->toBe($root->id);
});

it('accommodates mixed depth: a flat team next to a two-level team', function () {
    $director = orgUser('Donny');
    $rsm = orgUser('Haps', $director, role: 'Regional Sales Manager');
    $asm = orgUser('Rudi', $director, role: 'Area Sales Manager');

    $directRep = orgUser('Rafif', $rsm);
    $asmRep = orgUser('Nobi', $asm);

    $this->artisan('org:backfill-units', ['--force' => true])->assertSuccessful();

    $rsmUnit = OrgUnit::query()->where('leader_user_id', $rsm->id)->sole();
    $asmUnit = OrgUnit::query()->where('leader_user_id', $asm->id)->sole();

    expect($directRep->fresh()->org_unit_id)->toBe($rsmUnit->id)
        ->and($asmRep->fresh()->org_unit_id)->toBe($asmUnit->id)
        ->and($rsmUnit->parent_id)->toBe(OrgUnit::query()->where('leader_user_id', $director->id)->value('id'))
        ->and($asmUnit->parent_id)->toBe($rsmUnit->parent_id)
        ->and($rsmUnit->children()->count())->toBe(0)
        ->and($asmUnit->children()->count())->toBe(0);
});

it('attaches the leader territory to the unit and none to the root', function () {
    $director = orgUser('Donny');
    $barat = Territory::factory()->create(['name' => 'Barat']);
    $timur = Territory::factory()->create(['name' => 'Timur']);

    $rsm = orgUser('Haps', $director, $barat, 'Regional Sales Manager');
    $asm = orgUser('Rudi', $director, $timur, 'Area Sales Manager');

    $this->artisan('org:backfill-units', ['--force' => true])->assertSuccessful();

    $root = OrgUnit::query()->where('leader_user_id', $director->id)->sole();
    $rsmUnit = OrgUnit::query()->where('leader_user_id', $rsm->id)->sole();
    $asmUnit = OrgUnit::query()->where('leader_user_id', $asm->id)->sole();

    expect($root->territories)->toBeEmpty()
        ->and($rsmUnit->territories->pluck('id')->all())->toBe([$barat->id])
        ->and($asmUnit->territories->pluck('id')->all())->toBe([$timur->id])
        ->and($root->name)->toBe(config('organization.root_unit_name'));
});

it('gives a reportless territory manager their own unit', function () {
    $director = orgUser('Donny');
    $barat = Territory::factory()->create(['name' => 'Barat']);
    $rsm = orgUser('Haps', $director, $barat, 'Regional Sales Manager');

    $this->artisan('org:backfill-units', ['--force' => true])->assertSuccessful();

    $unit = OrgUnit::query()->where('leader_user_id', $rsm->id)->sole();

    expect($rsm->fresh()->org_unit_id)->toBe($unit->id)
        ->and($unit->parent_id)->not->toBeNull();
});

it('writes nothing on a dry run', function () {
    $director = orgUser('Donny');
    orgUser('Haps', $director, role: 'Regional Sales Manager');

    $this->artisan('org:backfill-units')->assertSuccessful();

    expect(OrgUnit::query()->count())->toBe(0)
        ->and(User::query()->whereNotNull('org_unit_id')->count())->toBe(0);
});

it('is idempotent', function () {
    $director = orgUser('Donny');
    $rsm = orgUser('Haps', $director, role: 'Regional Sales Manager');
    orgUser('Rafif', $rsm);

    $this->artisan('org:backfill-units', ['--force' => true])->assertSuccessful();
    $first = OrgUnit::query()->orderBy('id')->pluck('id', 'leader_user_id')->all();

    $this->artisan('org:backfill-units', ['--force' => true])->assertSuccessful();
    $second = OrgUnit::query()->orderBy('id')->pluck('id', 'leader_user_id')->all();

    expect($second)->toBe($first)
        ->and(OrgUnit::query()->count())->toBe(count($first));
});

it('leaves users outside every reporting line unassigned', function () {
    $director = orgUser('Donny');
    $manager = orgUser('Haps', $director, role: 'Regional Sales Manager');
    orgUser('Rafif', $manager);
    $loner = orgUser('No Manager');

    $this->artisan('org:backfill-units', ['--force' => true])->assertSuccessful();

    expect($loner->fresh()->org_unit_id)->toBeNull()
        ->and($director->fresh()->org_unit_id)->not->toBeNull();
});

it('lists every unit id beneath a unit', function () {
    $department = Department::factory()->create();
    $root = OrgUnit::factory()->create(['name' => 'Root', 'department_id' => $department->id]);
    $child = OrgUnit::factory()->create(['parent_id' => $root->id]);
    $grandchild = OrgUnit::factory()->create(['parent_id' => $child->id]);
    OrgUnit::factory()->create();

    expect($root->getAllDescendantIds())->toEqualCanonicalizing([$root->id, $child->id, $grandchild->id]);
});

it('marks a unit as active by default', function () {
    $unit = OrgUnit::factory()->create();

    expect($unit->is_active)->toBeTrue()
        ->and($unit->see_all)->toBeFalse()
        ->and(OrgUnit::query()->active()->whereKey($unit->id)->exists())->toBeTrue();
});

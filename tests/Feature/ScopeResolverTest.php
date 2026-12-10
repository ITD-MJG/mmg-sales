<?php

use App\Models\OrgUnit;
use App\Models\User;
use App\Services\ScopeResolver;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
});

function resolverUser(string $name, ?OrgUnit $unit = null): User
{
    return User::factory()->create([
        'name' => $name,
        'org_unit_id' => $unit?->id,
    ]);
}

function resolverUnit(string $name, ?User $leader = null, ?OrgUnit $parent = null, bool $seeAll = false): OrgUnit
{
    return OrgUnit::factory()->create([
        'name' => $name,
        'parent_id' => $parent?->id,
        'leader_user_id' => $leader?->id,
        'see_all' => $seeAll,
    ]);
}

it('follows the tree the leader sits on top of', function () {
    $manager = resolverUser('Manager');
    $unit = resolverUnit('RSM Barat', $manager);
    $rep = resolverUser('Rep', $unit);

    expect(ScopeResolver::visibleUserIds($manager))->toEqualCanonicalizing([$manager->id, $rep->id]);
});

it('gives a global viewer no filter', function () {
    $admin = resolverUser('Admin');
    $admin->assignRole('Super Admin');

    expect(ScopeResolver::visibleUserIds($admin))->toBeNull()
        ->and(ScopeResolver::bookUserIds($admin))->toEqualCanonicalizing(User::query()->active()->pluck('id')->all());
});

it('stops a rep seeing their unit mates', function () {
    $manager = resolverUser('Manager');
    $unit = resolverUnit('RSM Barat', $manager);
    $rep = resolverUser('Rep', $unit);

    expect(ScopeResolver::visibleUserIds($rep))->toBe([$rep->id]);
});

it('treats a see_all unit as no filter', function () {
    $root = resolverUnit('Sales Division', seeAll: true);
    $director = resolverUser('Director', $root);
    $root->forceFill(['leader_user_id' => $director->id])->save();
    resolverUser('Someone');

    expect(ScopeResolver::visibleUserIds($director))->toBeNull()
        ->and(ScopeResolver::bookUserIds($director))->toEqualCanonicalizing(
            User::query()->active()->pluck('id')->all(),
        );
});

it('fails closed for a user who sits in no unit', function () {
    $loner = resolverUser('Loner');
    resolverUser('Other');

    expect(ScopeResolver::visibleUserIds($loner))->toBe([$loner->id])
        ->and(ScopeResolver::bookUserIds($loner))->toBe([$loner->id]);
});

it('drops the viewer from the team list', function () {
    $manager = resolverUser('Manager');
    $unit = resolverUnit('RSM Barat', $manager);
    $repA = resolverUser('Rep A', $unit);
    $repB = resolverUser('Rep B', $unit);

    expect(ScopeResolver::teamUserIds($manager))->toEqualCanonicalizing([$repA->id, $repB->id])
        ->and(ScopeResolver::teamUserIds($repA))->toBe([]);
});

it('answers single-user questions the same way as sets', function () {
    $manager = resolverUser('Manager');
    $unit = resolverUnit('RSM Barat', $manager);
    $rep = resolverUser('Rep', $unit);
    $stranger = resolverUser('Stranger');

    expect(ScopeResolver::canSee($manager, $rep->id))->toBeTrue()
        ->and(ScopeResolver::canSee($manager, $stranger->id))->toBeFalse()
        ->and(ScopeResolver::canSee($rep, $manager->id))->toBeFalse()
        ->and(ScopeResolver::canSee(null, $rep->id))->toBeFalse()
        ->and(ScopeResolver::canSee($manager, null))->toBeFalse();
});

it('lets a global viewer see anyone', function () {
    $admin = resolverUser('Admin');
    $admin->assignRole('Super Admin');
    $stranger = resolverUser('Stranger');

    expect(ScopeResolver::canSee($admin, $stranger->id))->toBeTrue();
});

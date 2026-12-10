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

function resolverUser(string $name, ?User $manager = null, ?OrgUnit $unit = null): User
{
    return User::factory()->create([
        'name' => $name,
        'manager_id' => $manager?->id,
        'org_unit_id' => $unit?->id,
    ]);
}

it('resolves the reporting line while the legacy resolver is on', function () {
    $manager = resolverUser('Manager');
    $rep = resolverUser('Rep', $manager);

    expect(ScopeResolver::visibleUserIds($manager))->toEqualCanonicalizing([$manager->id, $rep->id]);
});

it('gives a global viewer no filter in either mode', function () {
    $admin = resolverUser('Admin');
    $admin->assignRole('Super Admin');

    expect(ScopeResolver::visibleUserIds($admin))->toBeNull();

    config(['organization.resolver' => 'org']);

    expect(ScopeResolver::visibleUserIds($admin))->toBeNull();
});

it('resolves the tree while the org resolver is on', function () {
    $unit = OrgUnit::factory()->create();
    $manager = resolverUser('Manager', null, $unit);
    $unit->forceFill(['leader_user_id' => $manager->id])->save();
    $rep = resolverUser('Rep', $manager, $unit);

    expect(ScopeResolver::visibleUserIds($manager))->toEqualCanonicalizing([$manager->id, $rep->id]);
});

it('stops a rep seeing their unit mates once the tree is on', function () {
    $unit = OrgUnit::factory()->create();
    $manager = resolverUser('Manager', null, $unit);
    $unit->forceFill(['leader_user_id' => $manager->id])->save();
    $rep = resolverUser('Rep', $manager, $unit);

    config(['organization.resolver' => 'org']);

    expect(ScopeResolver::visibleUserIds($rep))->toBe([$rep->id]);
});

it('treats a see_all unit as no filter', function () {
    $root = OrgUnit::factory()->seeAll()->create();
    $director = resolverUser('Director', null, $root);
    $root->forceFill(['leader_user_id' => $director->id])->save();
    resolverUser('Someone');

    config(['organization.resolver' => 'org']);

    expect(ScopeResolver::visibleUserIds($director))->toBeNull()
        ->and(ScopeResolver::bookUserIds($director))->toEqualCanonicalizing(
            User::query()->active()->pluck('id')->all(),
        );
});

it('fails closed for a user who sits in no unit', function () {
    $loner = resolverUser('Loner');
    resolverUser('Other');

    config(['organization.resolver' => 'org']);

    expect(ScopeResolver::visibleUserIds($loner))->toBe([$loner->id])
        ->and(ScopeResolver::bookUserIds($loner))->toBe([$loner->id]);
});

it('leaves the legacy book untouched in org mode', function () {
    $manager = resolverUser('Manager');
    $rep = resolverUser('Rep', $manager);
    $unit = OrgUnit::factory()->create();

    config(['organization.resolver' => 'org']);

    expect(ScopeResolver::bookUserIds($manager))->toBe([$manager->id])
        ->and($rep->id)->not->toBe($unit->id);
});

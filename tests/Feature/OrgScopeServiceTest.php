<?php

use App\Models\OrgUnit;
use App\Models\Territory;
use App\Models\User;
use App\Services\OrgScopeService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
});

function scopedUser(string $name, ?OrgUnit $unit = null, bool $active = true, ?User $manager = null): User
{
    return User::factory()->create([
        'name' => $name,
        'org_unit_id' => $unit?->id,
        'manager_id' => $manager?->id,
        'is_active' => $active,
    ]);
}

function leaderOf(string $name, OrgUnit $unit, bool $active = true): User
{
    $user = scopedUser($name, $unit, $active);
    $unit->forceFill(['leader_user_id' => $user->id])->save();

    return $user;
}

function idsOf(?array $ids): array
{
    sort($ids);

    return $ids;
}

it('lets a global viewer see everything', function () {
    $admin = scopedUser('Admin');
    $admin->assignRole('Super Admin');
    scopedUser('Someone');

    expect(OrgScopeService::scopeUserIds($admin))->toBeNull();
});

it('lets a see_all unit see everything', function () {
    $root = OrgUnit::factory()->seeAll()->create();
    $viewer = leaderOf('Director', $root);
    scopedUser('Rep', OrgUnit::factory()->create(['parent_id' => $root->id]));

    expect(OrgScopeService::scopeUserIds($viewer))->toBeNull();
});

it('falls back to the user alone when they lead nothing', function () {
    $viewer = scopedUser('Loner');
    scopedUser('Other');

    expect(OrgScopeService::scopeUserIds($viewer))->toBe([$viewer->id]);
});

it('gives a unit member only themselves, never their unit mates', function () {
    $unit = OrgUnit::factory()->create();
    leaderOf('RSM', $unit);
    $rep = scopedUser('Rep', $unit);

    expect(OrgScopeService::scopeUserIds($rep))->toBe([$rep->id]);
});

it('includes the whole subtree and nothing beside it', function () {
    $parent = OrgUnit::factory()->create();
    $child = OrgUnit::factory()->create(['parent_id' => $parent->id]);
    $grandchild = OrgUnit::factory()->create(['parent_id' => $child->id]);
    $sibling = OrgUnit::factory()->create();

    $viewer = leaderOf('RSM', $parent);
    $a = scopedUser('Rep A', $parent);
    $b = scopedUser('Rep B', $child);
    $c = scopedUser('Rep C', $grandchild);
    scopedUser('Sibling rep', $sibling);

    expect(idsOf(OrgScopeService::scopeUserIds($viewer)))
        ->toBe(idsOf([$viewer->id, $a->id, $b->id, $c->id]));
});

it('leaves inactive users out of the subtree', function () {
    $unit = OrgUnit::factory()->create();

    $viewer = leaderOf('RSM', $unit);
    $active = scopedUser('Active rep', $unit);
    scopedUser('Deactivated rep', $unit, active: false);

    expect(idsOf(OrgScopeService::scopeUserIds($viewer)))->toBe(idsOf([$viewer->id, $active->id]));
});

it('ignores a unit the viewer leads but which is deactivated', function () {
    $unit = OrgUnit::factory()->create(['is_active' => false]);
    $viewer = leaderOf('RSM', $unit);
    scopedUser('Rep', $unit);

    expect(OrgScopeService::scopeUserIds($viewer))->toBe([$viewer->id]);
});

it('narrows the subtree by the viewer unit territory', function () {
    $barat = Territory::factory()->create(['name' => 'Barat']);
    $timur = Territory::factory()->create(['name' => 'Timur']);

    $root = OrgUnit::factory()->create();
    $root->territories()->sync([$barat->id]);

    $baratChild = OrgUnit::factory()->create(['parent_id' => $root->id]);
    $baratChild->territories()->sync([$barat->id]);

    $timurChild = OrgUnit::factory()->create(['parent_id' => $root->id]);
    $timurChild->territories()->sync([$timur->id]);

    $viewer = leaderOf('RSM', $root);
    $mine = scopedUser('Barat rep', $baratChild);
    scopedUser('Timur rep', $timurChild);

    expect(idsOf(OrgScopeService::scopeUserIds($viewer)))->toBe(idsOf([$viewer->id, $mine->id]));
});

it('inherits the nearest ancestor territory for an untagged child unit', function () {
    $barat = Territory::factory()->create(['name' => 'Barat']);

    $root = OrgUnit::factory()->create();
    $root->territories()->sync([$barat->id]);

    $child = OrgUnit::factory()->create(['parent_id' => $root->id]);

    $viewer = leaderOf('RSM', $root);
    $rep = scopedUser('Rep', $child);

    expect(idsOf(OrgScopeService::scopeUserIds($viewer)))->toBe(idsOf([$viewer->id, $rep->id]));
});

it('keeps the viewer even when their own unit is outside its territories', function () {
    $barat = Territory::factory()->create(['name' => 'Barat']);
    $timur = Territory::factory()->create(['name' => 'Timur']);

    $unit = OrgUnit::factory()->create();
    $unit->territories()->sync([$barat->id]);

    $viewer = leaderOf('RSM', $unit);
    $viewer->forceFill(['territory_id' => $timur->id])->save();

    expect(OrgScopeService::scopeUserIds($viewer))->toBe([$viewer->id]);
});

it('treats a unit with no territory tags as untagged, not company wide', function () {
    $untagged = OrgUnit::factory()->create();
    $child = OrgUnit::factory()->create(['parent_id' => $untagged->id]);

    $viewer = leaderOf('RSM', $untagged);
    $rep = scopedUser('Rep', $child);
    scopedUser('Outside');

    expect(idsOf(OrgScopeService::scopeUserIds($viewer)))->toBe(idsOf([$viewer->id, $rep->id]));
});

it('returns null for an unauthenticated viewer', function () {
    expect(OrgScopeService::scopeUserIds(null))->toBeNull();
});

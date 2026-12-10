<?php

use App\Models\OrgUnit;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
});

it('passes when the tree agrees with the reporting line', function () {
    $unit = OrgUnit::factory()->create();
    $manager = User::factory()->create(['name' => 'Manager', 'org_unit_id' => $unit->id]);
    $unit->forceFill(['leader_user_id' => $manager->id])->save();
    User::factory()->create(['name' => 'Rep', 'manager_id' => $manager->id, 'org_unit_id' => $unit->id]);

    $this->artisan('org:scope-diff')
        ->expectsOutputToContain('match')
        ->assertSuccessful();
});

it('fails and names what would change when the tree disagrees', function () {
    $manager = User::factory()->create(['name' => 'Orphan manager']);
    User::factory()->create(['name' => 'Invisible rep', 'manager_id' => $manager->id]);

    $this->artisan('org:scope-diff')
        ->expectsOutputToContain('differ')
        ->expectsOutputToContain('Orphan manager')
        ->assertFailed();
});

it('reports a user who would gain the whole company', function () {
    $root = OrgUnit::factory()->seeAll()->create();
    $director = User::factory()->create(['name' => 'Director', 'org_unit_id' => $root->id]);
    $root->forceFill(['leader_user_id' => $director->id])->save();

    $this->artisan('org:scope-diff')
        ->expectsOutputToContain('all')
        ->assertFailed();
});

it('diffs a single user when asked', function () {
    $unit = OrgUnit::factory()->create();
    $manager = User::factory()->create(['name' => 'Manager', 'org_unit_id' => $unit->id]);
    $unit->forceFill(['leader_user_id' => $manager->id])->save();
    User::factory()->create(['name' => 'Rep', 'manager_id' => $manager->id, 'org_unit_id' => $unit->id]);
    User::factory()->create(['name' => 'Unrelated']);

    $this->artisan('org:scope-diff', ['--user' => $manager->id])
        ->expectsOutputToContain('1 users checked')
        ->assertSuccessful();
});

it('lists the ids on both sides in verbose mode', function () {
    $unit = OrgUnit::factory()->create();
    $manager = User::factory()->create(['name' => 'Manager', 'org_unit_id' => $unit->id]);
    $rep = User::factory()->create(['name' => 'Rep', 'manager_id' => $manager->id]);

    $this->artisan('org:scope-diff', ['--verbose-list' => true])
        ->expectsOutputToContain('before:')
        ->expectsOutputToContain('after:')
        ->assertFailed();
});

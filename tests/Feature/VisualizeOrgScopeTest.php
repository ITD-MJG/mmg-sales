<?php

use App\Models\OrgUnit;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
});

afterEach(function () {
    @unlink(storage_path('app/test-org-visualizer.html'));
});

it('writes the tree and the phases to one page', function () {
    $root = OrgUnit::factory()->seeAll()->create(['name' => 'Sales Division']);
    $leader = User::factory()->create(['name' => 'Donny', 'org_unit_id' => $root->id]);
    $root->forceFill(['leader_user_id' => $leader->id])->save();

    $child = OrgUnit::factory()->create(['name' => 'RSM Barat', 'parent_id' => $root->id]);
    User::factory()->create(['name' => 'Haps', 'org_unit_id' => $child->id]);

    $out = storage_path('app/test-org-visualizer.html');

    $this->artisan('org:visualize', ['--out' => $out])->assertSuccessful();

    expect(file_get_contents($out))
        ->toContain('Sales Division')
        ->toContain('RSM Barat')
        ->toContain('Phases')
        ->toContain('Scope per user');
});

it('marks drift when the tree and the reporting line disagree', function () {
    $manager = User::factory()->create(['name' => 'Orphan manager']);
    User::factory()->create(['name' => 'Rep', 'manager_id' => $manager->id]);

    $out = storage_path('app/test-org-visualizer.html');

    $this->artisan('org:visualize', ['--out' => $out])->assertSuccessful();

    $html = file_get_contents($out);

    expect($html)->toContain('Orphan manager')
        ->and($html)->toContain('changes')
        ->and($html)->toContain('pill bad');
});

it('says so when there is no tree yet', function () {
    $out = storage_path('app/test-org-visualizer.html');

    $this->artisan('org:visualize', ['--out' => $out])->assertSuccessful();

    expect(file_get_contents($out))->toContain('No units yet');
});

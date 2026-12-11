<?php

namespace Tests\Feature;

use App\Filament\Resources\Activities\Pages\ListActivities;
use App\Models\Activity;
use App\Models\Department;
use App\Models\OrgUnit;
use App\Models\Role;
use App\Models\Territory;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed(RolesAndPermissionsSeeder::class);
    Role::findOrCreate('Sales Representative');
    Role::findOrCreate('Sales Manager');
    Role::findOrCreate('Area Sales Manager');
    Role::findOrCreate('Marketing Staff');
    Role::findOrCreate('Marketing Manager');
});

test('managers with subordinates receive both My and My Team tabs', function (): void {
    $salesDepartment = Department::factory()->create(['name' => 'Sales']);
    $user = User::factory()->create();
    $user->assignRole('Sales Representative');
    $user->department_id = $salesDepartment->id;
    $user->save();

    $unit = OrgUnit::factory()->create(['leader_user_id' => $user->id]);
    User::factory()->create(['org_unit_id' => $unit->id]);

    $this->actingAs($user);

    $component = new ListActivities;
    $component->mount();

    expect(array_keys($component->getTabs()))->toBe(['my', 'team']);
});

test('users without a team only receive the My tab', function (): void {
    $user = User::factory()->create();
    $user->assignRole('Sales Representative');

    $this->actingAs($user);

    $component = new ListActivities;
    $component->mount();

    expect(array_keys($component->getTabs()))->toBe(['my']);
});

test('My Activities shows only activities the user created while My Team Activities shows their subordinates', function (): void {
    $territory = Territory::factory()->create();
    $manager = User::factory()->create();
    $manager->assignRole('Area Sales Manager');
    $manager->department()->associate(Department::factory()->create(['name' => 'Sales']));
    $manager->save();

    $unit = OrgUnit::factory()->create([
        'name' => 'ASM Team',
        'leader_user_id' => $manager->id,
        'parent_id' => null,
    ]);
    $unit->territories()->sync([$territory->id]);

    $directReport = User::factory()->create(['org_unit_id' => $unit->id]);
    $peer = User::factory()->create();
    $outsider = User::factory()->create();

    $ownActivity = Activity::factory()->create([
        'user_id' => $manager->id,
        'subject' => 'Manager activity',
    ]);
    $assignedActivity = Activity::factory()->create([
        'user_id' => $directReport->id,
        'subject' => 'Direct report assigned me',
    ]);
    $assignedActivity->attendees()->attach($manager);

    $peerAssignedActivity = Activity::factory()->create([
        'user_id' => $peer->id,
        'subject' => 'Peer assigned me',
    ]);
    $peerAssignedActivity->attendees()->attach($manager);

    $unassignedReportActivity = Activity::factory()->create([
        'user_id' => $directReport->id,
        'subject' => 'Report activity without me',
    ]);
    $outsideActivity = Activity::factory()->create([
        'user_id' => $outsider->id,
        'subject' => 'Outside activity',
    ]);

    $component = Livewire::actingAs($manager)->test(ListActivities::class);

    $component->assertSet('activeTab', 'my')
        ->assertCanSeeTableRecords([$ownActivity])
        ->assertCanNotSeeTableRecords([$assignedActivity, $peerAssignedActivity, $unassignedReportActivity, $outsideActivity])
        ->set('activeTab', 'team')
        ->assertCanSeeTableRecords([$assignedActivity, $unassignedReportActivity])
        ->assertCanNotSeeTableRecords([$ownActivity, $peerAssignedActivity, $outsideActivity]);
});

test('outcome remains a filter that can be combined with ownership tabs', function (): void {
    $manager = User::factory()->create();
    $manager->assignRole('Sales Manager');
    $unit = OrgUnit::factory()->create(['leader_user_id' => $manager->id]);
    $report = User::factory()->create(['org_unit_id' => $unit->id]);

    $ownInterested = Activity::factory()->create([
        'user_id' => $manager->id,
        'outcome' => 'Interested',
    ]);
    $ownNoAnswer = Activity::factory()->create([
        'user_id' => $manager->id,
        'outcome' => 'No Answer',
    ]);
    $teamInterested = Activity::factory()->create([
        'user_id' => $report->id,
        'outcome' => 'Interested',
    ]);
    $teamInterested->attendees()->attach($manager);

    Livewire::actingAs($manager)
        ->test(ListActivities::class)
        ->assertCanSeeTableRecords([$ownInterested, $ownNoAnswer])
        ->filterTable('outcome', 'Interested')
        ->assertCanSeeTableRecords([$ownInterested])
        ->assertCanNotSeeTableRecords([$ownNoAnswer, $teamInterested])
        ->set('activeTab', 'team')
        ->assertCanSeeTableRecords([$teamInterested])
        ->assertCanNotSeeTableRecords([$ownInterested, $ownNoAnswer]);
});

test('a global viewer lands on an unfiltered All Activities tab', function (): void {
    $superAdmin = User::factory()->create();
    $superAdmin->assignRole('Super Admin');

    $rep = User::factory()->create();
    $rep->assignRole('Sales Representative');

    $repActivity = Activity::factory()->create([
        'user_id' => $rep->id,
        'subject' => 'Rep visit',
    ]);
    $ownActivity = Activity::factory()->create([
        'user_id' => $superAdmin->id,
        'subject' => 'Admin activity',
    ]);

    $component = Livewire::actingAs($superAdmin)->test(ListActivities::class);

    // A Super Admin has no subordinates, so no team tab renders: "My" is
    // their own log and "All" is the unfiltered view.
    expect(array_keys($component->instance()->getTabs()))->toBe(['all', 'my']);

    $component->assertSet('activeTab', 'all')
        ->assertCanSeeTableRecords([$repActivity, $ownActivity])
        ->set('activeTab', 'my')
        ->assertCanSeeTableRecords([$ownActivity])
        ->assertCanNotSeeTableRecords([$repActivity]);
});

test('marketing opens on the unfiltered tab because it owns none of the activities it may see', function (): void {
    $marketing = User::factory()->create();
    $marketing->department()->associate(Department::factory()->create(['name' => 'Marketing']));
    $marketing->save();
    $marketing->assignRole('Marketing Staff');

    $repActivity = Activity::factory()->create(['subject' => 'Rep visit']);

    $component = Livewire::actingAs($marketing)->test(ListActivities::class);

    // Marketing's visibility rule is "every activity attached to a lead", so
    // the unfiltered tab is their scope and the empty "My" tab cannot open.
    expect(array_keys($component->instance()->getTabs()))->toBe(['all', 'my']);

    $component->assertSet('activeTab', 'all')
        ->assertCanSeeTableRecords([$repActivity])
        ->set('activeTab', 'my')
        ->assertCanNotSeeTableRecords([$repActivity]);
});

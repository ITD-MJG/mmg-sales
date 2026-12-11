<?php

use App\Filament\Resources\Activities\Tables\ActivitiesTable;
use App\Filament\Resources\Leads\Tables\LeadsTable;
use App\Models\Activity;
use App\Models\Department;
use App\Models\Lead;
use App\Models\OrgUnit;
use App\Models\Principal;
use App\Models\Product;
use App\Models\Role;
use App\Models\Territory;
use App\Models\User;
use App\Policies\LeadPolicy;
use App\Services\ActivityScopeService;
use App\Services\ScopeResolver;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;

use function Pest\Laravel\seed;

uses(RefreshDatabase::class);

beforeEach(function () {
    seed(RolesAndPermissionsSeeder::class);
    Role::findOrCreate('Sales Representative');
});

function visibleLeadIds(User $user): array
{
    Auth::login($user);
    $query = Lead::query();
    LeadsTable::listVisibilityQuery($query, $user);
    $ids = $query->pluck('id')->all();
    Auth::logout();

    return $ids;
}

function visibleActivityIds(User $user): array
{
    Auth::login($user);
    $query = Activity::query();
    ActivitiesTable::listVisibilityQuery($query);
    $ids = $query->pluck('id')->all();
    Auth::logout();

    return $ids;
}

/** @return array{0: User, 1: User, 2: User} */
function managerWithTeam(?int $territoryId): array
{
    $manager = User::factory()->create();
    $manager->assignRole('Sales Manager');

    $team = OrgUnit::factory()->create(['name' => 'Team', 'leader_user_id' => $manager->id]);

    if ($territoryId !== null) {
        $team->territories()->sync([$territoryId]);
    }

    $subordinate = User::factory()->create(['org_unit_id' => $team->id]);
    $subordinate->assignRole('Sales Staff');

    $squad = OrgUnit::factory()->create([
        'name' => 'Squad',
        'parent_id' => $team->id,
        'leader_user_id' => $subordinate->id,
    ]);

    $directReport = User::factory()->create(['org_unit_id' => $squad->id]);
    $directReport->assignRole('Sales Staff');

    // A plain colleague in the same unit: leads nothing, so sees only themselves.
    $peerStaff = User::factory()->create(['org_unit_id' => $team->id]);
    $peerStaff->assignRole('Sales Staff');

    return [$manager, $subordinate, $directReport, $peerStaff];
}

it('shows leads for direct and indirect reports across territories', function () {
    $managerTerritory = Territory::factory()->create();
    $otherTerritory = Territory::factory()->create();
    [$manager, $subordinate, $indirectReport] = managerWithTeam($managerTerritory->id);
    expect(ScopeResolver::teamUserIds($manager))->toContain($subordinate->id, $indirectReport->id);
    $subordinate->assignRole('Sales Representative');
    $indirectReport->assignRole('Sales Representative');

    $subordinateLead = Lead::factory()->create(['created_by' => $subordinate->id]);
    $indirectLead = Lead::factory()->create(['created_by' => $indirectReport->id]);

    // Sits in a unit tagged with the other territory, but leads nothing of ours.
    $foreignUnit = OrgUnit::factory()->create(['name' => 'Foreign']);
    $foreignUnit->territories()->sync([$otherTerritory->id]);
    $unrelatedUser = User::factory()->create(['org_unit_id' => $foreignUnit->id]);
    $unrelatedUser->assignRole('Sales Staff');
    $unrelatedLead = Lead::factory()->create(['created_by' => $unrelatedUser->id]);

    expect(visibleLeadIds($manager))->toContain($subordinateLead->id, $indirectLead->id)
        ->and(visibleLeadIds($manager))->not->toContain($unrelatedLead->id)
        ->and(app(LeadPolicy::class)->view($manager, $subordinateLead))->toBeTrue()
        ->and(app(LeadPolicy::class)->view($manager, $unrelatedLead))->toBeFalse();
});

it('shows subordinate activities consistently in the list and widgets and allows team comments', function () {
    $managerTerritory = Territory::factory()->create();
    $otherTerritory = Territory::factory()->create();
    [$manager, $subordinate] = managerWithTeam($managerTerritory->id);
    $lead = Lead::factory()->create(['created_by' => $subordinate->id]);
    $activity = Activity::factory()->forLead($lead)->create(['user_id' => $subordinate->id]);

    expect(visibleActivityIds($manager))->toContain($activity->id)
        ->and(app(ActivityScopeService::class)->getActivityQuery($manager)->pluck('id')->all())->toContain($activity->id)
        ->and($activity->isAccessibleBy($manager))->toBeTrue();
});

it('keeps staff visibility limited to their own leads', function () {
    [, , $peer, $staff] = managerWithTeam(null);
    $staff->assignRole('Sales Representative');
    $ownLead = Lead::factory()->create(['created_by' => $staff->id]);
    $peerLead = Lead::factory()->create(['created_by' => $peer->id]);

    expect(visibleLeadIds($staff))->toContain($ownLead->id)
        ->and(visibleLeadIds($staff))->not->toContain($peerLead->id);
});
it('narrows leads for the Marketing department to own and assigned principals', function () {
    $marketingDepartment = Department::factory()->create(['name' => 'Marketing']);
    $marketingUser = User::factory()->create(['department_id' => $marketingDepartment->id]);
    $marketingUser->assignRole('Marketing Staff');

    $assigned = Principal::factory()->create();
    $marketingUser->principals()->attach($assigned->id);

    $ownLead = Lead::factory()->create(['created_by' => $marketingUser->id]);

    $assignedLead = Lead::factory()->create(['created_by' => User::factory()->create()->id]);
    $assignedLead->leadProductItems()->create([
        'product_id' => Product::factory()->create(['principal_id' => $assigned->id])->id,
        'principal_id' => $assigned->id,
        'quantity' => 1,
        'unit_price' => 1000,
    ]);

    $foreignLead = Lead::factory()->create(['created_by' => User::factory()->create()->id]);

    expect(visibleLeadIds($marketingUser))->toContain($ownLead->id, $assignedLead->id)
        ->and(visibleLeadIds($marketingUser))->not->toContain($foreignLead->id)
        ->and(app(LeadPolicy::class)->view($marketingUser, $ownLead))->toBeTrue()
        ->and(app(LeadPolicy::class)->view($marketingUser, $assignedLead))->toBeTrue()
        ->and(app(LeadPolicy::class)->view($marketingUser, $foreignLead))->toBeFalse();
});

it('keeps leads scoped for users outside the Marketing department', function () {
    $salesDepartment = Department::factory()->create(['name' => 'Sales']);
    $user = User::factory()->create(['department_id' => $salesDepartment->id]);
    $user->assignRole('Sales Representative');
    $otherUser = User::factory()->create();
    $otherLead = Lead::factory()->create(['created_by' => $otherUser->id]);

    expect(visibleLeadIds($user))->not->toContain($otherLead->id)
        ->and(app(LeadPolicy::class)->view($user, $otherLead))->toBeFalse();
});

/**
 * A Director in the Management department is a global viewer: the query scope
 * in LeadsTable::listVisibilityQuery() already returns every lead, so the
 * record policy must agree or the list loads with no openable record.
 */
function leadManagementDirector(): User
{
    $management = Department::factory()->create(['name' => Department::MANAGEMENT]);
    $director = User::factory()->create(['department_id' => $management->id]);
    $director->assignRole('Management Director');
    $director->givePermissionTo(['view_lead', 'view_any_lead', 'update_lead', 'delete_lead']);

    return $director;
}

it('lets a Management director view leads they did not create', function () {
    $director = leadManagementDirector();
    $salesRep = User::factory()->create();
    $salesRep->assignRole('Sales Representative');
    $lead = Lead::factory()->create(['created_by' => $salesRep->id]);

    expect($director->hasGlobalVisibility())->toBeTrue()
        ->and($director->isGlobalViewer())->toBeTrue()
        ->and(visibleLeadIds($director))->toContain($lead->id)
        ->and(app(LeadPolicy::class)->view($director, $lead))->toBeTrue();
});

it('lets a Management director edit leads they did not create', function () {
    $director = leadManagementDirector();
    $salesRep = User::factory()->create();
    $salesRep->assignRole('Sales Representative');
    $lead = Lead::factory()->create(['created_by' => $salesRep->id]);

    $policy = app(LeadPolicy::class);

    expect($policy->update($director, $lead))->toBeTrue()
        ->and($policy->before($director, 'update'))->toBeNull();
});

it('keeps a Management director from deleting leads they did not create', function () {
    $director = leadManagementDirector();
    $salesRep = User::factory()->create();
    $salesRep->assignRole('Sales Representative');
    $lead = Lead::factory()->create(['created_by' => $salesRep->id]);

    $policy = app(LeadPolicy::class);

    expect($policy->delete($director, $lead))->toBeFalse()
        ->and($policy->before($director, 'delete'))->toBeFalse();
});

/**
 * A lead handed to another rep is recorded only in the `lead_collaborators`
 * pivot. Both the list scope and the record policy must read it, or the lead
 * appears nowhere in /leads and a direct URL 403s.
 */
it('shows a lead to a collaborator who did not create it', function () {
    $creator = User::factory()->create();
    $creator->assignRole('Sales Representative');
    $collaborator = User::factory()->create();
    $collaborator->assignRole('Sales Representative');
    // The seeder does not grant lead permissions to this role.
    $collaborator->givePermissionTo('view_lead');

    $lead = Lead::factory()->create(['created_by' => $creator->id]);
    $lead->collaborators()->attach($collaborator->id, ['added_by' => $creator->id]);

    expect(visibleLeadIds($collaborator))->toContain($lead->id)
        ->and(app(LeadPolicy::class)->view($collaborator, $lead))->toBeTrue();
});

it('keeps a collaborator from writing to a lead they did not create', function () {
    $creator = User::factory()->create();
    $creator->assignRole('Sales Representative');
    $collaborator = User::factory()->create();
    $collaborator->assignRole('Sales Representative');
    // The seeder does not grant lead permissions to this role; the write
    // assertions below still hold because update()/delete() are creator-only.
    $collaborator->givePermissionTo('view_lead');

    $lead = Lead::factory()->create(['created_by' => $creator->id]);
    $lead->collaborators()->attach($collaborator->id, ['added_by' => $creator->id]);

    $policy = app(LeadPolicy::class);

    expect($policy->update($collaborator, $lead))->toBeFalse()
        ->and($policy->delete($collaborator, $lead))->toBeFalse()
        ->and($policy->view($collaborator, $lead))->toBeTrue();
});

it('keeps an unfilled lead hidden from users with no relationship to it', function () {
    $creator = User::factory()->create();
    $creator->assignRole('Sales Representative');
    $stranger = User::factory()->create();
    $stranger->assignRole('Sales Representative');

    $lead = Lead::factory()->create(['created_by' => $creator->id]);
    $lead->collaborators()->attach($creator->id, ['added_by' => $creator->id]);

    expect(visibleLeadIds($stranger))->not->toContain($lead->id)
        ->and(app(LeadPolicy::class)->view($stranger, $lead))->toBeFalse();
});

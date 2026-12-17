<?php

namespace Tests\Feature;

use App\Filament\Widgets\LeadsOverview;
use App\Models\Activity;
use App\Models\Department;
use App\Models\Lead;
use App\Models\OrgUnit;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Filament\Widgets\StatsOverviewWidget\Stat;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Livewire\Livewire;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\seed;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->travelTo(Carbon::parse('2026-06-15 09:00:00'));
    seed(RolesAndPermissionsSeeder::class);

    $this->salesDepartment = Department::factory()->create(['name' => Department::SALES]);

    $this->rep = User::factory()->create([
        'name' => 'Rep One',
        'department_id' => $this->salesDepartment->id,
    ]);
    $this->rep->assignRole('Sales Staff');

    $this->otherRep = User::factory()->create([
        'name' => 'Rep Two',
        'department_id' => $this->salesDepartment->id,
    ]);
    $this->otherRep->assignRole('Sales Staff');
});

afterEach(function () {
    $this->travelBack();
});

/**
 * @param  array<string, mixed>  $filters
 * @return array<string, Stat>
 */
function leadsOverviewStats(array $filters = []): array
{
    $widget = Livewire::test(LeadsOverview::class, ['pageFilters' => $filters])->instance();
    $stats = (function (): array {
        return $this->getStats();
    })->call($widget);

    return collect($stats)->keyBy(fn (Stat $stat): string => (string) $stat->getLabel())->all();
}

it('counts leads and activities for the current month and year', function () {
    $admin = User::factory()->create();
    $admin->assignRole('Super Admin');
    actingAs($admin);

    $lead = Lead::factory()->create(['created_by' => $this->rep->id, 'created_at' => '2026-06-10 10:00:00']);
    Lead::factory()->create(['created_by' => $this->rep->id, 'created_at' => '2026-03-10 10:00:00']);
    Lead::factory()->create(['created_by' => $this->rep->id, 'created_at' => '2025-06-10 10:00:00']);

    Activity::factory()->forLead($lead)->create(['user_id' => $this->rep->id, 'performed_at' => '2026-06-10 10:00:00']);
    Activity::factory()->forLead($lead)->create(['user_id' => $this->rep->id, 'performed_at' => '2026-03-10 10:00:00']);
    Activity::factory()->forLead($lead)->create(['user_id' => $this->rep->id, 'performed_at' => '2025-06-10 10:00:00']);

    $stats = leadsOverviewStats();

    expect(array_keys($stats))->toBe([
        'Leads Count This Month',
        'Leads Count This Year',
        'Total Activity This Month',
        'Total Activity This Year',
    ])
        ->and($stats['Leads Count This Month']->getValue())->toBe('1')
        ->and($stats['Leads Count This Year']->getValue())->toBe('2')
        ->and($stats['Total Activity This Month']->getValue())->toBe('1')
        ->and($stats['Total Activity This Year']->getValue())->toBe('2');
});

it('applies the dashboard month and year filters to lead and activity counts', function () {
    $admin = User::factory()->create();
    $admin->assignRole('Super Admin');
    actingAs($admin);

    $lead = Lead::factory()->create(['created_by' => $this->rep->id, 'created_at' => '2025-03-10 10:00:00']);
    Lead::factory()->create(['created_by' => $this->rep->id, 'created_at' => '2025-04-10 10:00:00']);

    Activity::factory()->forLead($lead)->create(['user_id' => $this->rep->id, 'performed_at' => '2025-03-10 10:00:00']);
    Activity::factory()->forLead($lead)->create(['user_id' => $this->rep->id, 'performed_at' => '2025-04-10 10:00:00']);
    Activity::factory()->forLead($lead)->create(['user_id' => $this->rep->id, 'performed_at' => '2025-04-20 10:00:00']);

    $stats = leadsOverviewStats(['year' => 2025, 'month' => 3]);

    expect(array_keys($stats))->toBe([
        'Leads Count — March 2025',
        'Leads Count — 2025',
        'Total Activity — March 2025',
        'Total Activity — 2025',
    ])
        ->and($stats['Leads Count — March 2025']->getValue())->toBe('1')
        ->and($stats['Leads Count — 2025']->getValue())->toBe('2')
        ->and($stats['Total Activity — March 2025']->getValue())->toBe('1')
        ->and($stats['Total Activity — 2025']->getValue())->toBe('3');
});

it('scopes lead and activity counts to the signed-in sales rep', function () {
    $lead = Lead::factory()->create(['created_by' => $this->rep->id, 'created_at' => '2026-06-10 10:00:00']);
    $otherLead = Lead::factory()->create(['created_by' => $this->otherRep->id, 'created_at' => '2026-06-10 10:00:00']);

    Activity::factory()->forLead($lead)->create(['user_id' => $this->rep->id, 'performed_at' => '2026-06-10 10:00:00']);
    Activity::factory()->forLead($otherLead)->create(['user_id' => $this->otherRep->id, 'performed_at' => '2026-06-10 10:00:00']);

    actingAs($this->rep);
    $stats = leadsOverviewStats();

    expect($stats['Leads Count This Month']->getValue())->toBe('1')
        ->and($stats['Leads Count This Year']->getValue())->toBe('1')
        ->and($stats['Total Activity This Month']->getValue())->toBe('1')
        ->and($stats['Total Activity This Year']->getValue())->toBe('1');
});

it('scopes lead and activity counts to a sales manager book of leaf reps', function () {
    $manager = User::factory()->create(['department_id' => $this->salesDepartment->id]);
    $manager->assignRole('Area Sales Manager');

    $unit = OrgUnit::factory()->create(['leader_user_id' => $manager->id]);
    $teamMate = User::factory()->create([
        'department_id' => $this->salesDepartment->id,
        'org_unit_id' => $unit->id,
    ]);
    $teamMate->assignRole('Sales Staff');

    $teamLead = Lead::factory()->create(['created_by' => $teamMate->id, 'created_at' => '2026-06-10 10:00:00']);
    $managerLead = Lead::factory()->create(['created_by' => $manager->id, 'created_at' => '2026-06-10 10:00:00']);
    $otherLead = Lead::factory()->create(['created_by' => $this->otherRep->id, 'created_at' => '2026-06-10 10:00:00']);

    Activity::factory()->forLead($teamLead)->create(['user_id' => $teamMate->id, 'performed_at' => '2026-06-10 10:00:00']);
    Activity::factory()->forLead($managerLead)->create(['user_id' => $manager->id, 'performed_at' => '2026-06-10 10:00:00']);
    Activity::factory()->forLead($otherLead)->create(['user_id' => $this->otherRep->id, 'performed_at' => '2026-06-10 10:00:00']);

    actingAs($manager);
    $stats = leadsOverviewStats();

    expect($stats['Leads Count This Month']->getValue())->toBe('1')
        ->and($stats['Leads Count This Year']->getValue())->toBe('1')
        ->and($stats['Total Activity This Month']->getValue())->toBe('1')
        ->and($stats['Total Activity This Year']->getValue())->toBe('1');
});

it('renders as a leads overview stats widget without a title', function () {
    $admin = User::factory()->create();
    $admin->assignRole('Super Admin');
    actingAs($admin);

    Livewire::test(LeadsOverview::class)
        ->assertOk()
        ->assertDontSee('Leads Overview')
        ->assertSee('Leads Count This Month')
        ->assertSee('Total Activity This Year')
        ->assertDontSee('Leads Value This Month');
});

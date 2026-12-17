<?php

namespace Tests\Feature;

use App\Filament\Widgets\LeadsOverview;
use App\Models\Department;
use App\Models\Lead;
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

function leadsOverviewMoney(float $value): string
{
    return (function (float $value): string {
        return $this->money($value);
    })->call(app(LeadsOverview::class), $value);
}

it('sums lead value and counts leads for the current month and year', function () {
    $admin = User::factory()->create();
    $admin->assignRole('Super Admin');
    actingAs($admin);

    Lead::factory()->create(['created_by' => $this->rep->id, 'estimated_revenue' => 1000, 'created_at' => '2026-06-10 10:00:00']);
    Lead::factory()->create(['created_by' => $this->rep->id, 'estimated_revenue' => 2000, 'created_at' => '2026-03-10 10:00:00']);
    Lead::factory()->create(['created_by' => $this->rep->id, 'estimated_revenue' => 3000, 'created_at' => '2025-06-10 10:00:00']);

    $stats = leadsOverviewStats();

    expect($stats)->toHaveKeys([
        'Leads Value This Month',
        'Leads Value This Year',
        'Leads Count This Month',
        'Leads Count This Year',
    ])
        ->and($stats['Leads Value This Month']->getValue())->toBe(leadsOverviewMoney(1000))
        ->and($stats['Leads Value This Year']->getValue())->toBe(leadsOverviewMoney(3000))
        ->and($stats['Leads Count This Month']->getValue())->toBe('1')
        ->and($stats['Leads Count This Year']->getValue())->toBe('2');
});

it('applies the dashboard month and year filters to lead value and counts', function () {
    $admin = User::factory()->create();
    $admin->assignRole('Super Admin');
    actingAs($admin);

    Lead::factory()->create(['created_by' => $this->rep->id, 'estimated_revenue' => 1200, 'created_at' => '2025-03-10 10:00:00']);
    Lead::factory()->create(['created_by' => $this->rep->id, 'estimated_revenue' => 9000, 'created_at' => '2025-04-10 10:00:00']);

    $stats = leadsOverviewStats(['year' => 2025, 'month' => 3]);

    expect($stats)->toHaveKeys([
        'Leads Value — March 2025',
        'Leads Value — 2025',
        'Leads Count — March 2025',
        'Leads Count — 2025',
    ])
        ->and($stats['Leads Value — March 2025']->getValue())->toBe(leadsOverviewMoney(1200))
        ->and($stats['Leads Value — 2025']->getValue())->toBe(leadsOverviewMoney(10200))
        ->and($stats['Leads Count — March 2025']->getValue())->toBe('1')
        ->and($stats['Leads Count — 2025']->getValue())->toBe('2');
});

it('scopes lead value and counts to the signed-in sales rep', function () {
    Lead::factory()->create(['created_by' => $this->rep->id, 'estimated_revenue' => 1000, 'created_at' => '2026-06-10 10:00:00']);
    Lead::factory()->create(['created_by' => $this->otherRep->id, 'estimated_revenue' => 5000, 'created_at' => '2026-06-10 10:00:00']);

    actingAs($this->rep);
    $stats = leadsOverviewStats();

    expect($stats['Leads Value This Month']->getValue())->toBe(leadsOverviewMoney(1000))
        ->and($stats['Leads Value This Year']->getValue())->toBe(leadsOverviewMoney(1000))
        ->and($stats['Leads Count This Month']->getValue())->toBe('1')
        ->and($stats['Leads Count This Year']->getValue())->toBe('1');
});

it('renders as a leads overview stats widget', function () {
    $admin = User::factory()->create();
    $admin->assignRole('Super Admin');
    actingAs($admin);

    Livewire::test(LeadsOverview::class)
        ->assertOk()
        ->assertSee('Leads Overview')
        ->assertSee('Leads Value This Month')
        ->assertSee('Leads Count This Year');
});

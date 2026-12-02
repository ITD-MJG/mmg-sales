<?php

namespace Tests\Feature;

use App\Filament\Widgets\LeadStatusChart;
use App\Filament\Widgets\SalesKpiWidget;
use App\Models\Department;
use App\Models\Lead;
use App\Models\Order;
use App\Models\Target;
use App\Models\User;
use App\Services\DashboardMetricsService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Filament\Widgets\StatsOverviewWidget\Stat;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;

use function Pest\Laravel\actingAs;

uses(RefreshDatabase::class);

/**
 * The Sales and Analytics dashboards are company reporting for anyone outside
 * the departments that carry the number. Only Sales and Marketing hold a
 * personal book, so only they stay scoped to their own records.
 */
beforeEach(function () {
    $this->travelTo(Carbon::parse('2026-06-15 09:00:00'));

    $this->seed(RolesAndPermissionsSeeder::class);

    $this->salesDepartment = Department::factory()->create(['name' => Department::SALES]);
    $this->financeDepartment = Department::factory()->create(['name' => 'Finance']);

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

    // The same own-records role as the reps: the department, not the role,
    // decides whether the dashboard is narrowed.
    $this->financeUser = User::factory()->create([
        'name' => 'Finance User',
        'department_id' => $this->financeDepartment->id,
    ]);
    $this->financeUser->assignRole('Sales Staff');
});

afterEach(function () {
    $this->travelBack();
});

/**
 * @return array<string, Stat>
 */
function departmentKpiStats(string $widgetClass): array
{
    $stats = (function (): array {
        return $this->getStats();
    })->call(app($widgetClass));

    return collect($stats)->keyBy(fn (Stat $stat): string => (string) $stat->getLabel())->all();
}

it('resolves dashboard visibility from the department rather than the role', function () {
    expect(LeadStatusChart::dashboardUserIds($this->rep))->toBe([$this->rep->id])
        ->and(LeadStatusChart::dashboardUserIds($this->financeUser))->toBeNull();
});

it('counts every rep in the KPI row for a viewer outside sales and marketing', function () {
    Order::factory()->create(['sales_id' => $this->rep->id, 'order_date' => '2026-06-10', 'total_amount' => 1000]);
    Order::factory()->create(['sales_id' => $this->otherRep->id, 'order_date' => '2026-06-11', 'total_amount' => 3000]);

    actingAs($this->financeUser);
    $stats = departmentKpiStats(SalesKpiWidget::class);

    expect($stats['Order Value This Month']->getValue())->toContain('4.000')
        ->and($stats['Orders This Month']->getValue())->toBe('2');
});

it('measures company revenue against the summed targets for a viewer outside sales and marketing', function () {
    Target::create(['user_id' => $this->rep->id, 'year' => 2026, 'month' => 6, 'monthly_target' => 2000]);
    Target::create(['user_id' => $this->otherRep->id, 'year' => 2026, 'month' => 6, 'monthly_target' => 2000]);
    Order::factory()->create(['sales_id' => $this->rep->id, 'order_date' => '2026-06-10', 'total_amount' => 1000]);
    Order::factory()->create(['sales_id' => $this->otherRep->id, 'order_date' => '2026-06-11', 'total_amount' => 3000]);

    actingAs($this->financeUser);
    $stats = departmentKpiStats(SalesKpiWidget::class);

    // 4000 sold against the 4000 the two reps were set for the month.
    expect($stats['Order Value This Month']->getDescription())->toContain('100.0%');
});

it('keeps a sales rep scoped to their own KPI row', function () {
    Order::factory()->create(['sales_id' => $this->rep->id, 'order_date' => '2026-06-10', 'total_amount' => 1000]);
    Order::factory()->create(['sales_id' => $this->otherRep->id, 'order_date' => '2026-06-11', 'total_amount' => 3000]);

    actingAs($this->rep);
    $stats = departmentKpiStats(SalesKpiWidget::class);

    expect($stats['Order Value This Month']->getValue())->toContain('1.000')
        ->and($stats['Orders This Month']->getValue())->toBe('1');
});

it('counts every lead in the funnel for a viewer outside sales and marketing', function () {
    Lead::factory()->count(2)->create(['created_by' => $this->rep->id, 'status' => 'new']);
    Lead::factory()->count(3)->create(['created_by' => $this->otherRep->id, 'status' => 'new']);

    actingAs($this->financeUser);
    expect(array_sum((new LeadStatusChart)->getChartData()['values']))->toBe(5);

    actingAs($this->rep);
    expect(array_sum((new LeadStatusChart)->getChartData()['values']))->toBe(2);
});

it('sums every rep into a month when the metrics service is asked for no particular rep', function () {
    Target::create(['user_id' => $this->rep->id, 'year' => 2026, 'month' => 6, 'monthly_target' => 2000]);
    Target::create(['user_id' => $this->otherRep->id, 'year' => 2026, 'month' => 6, 'monthly_target' => 3000]);

    $metrics = app(DashboardMetricsService::class);
    $months = $metrics->recentMonths();

    expect($metrics->monthlyTargets($months, $this->rep->id)['2026-6'])->toBe(2000.0)
        ->and($metrics->monthlyTargets($months)['2026-6'])->toBe(5000.0);
});

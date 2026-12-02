<?php

namespace Tests\Feature;

use App\DTOs\ReportFilterData;
use App\Filament\Pages\AnalyticsDashboard;
use App\Filament\Pages\SalesDashboard;
use App\Filament\Widgets\MonthlyOrderChart;
use App\Filament\Widgets\Reports\RevenueByPrincipalWidget;
use App\Filament\Widgets\Reports\SalesReportStatsWidget;
use App\Filament\Widgets\RevenueByPrincipalChart;
use App\Filament\Widgets\TopVisitedCustomersChart;
use App\Models\Order;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Filament\Widgets\StatsOverviewWidget\Stat;
use Filament\Widgets\WidgetConfiguration;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Livewire\Livewire;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\seed;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->travelTo(Carbon::parse('2026-06-15 09:00:00'));
    seed(RolesAndPermissionsSeeder::class);

    $this->admin = User::factory()->create();
    $this->admin->assignRole('Super Admin');
    actingAs($this->admin);
});

afterEach(function () {
    $this->travelBack();
});

/**
 * @param  array<string, mixed>  $filters
 * @return array<string, Stat>
 */
function reportStats(array $filters): array
{
    $stats = (function () use ($filters): array {
        $this->pageFilters = $filters;

        return $this->getStats();
    })->call(app(SalesReportStatsWidget::class));

    return collect($stats)->keyBy(fn (Stat $stat): string => (string) $stat->getLabel())->all();
}

it('opens the dashboards on an empty period, which the widgets read as this year', function () {
    Order::factory()->create(['order_date' => '2024-03-05', 'total_amount' => 1000]);
    Order::factory()->create(['order_date' => now()->startOfYear()->toDateString(), 'total_amount' => 1000]);

    foreach ([SalesDashboard::class, AnalyticsDashboard::class] as $page) {
        $component = Livewire::test($page);

        expect($component->get('filters'))->toBe(['month' => null, 'year' => null]);

        $currentYear = ReportFilterData::fromArray($component->get('filters'));

        expect($currentYear->startDate->toDateString())->toBe(now()->startOfYear()->toDateString())
            ->and($currentYear->endDate->toDateString())->toBe(now()->endOfYear()->toDateString())
            ->and(Order::query()->whereBetween('order_date', [$currentYear->startDate, $currentYear->endDate])->count())->toBe(1);
    }
});

it('filters both dashboards by month and year rather than a date range', function () {
    foreach ([SalesDashboard::class, AnalyticsDashboard::class] as $page) {
        $fields = Livewire::test($page)->instance()->getFiltersForm()->getFlatFields(withHidden: true);

        expect(array_keys($fields))->toBe(['month', 'year'])
            ->and($fields['month']->isRequired())->toBeFalse()
            ->and($fields['year']->isRequired())->toBeFalse();
    }
});

it('turns the selected month and year into the widget date range', function () {
    $filters = ReportFilterData::fromArray(['month' => 6, 'year' => 2026]);

    expect($filters->startDate->toDateString())->toBe('2026-06-01')
        ->and($filters->endDate->toDateString())->toBe('2026-06-30')
        ->and($filters->getPrimaryDateRangeLabel())->toBe('June 2026');

    $page = Livewire::test(AnalyticsDashboard::class)->set('filters.month', 6)->set('filters.year', 2026);

    expect($page->get('filters'))->toMatchArray(['month' => 6, 'year' => 2026]);
});

it('gives the reports widgets the page period, so one filter moves every panel', function () {
    Order::factory()->create(['order_date' => '2026-06-10', 'total_amount' => 1000]);
    Order::factory()->create(['order_date' => '2025-06-10', 'total_amount' => 500]);

    $thisMonth = reportStats([
        'start_date' => '2026-06-01',
        'end_date' => '2026-06-30',
    ]);

    $lastYear = reportStats([
        'start_date' => '2025-06-01',
        'end_date' => '2025-06-30',
    ]);

    expect($thisMonth['Total Orders']->getValue())->toBe('1')
        ->and($lastYear['Total Orders']->getValue())->toBe('1');
});

it('reads the analytics period from the dashboard filters rather than the calendar year', function () {
    Order::factory()->create(['order_date' => '2026-03-10', 'total_amount' => 1000]);

    $stats = reportStats([
        'start_date' => '2026-01-01',
        'end_date' => '2026-12-31',
    ]);

    expect($stats['Total Orders']->getValue())->toBe('1');
});

it('keeps the dashboards free of per-dashboard charts that duplicate the reports', function () {
    $widgets = array_map(
        fn (string|WidgetConfiguration $widget): string => $widget instanceof WidgetConfiguration ? $widget->widget : $widget,
        (new AnalyticsDashboard)->getWidgets(),
    );

    expect($widgets)
        ->not->toContain(MonthlyOrderChart::class)
        ->not->toContain(RevenueByPrincipalChart::class)
        ->not->toContain(TopVisitedCustomersChart::class)
        ->toContain(RevenueByPrincipalWidget::class);
});

<?php

namespace App\Filament\Widgets;

use App\DTOs\ReportFilterData;
use App\Filament\Widgets\Concerns\FormatsKpiValues;
use App\Models\Target;
use App\Services\DashboardMetricsService;
use App\Services\TargetScopeService;
use Filament\Widgets\Concerns\InteractsWithPageFilters;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;
use Illuminate\Support\Facades\Auth;

/**
 * The rep's own numbers for the period, above every chart on the Sales
 * dashboard. Scoped to the signed-in user alone, matching how a target row is
 * held per rep per month, unless the viewer sits outside Sales and Marketing
 * and therefore sees the whole company.
 */
class SalesKpiWidget extends StatsOverviewWidget
{
    use FormatsKpiValues;
    use InteractsWithPageFilters;

    protected int|string|array $columnSpan = 'full';

    protected static ?int $sort = 1;

    protected function getStats(): array
    {
        $user = Auth::user();

        if (! $user) {
            return [];
        }

        $metrics = app(DashboardMetricsService::class);
        $wholeCompany = ! $user->isSalesOrMarketingDepartment();
        // A manager is measured on their book, so the target and the revenue it
        // is compared against have to come from the same set of reps.
        $bookIds = $wholeCompany ? null : TargetScopeService::viewerIds($user);
        $ownRecords = $bookIds;
        $period = $this->period();

        $targetScope = fn () => Target::query()
            ->when($bookIds !== null, fn ($query) => $query->whereIn('user_id', $bookIds));

        $monthlyTarget = (float) $targetScope()
            ->where('year', $period['year'])
            ->when($period['month'] !== null, fn ($query) => $query->where('month', $period['month']))
            ->sum('monthly_target');

        $annualTarget = (float) $targetScope()
            ->where('year', $period['year'])
            ->sum('monthly_target');

        $monthlyRevenue = $metrics->revenue($period['start'], $period['end'], $ownRecords);
        $annualRevenue = $metrics->revenue($period['yearStart'], $period['yearEnd'], $ownRecords);

        $monthlyOrders = $metrics->orderCount($period['start'], $period['end'], $ownRecords);
        $lastPeriodOrders = $metrics->orderCount($period['previousStart'], $period['previousEnd'], $ownRecords);
        $annualOrders = $metrics->orderCount($period['yearStart'], $period['yearEnd'], $ownRecords);
        $lastYearOrders = $metrics->orderCount(
            $period['yearStart']->copy()->subYear(),
            $period['yearEnd']->copy()->subYear(),
            $ownRecords,
        );

        return [
            Stat::make($this->withPeriod('Order Value This Month', 'Order Value', $period['monthLabel']), $this->money($monthlyRevenue))
                ->description($this->targetDescription($monthlyRevenue, $monthlyTarget, 'monthly'))
                ->descriptionIcon('heroicon-m-flag')
                ->color($this->achievementColor($monthlyRevenue, $monthlyTarget)),

            Stat::make($this->withPeriod('Order Value This Year', 'Order Value', $period['yearLabel']), $this->money($annualRevenue))
                ->description($this->targetDescription($annualRevenue, $annualTarget, 'annual'))
                ->descriptionIcon('heroicon-m-chart-bar')
                ->color($this->achievementColor($annualRevenue, $annualTarget)),

            Stat::make($this->withPeriod('Orders This Month', 'Orders', $period['monthLabel']), number_format($monthlyOrders))
                ->description($this->orderTrend($monthlyOrders, $lastPeriodOrders))
                ->descriptionIcon('heroicon-m-shopping-cart')
                ->color($monthlyOrders > $lastPeriodOrders ? 'success' : 'gray'),

            Stat::make($this->withPeriod('Orders This Year', 'Orders', $period['yearLabel']), number_format($annualOrders))
                ->description($this->orderTrend($annualOrders, $lastYearOrders, 'last year'))
                ->descriptionIcon('heroicon-m-shopping-cart')
                ->color($annualOrders > $lastYearOrders ? 'success' : 'gray'),
        ];
    }

    private function period(): array
    {
        $filters = $this->pageFilters ?? [];
        $hasMonth = filled($filters['month'] ?? null);
        $hasYear = filled($filters['year'] ?? null);

        if (! $hasMonth && ! $hasYear) {
            $now = now();

            return [
                'start' => $now->copy()->startOfMonth(),
                'end' => $now->copy()->endOfMonth(),
                'previousStart' => $now->copy()->subMonthNoOverflow()->startOfMonth(),
                'previousEnd' => $now->copy()->subMonthNoOverflow()->endOfMonth(),
                'yearStart' => $now->copy()->startOfYear(),
                'yearEnd' => $now->copy()->endOfYear(),
                'year' => $now->year,
                'month' => $now->month,
                'monthLabel' => null,
                'yearLabel' => null,
            ];
        }

        $filter = ReportFilterData::fromArray($filters);
        $start = $filter->startDate->copy()->startOfMonth();
        $end = $filter->endDate->copy()->endOfMonth();
        $year = $hasYear ? (int) $filters['year'] : now()->year;
        $wholeYear = $hasYear && ! $hasMonth;

        return [
            'start' => $start,
            'end' => $end,
            'previousStart' => $wholeYear
                ? $start->copy()->subYear()->startOfYear()
                : $start->copy()->subMonthNoOverflow()->startOfMonth(),
            'previousEnd' => $wholeYear
                ? $start->copy()->subYear()->endOfYear()
                : $start->copy()->subMonthNoOverflow()->endOfMonth(),
            'yearStart' => now()->setYear($year)->startOfYear(),
            'yearEnd' => now()->setYear($year)->endOfYear(),
            'year' => $year,
            'month' => $hasMonth ? (int) $filters['month'] : null,
            'monthLabel' => $hasMonth ? $start->format('F Y') : (string) $year,
            'yearLabel' => $hasYear ? (string) $year : null,
        ];
    }

    private function withPeriod(string $default, string $label, ?string $period): string
    {
        return $period === null ? $default : "{$label} — {$period}";
    }
}

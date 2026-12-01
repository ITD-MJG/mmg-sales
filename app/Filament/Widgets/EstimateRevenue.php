<?php

namespace App\Filament\Widgets;

use App\Filament\Traits\HasVisibilityScope;
use App\Models\Lead;
use App\Models\Target;
use App\Services\PrincipalScopeService;
use Filament\Widgets\ChartWidget;

class EstimateRevenue extends ChartWidget
{
    use HasVisibilityScope;

    protected ?string $heading = 'Expected Revenue by Closing Month';

    protected int|string|array $columnSpan = 1;

    protected static bool $isLazy = false;

    protected static ?string $height = '280px';

    protected static ?int $sort = 5;

    protected function getData(): array
    {
        $start = now()->startOfMonth();
        $end = $start->copy()->addMonths(11)->endOfMonth();

        $months = collect(range(0, 11))
            ->map(fn (int $offset) => $start->copy()->addMonths($offset));
        $leadQuery = PrincipalScopeService::leads(Lead::query(), auth()->user());
        self::applyDashboardLeadVisibilityScope($leadQuery);

        $revenueByMonth = $leadQuery
            ->whereBetween('expected_closing_date', [$start->toDateString(), $end->toDateString()])
            ->selectRaw("DATE_FORMAT(expected_closing_date, '%Y-%m') as month, SUM(estimated_revenue) as revenue")
            ->groupBy('month')
            ->pluck('revenue', 'month');

        $targetQuery = Target::query();
        self::applyDashboardVisibilityScope($targetQuery, 'user_id');

        $targets = $targetQuery
            ->whereIn('year', $months->pluck('year')->unique())
            ->get(['year', 'month', 'monthly_target'])
            ->groupBy('year');

        // Reported in millions: a month of pipeline runs to eleven digits and
        // overflows the three-column dashboard axis, which then hides the target
        // series entirely. The unit is named on the axis instead.
        $targetValues = $months->map(function ($month) use ($targets): float {
            $monthly = $targets->get($month->year, collect())
                ->where('month', $month->month)
                ->sum('monthly_target');

            return (float) $monthly / 1_000_000;
        });

        return [
            'datasets' => [
                [
                    'label' => 'Expected Revenue (Rp juta)',
                    'data' => $months
                        ->map(fn ($month) => (float) ($revenueByMonth[$month->format('Y-m')] ?? 0) / 1_000_000)
                        ->all(),
                    'backgroundColor' => 'rgba(37, 99, 235, 0.75)',
                    'borderColor' => '#2563eb',
                    'borderWidth' => 1,
                ],
                [
                    'label' => 'Target (Rp juta)',
                    'data' => $targetValues->all(),
                    'backgroundColor' => 'rgba(220, 38, 38, 0.65)',
                    'borderColor' => '#dc2626',
                    'borderWidth' => 1,
                ],
            ],
            'labels' => $months->map(fn ($month) => $month->translatedFormat('M Y'))->all(),
        ];
    }

    protected function getType(): string
    {
        return 'bar';
    }

    protected function getOptions(): array
    {
        return [
            'responsive' => true,
            'maintainAspectRatio' => false,
            'plugins' => [
                'legend' => ['display' => true, 'position' => 'top'],
            ],
            'scales' => [
                'y' => [
                    'beginAtZero' => true,
                    'title' => ['display' => true, 'text' => 'Rp juta'],
                ],
            ],
        ];
    }
}

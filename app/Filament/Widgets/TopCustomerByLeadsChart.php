<?php

namespace App\Filament\Widgets;

use App\Filament\Traits\HasVisibilityScope;
use App\Models\Lead;
use App\Services\PrincipalScopeService;
use Filament\Widgets\ChartWidget;

class TopCustomerByLeadsChart extends ChartWidget
{
    use HasVisibilityScope;

    protected ?string $heading = 'Top Customer by Leads';

    protected ?string $description = 'The five customers with the most leads, all time — the period filter does not change these counts.';

    protected static bool $isLazy = false;

    // The dashboard has four columns and this chart is the only one on its row.
    protected int|string|array $columnSpan = 'full';

    public static function canView(): bool
    {
        return true;
    }

    protected function getData(): array
    {
        $user = auth()->user();

        if (! $user) {
            return ['datasets' => [], 'labels' => []];
        }

        $query = PrincipalScopeService::leads(Lead::query(), $user);
        self::applyDashboardLeadVisibilityScope($query, 'created_by');

        $rows = $query
            ->join('customers', 'customers.id', '=', 'leads.customer_id')
            ->whereNull('customers.deleted_at')
            ->selectRaw('COALESCE(customers.customer_name, customers.name) as customer_name, COUNT(leads.id) as lead_count')
            ->groupBy('customers.id', 'customers.name', 'customers.customer_name')
            ->orderByDesc('lead_count')
            ->orderBy('customer_name')
            ->limit(5)
            ->get();

        $labels = $rows->map(fn ($row): string => (string) $row->customer_name)->all();
        $values = $rows->map(fn ($row): int => (int) $row->lead_count)->all();

        return [
            'labels' => $labels,
            'datasets' => [
                [
                    'label' => 'Leads',
                    'data' => $values,
                    'backgroundColor' => array_slice(self::colors(), 0, count($values)),
                    'borderWidth' => 0,
                ],
            ],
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
            'indexAxis' => 'y',
            'interaction' => [
                'mode' => 'index',
                'intersect' => false,
            ],
            'plugins' => [
                'legend' => [
                    'display' => false,
                ],
                'tooltip' => [
                    'mode' => 'index',
                    'intersect' => false,
                ],
            ],
            'scales' => [
                'x' => [
                    'beginAtZero' => true,
                    'ticks' => [
                        'precision' => 0,
                    ],
                ],
                'y' => [
                    'grid' => [
                        'display' => false,
                    ],
                ],
            ],
        ];
    }

    /**
     * @return list<string>
     */
    private static function colors(): array
    {
        return [
            '#6b7280',
            '#0ea5e9',
            '#f59e0b',
            '#8b5cf6',
            '#06b6d4',
        ];
    }
}

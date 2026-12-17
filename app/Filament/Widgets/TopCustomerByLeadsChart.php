<?php

namespace App\Filament\Widgets;

use App\Filament\Traits\HasVisibilityScope;
use App\Models\Lead;
use App\Services\PrincipalScopeService;
use Filament\Support\RawJs;
use Filament\Widgets\ChartWidget;
use Illuminate\Support\Str;

class TopCustomerByLeadsChart extends ChartWidget
{
    use HasVisibilityScope;

    protected ?string $heading = 'Top Customer by Leads';

    protected ?string $description = 'The five customers with the most leads, all time.';

    protected static bool $isLazy = false;

    // Shares a row equally with Top Sales Representatives.
    protected int|string|array $columnSpan = 2;

    protected ?string $maxHeight = '200px';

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

        // Chart.js clips bar labels past ~20 characters; only the axis label
        // is trimmed, while the tooltip keeps the full customer name.
        $fullCustomerNames = $rows->map(fn ($row): string => (string) $row->customer_name)->all();
        $labels = array_map(fn (string $name): string => Str::limit($name, 17), $fullCustomerNames);
        $values = $rows->map(fn ($row): int => (int) $row->lead_count)->all();

        return [
            'labels' => $labels,
            'datasets' => [
                [
                    'label' => 'Leads',
                    'data' => $values,
                    'backgroundColor' => array_slice(self::colors(), 0, count($values)),
                    'borderWidth' => 0,
                    'maxBarThickness' => 18,
                    'fullCustomerNames' => $fullCustomerNames,
                ],
            ],
        ];
    }

    protected function getType(): string
    {
        return 'bar';
    }

    protected function getOptions(): array|RawJs
    {
        return RawJs::make(<<<'JS'
            {
                responsive: true,
                maintainAspectRatio: false,
                indexAxis: 'y',
                plugins: {
                    legend: {
                        display: false,
                    },
                    tooltip: {
                        callbacks: {
                            title: (items) => {
                                const item = items[0]
                                if (!item) return ''
                                return item.dataset.fullCustomerNames?.[item.dataIndex] ?? item.label
                            },
                        },
                    },
                },
                scales: {
                    x: {
                        beginAtZero: true,
                        ticks: {
                            precision: 0,
                        },
                    },
                    y: {
                        grid: {
                            display: false,
                        },
                    },
                },
            }
            JS);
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

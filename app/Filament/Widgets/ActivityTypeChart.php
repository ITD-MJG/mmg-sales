<?php

namespace App\Filament\Widgets;

use App\Services\ActivityScopeService;
use Filament\Widgets\ChartWidget;

class ActivityTypeChart extends ChartWidget
{
    protected ?string $heading = 'Activity Type';

    protected ?string $description = 'Activities logged by the team by type, all time.';

    protected static bool $isLazy = false;

    // Shares the opening row equally with the horizontal funnel chart.
    protected int|string|array $columnSpan = 2;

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

        $rows = app(ActivityScopeService::class)
            ->getActivityQuery($user)
            ->whereNotNull('type')
            ->selectRaw('type, COUNT(*) as activity_count')
            ->groupBy('type')
            ->orderByDesc('activity_count')
            ->orderBy('type')
            ->pluck('activity_count', 'type');

        $labels = $rows->keys()->map(fn ($type): string => (string) $type)->all();
        $values = $rows->values()->map(fn ($count): int => (int) $count)->all();

        return [
            'labels' => $labels,
            'datasets' => [
                [
                    'label' => 'Activities',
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
            '#f97316',
            '#6366f1',
            '#22c55e',
            '#ef4444',
            '#94a3b8',
            '#ec4899',
            '#84cc16',
            '#14b8a6',
        ];
    }
}

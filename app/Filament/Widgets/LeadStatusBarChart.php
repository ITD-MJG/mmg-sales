<?php

namespace App\Filament\Widgets;

use Filament\Widgets\ChartWidget;

class LeadStatusBarChart extends ChartWidget
{
    protected ?string $heading = 'Sales Funnel (Horizontal Bar)';

    protected ?string $description = 'All leads, all time — the period filter does not change these counts.';

    protected static bool $isLazy = false;

    // Shares the opening row equally with the funnel chart.
    protected int|string|array $columnSpan = 2;

    public static function canView(): bool
    {
        return true;
    }

    protected function getData(): array
    {
        $chart = LeadStatusChart::getChartData();

        return [
            'labels' => $chart['labels'],
            'datasets' => [
                [
                    'label' => 'Leads',
                    'data' => $chart['values'],
                    'backgroundColor' => $chart['colors'],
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
                    // Chart.js draws index 0 at the top on a horizontal bar
                    // chart; reverse so New Lead sits at the bottom and Hold at
                    // the top, matching the funnel band order.
                    'reverse' => true,
                    'grid' => [
                        'display' => false,
                    ],
                ],
            ],
        ];
    }
}

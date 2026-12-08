<?php

use App\Filament\Widgets\Reports\SalesReportStatsWidget;
use App\Filament\Widgets\Reports\SalesStatisticsStatsWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

/** @return list<string> */
function statLabelsFor(string $widgetClass): array
{
    $widget = app($widgetClass);
    $widget->pageFilters = [];

    return array_map(
        fn (Stat $stat): string => (string) $stat->getLabel(),
        (fn () => $this->getStats())->call($widget),
    );
}

test('report stats widgets do not show Average Order Value', function () {
    expect(statLabelsFor(SalesReportStatsWidget::class))
        ->not->toContain('Average Order Value')
        ->toContain('Total Revenue');

    expect(statLabelsFor(SalesStatisticsStatsWidget::class))
        ->not->toContain('Average Order Value')
        ->toContain('Total Revenue');
});

<?php

namespace App\Filament\Resources\Users\Widgets;

use App\DTOs\ReportFilterData;
use App\Services\Reports\TargetReportService;
use Filament\Widgets\Concerns\InteractsWithPageFilters;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;
use NumberFormatter;

/**
 * Target and Order Value for the user whose page this is shown on. The page
 * hands the user in through `pageFilters`, so the numbers come from the same
 * report as the Target Report and cannot drift from it.
 */
class UserTargetStatsWidget extends StatsOverviewWidget
{
    use InteractsWithPageFilters;

    protected int|string|array $columnSpan = 'full';

    protected function getStats(): array
    {
        $data = app(TargetReportService::class)
            ->generate(ReportFilterData::fromArray($this->pageFilters ?? []));

        $formatter = new NumberFormatter('id_ID', NumberFormatter::CURRENCY);
        $formatter->setAttribute(NumberFormatter::MAX_FRACTION_DIGITS, 0);

        $achievement = $data->totalTarget > 0
            ? ($data->totalOrderValue / $data->totalTarget) * 100
            : 0;

        $leadAchievement = $data->totalTarget > 0
            ? ($data->totalLeadValue / $data->totalTarget) * 100
            : 0;

        return [
            Stat::make('Total Target', $formatter->formatCurrency($data->totalTarget, 'IDR'))
                ->description(now()->year.' target'),

            Stat::make('Order Value', $formatter->formatCurrency($data->totalOrderValue, 'IDR'))
                ->description(number_format($achievement, 1).'% of target')
                ->color(match (true) {
                    $achievement >= 100 => 'success',
                    $achievement >= 75 => 'warning',
                    default => 'danger',
                }),

            Stat::make('Total Leads', $formatter->formatCurrency($data->totalLeadValue, 'IDR'))
                ->description(number_format($leadAchievement, 1).'% of target'),
        ];
    }
}

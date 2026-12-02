<?php

namespace App\Filament\Pages\Concerns;

use Filament\Forms\Components\Select;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;

/**
 * Month-and-year Period filter shared by the dashboards.
 *
 * Both selects start empty, which means no period: `ReportFilterData` then
 * scopes the widgets to the current year. A year alone scopes that whole year,
 * a month alone the same month of the current year.
 */
trait HasPeriodFilter
{
    protected function mountPeriodFilter(): void
    {
        $current = $this->filters ?? [];

        // Only the period keys survive, so a session left over from the old
        // start_date/end_date form cannot scope the dashboards by accident.
        $this->filters = [
            'month' => $current['month'] ?? null,
            'year' => $current['year'] ?? null,
        ];

        // `mountHasFilters` has already filled the form with a null state, so the
        // period selects render empty unless the state is pushed in again.
        $this->getFiltersForm()->fill($this->filters);
    }

    protected function periodFilterSection(): Section
    {
        return Section::make('Period')
            ->description('Leave both empty to show the current year.')
            ->columnSpanFull()
            ->schema([
                Grid::make(['default' => 1, 'sm' => 2])
                    ->schema([
                        Select::make('month')
                            ->label('Month')
                            ->options(self::monthOptions())
                            ->placeholder('All months'),
                        Select::make('year')
                            ->label('Year')
                            ->options(self::yearOptions())
                            ->placeholder('All years'),
                    ]),
            ]);
    }

    /**
     * @return array<int, string>
     */
    protected static function monthOptions(): array
    {
        $january = now()->startOfYear();

        return collect(range(1, 12))
            ->mapWithKeys(fn (int $month): array => [$month => $january->copy()->addMonths($month - 1)->translatedFormat('F')])
            ->all();
    }

    /**
     * @return array<int, int>
     */
    protected static function yearOptions(): array
    {
        $current = (int) now()->year;

        return collect(range($current + 1, $current - 4))
            ->mapWithKeys(fn (int $year): array => [$year => $year])
            ->all();
    }
}

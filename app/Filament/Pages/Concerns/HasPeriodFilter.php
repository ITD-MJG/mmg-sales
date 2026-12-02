<?php

namespace App\Filament\Pages\Concerns;

use Filament\Forms\Components\Select;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;

/**
 * Month-and-year Period filter shared by the dashboards.
 *
 * The form keeps only `month` and `year`; `ReportFilterData` turns that pair
 * into the start/end range every widget already expects.
 */
trait HasPeriodFilter
{
    protected function mountPeriodFilter(): void
    {
        if (! isset($this->filters['month'], $this->filters['year'])) {
            $this->filters = [
                'month' => now()->month,
                'year' => now()->year,
            ];
        }

        // `mountHasFilters` has already filled the form with a null state, so the
        // period selects render empty unless the state is pushed in again.
        $this->getFiltersForm()->fill($this->filters);
    }

    protected function periodFilterSection(): Section
    {
        return Section::make('Period')
            ->columnSpanFull()
            ->schema([
                Grid::make(['default' => 1, 'sm' => 2])
                    ->schema([
                        Select::make('month')
                            ->label('Month')
                            ->options(self::monthOptions())
                            ->default(now()->month)
                            ->required(),
                        Select::make('year')
                            ->label('Year')
                            ->options(self::yearOptions())
                            ->default(now()->year)
                            ->required(),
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

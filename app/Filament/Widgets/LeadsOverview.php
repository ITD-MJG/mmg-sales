<?php

namespace App\Filament\Widgets;

use App\DTOs\ReportFilterData;
use App\Filament\Traits\HasVisibilityScope;
use App\Filament\Widgets\Concerns\FormatsKpiValues;
use App\Models\Lead;
use App\Models\User;
use App\Services\PrincipalScopeService;
use Carbon\CarbonInterface;
use Filament\Widgets\Concerns\InteractsWithPageFilters;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;

class LeadsOverview extends StatsOverviewWidget
{
    use FormatsKpiValues;
    use HasVisibilityScope;
    use InteractsWithPageFilters;

    protected ?string $heading = 'Leads Overview';

    protected int|string|array $columnSpan = 'full';

    protected static bool $isLazy = false;

    protected static ?int $sort = 1;

    public static function canView(): bool
    {
        return true;
    }

    protected function getStats(): array
    {
        $user = Auth::user();

        if (! $user) {
            return [];
        }

        $period = $this->period();

        $monthValue = (float) $this->scopedLeads($user, $period['start'], $period['end'])->sum('estimated_revenue');
        $yearValue = (float) $this->scopedLeads($user, $period['yearStart'], $period['yearEnd'])->sum('estimated_revenue');
        $monthCount = $this->scopedLeads($user, $period['start'], $period['end'])->count();
        $yearCount = $this->scopedLeads($user, $period['yearStart'], $period['yearEnd'])->count();

        return [
            Stat::make($this->withPeriod('Leads Value This Month', 'Leads Value', $period['monthLabel']), $this->money($monthValue))
                ->description('Estimated lead revenue')
                ->descriptionIcon('heroicon-m-banknotes')
                ->color('gray'),

            Stat::make($this->withPeriod('Leads Value This Year', 'Leads Value', $period['yearLabel']), $this->money($yearValue))
                ->description('Estimated lead revenue')
                ->descriptionIcon('heroicon-m-banknotes')
                ->color('gray'),

            Stat::make($this->withPeriod('Leads Count This Month', 'Leads Count', $period['monthLabel']), number_format($monthCount))
                ->description('Leads created')
                ->descriptionIcon('heroicon-m-user-group')
                ->color('gray'),

            Stat::make($this->withPeriod('Leads Count This Year', 'Leads Count', $period['yearLabel']), number_format($yearCount))
                ->description('Leads created')
                ->descriptionIcon('heroicon-m-user-group')
                ->color('gray'),
        ];
    }

    private function scopedLeads(User $user, CarbonInterface $start, CarbonInterface $end): Builder
    {
        $query = PrincipalScopeService::leads(Lead::query(), $user);
        self::applyDashboardLeadVisibilityScope($query, 'created_by');

        return $query->whereBetween('created_at', [$start, $end]);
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
                'yearStart' => $now->copy()->startOfYear(),
                'yearEnd' => $now->copy()->endOfYear(),
                'monthLabel' => null,
                'yearLabel' => null,
            ];
        }

        $filter = ReportFilterData::fromArray($filters);
        $start = $filter->startDate->copy()->startOfMonth();
        $end = $filter->endDate->copy()->endOfMonth();
        $year = $hasYear ? (int) $filters['year'] : now()->year;

        return [
            'start' => $start,
            'end' => $end,
            'yearStart' => now()->setYear($year)->startOfYear(),
            'yearEnd' => now()->setYear($year)->endOfYear(),
            'monthLabel' => $hasMonth ? $start->format('F Y') : (string) $year,
            'yearLabel' => $hasYear ? (string) $year : null,
        ];
    }

    private function withPeriod(string $default, string $label, ?string $period): string
    {
        return $period === null ? $default : "{$label} — {$period}";
    }
}

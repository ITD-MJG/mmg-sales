<?php

namespace App\Filament\Widgets;

use App\DTOs\ReportFilterData;
use App\Filament\Widgets\Concerns\FormatsKpiValues;
use App\Models\Activity;
use App\Models\Lead;
use App\Models\User;
use App\Services\ActivityScopeService;
use App\Services\PrincipalScopeService;
use App\Services\TargetScopeService;
use Carbon\CarbonInterface;
use Filament\Widgets\Concerns\InteractsWithPageFilters;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;

class LeadsOverview extends StatsOverviewWidget
{
    use FormatsKpiValues;
    use InteractsWithPageFilters;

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
        $bookIds = ! $user->isSalesOrMarketingDepartment()
            ? null
            : TargetScopeService::viewerIds($user);

        $monthCount = $this->scopedLeads($user, $bookIds, $period['start'], $period['end'])->count();
        $yearCount = $this->scopedLeads($user, $bookIds, $period['yearStart'], $period['yearEnd'])->count();
        $monthActivityCount = $this->scopedActivities($user, $bookIds, $period['start'], $period['end'])->count();
        $yearActivityCount = $this->scopedActivities($user, $bookIds, $period['yearStart'], $period['yearEnd'])->count();

        return [
            Stat::make($this->withPeriod('Leads Count This Month', 'Leads Count', $period['monthLabel']), number_format($monthCount))
                ->description('Leads created')
                ->descriptionIcon('heroicon-m-user-group')
                ->color('gray'),

            Stat::make($this->withPeriod('Leads Count This Year', 'Leads Count', $period['yearLabel']), number_format($yearCount))
                ->description('Leads created')
                ->descriptionIcon('heroicon-m-user-group')
                ->color('gray'),

            Stat::make($this->withPeriod('Total Activity This Month', 'Total Activity', $period['monthLabel']), number_format($monthActivityCount))
                ->description('Activities logged')
                ->descriptionIcon('heroicon-m-clipboard-document-check')
                ->color('gray'),

            Stat::make($this->withPeriod('Total Activity This Year', 'Total Activity', $period['yearLabel']), number_format($yearActivityCount))
                ->description('Activities logged')
                ->descriptionIcon('heroicon-m-clipboard-document-check')
                ->color('gray'),
        ];
    }

    /**
     * @param  list<int>|null  $bookIds
     */
    private function scopedLeads(User $user, ?array $bookIds, CarbonInterface $start, CarbonInterface $end): Builder
    {
        $query = PrincipalScopeService::leads(Lead::query(), $user);

        if ($bookIds !== null) {
            $query->where(function (Builder $scoped) use ($bookIds): void {
                $scoped->whereIn('created_by', $bookIds)
                    ->orWhereHas('collaborators', fn (Builder $collaborators): Builder => $collaborators->whereIn('users.id', $bookIds));
            });
        }

        return $query->whereBetween('created_at', [$start, $end]);
    }

    /**
     * @param  list<int>|null  $bookIds
     */
    private function scopedActivities(User $user, ?array $bookIds, CarbonInterface $start, CarbonInterface $end): Builder
    {
        if ($bookIds === null) {
            return Activity::query()->whereBetween('performed_at', [$start, $end]);
        }

        return app(ActivityScopeService::class)
            ->getActivityQuery($user)
            ->whereIn('user_id', $bookIds)
            ->whereBetween('performed_at', [$start, $end]);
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

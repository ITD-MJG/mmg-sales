<?php

namespace App\Services\Reports;

use App\DTOs\ReportFilterData;
use App\DTOs\TargetReportData;
use App\Models\Opportunity;
use App\Models\Order;
use App\Models\Target;
use App\Models\User;
use App\Services\OrgScopeService;
use App\Services\PrincipalScopeService;
use App\Services\TargetScopeService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;

class TargetReportService
{
    public function generate(ReportFilterData $filters): TargetReportData
    {
        return Cache::remember(
            "target_report_{$filters->toCacheKey()}",
            now()->addMinutes(5),
            fn () => $this->calculateReport($filters)
        );
    }

    private function calculateReport(ReportFilterData $filters): TargetReportData
    {
        $months = $this->monthAxis($filters);

        $targets = $this->targetsByMonth($filters, $months);
        $leadValues = $this->leadValueByMonth($filters);
        $orderValues = $this->orderValueByMonth($filters, 'total_amount');
        $paidValues = $this->orderValueByMonth($filters, 'COALESCE('.Order::paidAmountSubquery().', 0)');

        $monthlyComparison = $months->map(function (array $month) use ($targets, $leadValues, $orderValues, $paidValues): array {
            $key = $month['key'];

            return [
                'period' => $month['label'],
                'year' => $month['year'],
                'month' => $month['month'],
                'target' => (float) ($targets[$key] ?? 0),
                'lead_value' => (float) ($leadValues[$key] ?? 0),
                'order_value' => (float) ($orderValues[$key] ?? 0),
                'paid_value' => (float) ($paidValues[$key] ?? 0),
            ];
        });

        return new TargetReportData(
            monthlyComparison: $monthlyComparison,
            totalTarget: (float) $monthlyComparison->sum('target'),
            totalLeadValue: (float) $monthlyComparison->sum('lead_value'),
            totalOrderValue: (float) $monthlyComparison->sum('order_value'),
        );
    }

    /**
     * Continuous month axis across the selected range so gaps render as zero
     * instead of collapsing the x-axis.
     *
     * @return Collection<int, array{key: string, label: string, year: int, month: int}>
     */
    private function monthAxis(ReportFilterData $filters): Collection
    {
        $months = collect();
        $cursor = $filters->startDate->copy()->startOfMonth();
        $last = $filters->endDate->copy()->startOfMonth();

        while ($cursor->lessThanOrEqualTo($last)) {
            $months->push([
                'key' => $cursor->format('Y-m'),
                'label' => $cursor->format('M Y'),
                'year' => (int) $cursor->year,
                'month' => (int) $cursor->month,
            ]);

            $cursor->addMonth();
        }

        return $months;
    }

    /**
     * A month's target is the sum of its `monthly_target` rows for the selected
     * representatives, keyed by `Y-m` for the chart axis.
     *
     * @param  Collection<int, array{key: string, label: string, year: int, month: int}>  $months
     * @return array<string, float>
     */
    private function targetsByMonth(ReportFilterData $filters, Collection $months): array
    {
        $years = $months->pluck('year')->unique()->values();

        $query = Target::query()->whereIn('year', $years);

        if ($filters->userId) {
            // Picking a manager reports the book they carry, not the row they
            // used to type for themselves.
            $picked = User::find($filters->userId);

            $query->whereIn(
                'user_id',
                $picked ? TargetScopeService::ownerIdsFor($picked) : [$filters->userId],
            );
        } elseif (! empty($filters->userIds)) {
            $query->whereIn('user_id', $filters->userIds);
        } else {
            // Unfiltered means the whole company: a manager's row would be
            // counted on top of the reps whose numbers it already is.
            $query->whereHas('user', fn (Builder $user): Builder => OrgScopeService::onlyLeaves($user));
        }

        $monthly = $query->get(['year', 'month', 'monthly_target'])
            ->groupBy(fn (Target $target): string => "{$target->year}-{$target->month}")
            ->map(fn (Collection $group): float => (float) $group->sum('monthly_target'));

        $resolved = [];

        foreach ($months as $month) {
            $resolved[$month['key']] = $monthly->get("{$month['year']}-{$month['month']}", 0.0);
        }

        return $resolved;
    }

    /**
     * Lead value is the estimated revenue of the opportunities those leads
     * became — the thin `leads` table carries no monetary column after the
     * 2026-09-26 split.
     *
     * @return array<string, float>
     */
    private function leadValueByMonth(ReportFilterData $filters): array
    {
        $query = Opportunity::query()
            ->whereBetween('created_at', [$filters->startDate, $filters->endDate])
            ->when($filters->userId, fn (Builder $q) => $q->where('created_by', $filters->userId))
            ->when(! empty($filters->userIds), fn (Builder $q) => $q->whereIn('created_by', $filters->userIds))
            ->when($filters->customerId, fn (Builder $q) => $q->where('customer_id', $filters->customerId));

        return $this->monthlyTotals(
            PrincipalScopeService::applyToOpportunities($query, $filters->principalIds),
            'created_at',
            'estimated_revenue',
        );
    }

    /**
     * @return array<string, float>
     */
    private function orderValueByMonth(ReportFilterData $filters, string $valueExpression): array
    {
        $query = Order::query()
            ->whereBetween('order_date', [$filters->startDate, $filters->endDate])
            ->when($filters->userId, fn (Builder $q) => $q->where('created_by', $filters->userId))
            ->when(! empty($filters->userIds), fn (Builder $q) => $q->whereIn('created_by', $filters->userIds))
            ->when($filters->principalId, fn (Builder $q) => $q->where('principal_id', $filters->principalId))
            ->when($filters->distributorId, fn (Builder $q) => $q->where('distributor_id', $filters->distributorId))
            ->when($filters->customerId, fn (Builder $q) => $q->where('end_customer_id', $filters->customerId))
            ->when($filters->territoryId, fn (Builder $q) => $q
                ->leftJoin('users', 'orders.created_by', '=', 'users.id')
                ->whereIn('users.id', OrgScopeService::userIdsInTerritory((int) $filters->territoryId)));

        return $this->monthlyTotals(
            PrincipalScopeService::applyToOrders($query, $filters->principalIds),
            'order_date',
            $valueExpression,
        );
    }

    /**
     * @return array<string, float>
     */
    private function monthlyTotals(Builder $query, string $dateColumn, string $valueColumn): array
    {
        $driver = $query->getConnection()->getDriverName();

        $keyExpression = match ($driver) {
            'sqlite' => "strftime('%Y-%m', {$dateColumn})",
            'pgsql' => "to_char({$dateColumn}, 'YYYY-MM')",
            default => "DATE_FORMAT({$dateColumn}, '%Y-%m')",
        };

        return $query
            ->selectRaw("{$keyExpression} as month_key, SUM({$valueColumn}) as total")
            ->groupBy('month_key')
            ->pluck('total', 'month_key')
            ->map(fn ($total): float => (float) $total)
            ->toArray();
    }
}

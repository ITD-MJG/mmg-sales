<?php

namespace App\Services\Reports;

use App\DTOs\ReportFilterData;
use App\DTOs\TargetReportData;
use App\Models\Lead;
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

        $ownerIds = $this->ownerIds($filters);

        if ($ownerIds !== null) {
            $query->whereIn('user_id', $ownerIds);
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
        $ownerIds = $this->ownerIds($filters);

        // A lead belongs to its creator and to every collaborator it was handed
        // to, the same contract the dashboard reads leads by.
        $query = Lead::query()
            ->whereBetween('created_at', [$filters->startDate, $filters->endDate])
            ->when($ownerIds !== null, fn (Builder $q) => $q->where(function (Builder $owned) use ($ownerIds): void {
                $owned->whereIn('created_by', $ownerIds)
                    ->orWhereHas('collaborators', fn (Builder $collaborators): Builder => $collaborators->whereIn('users.id', $ownerIds));
            }))
            ->when($filters->customerId, fn (Builder $q) => $q->where('customer_id', $filters->customerId));

        return $this->monthlyTotals(
            PrincipalScopeService::applyToLeads($query, $filters->principalIds),
            'created_at',
            'estimated_revenue',
        );
    }

    /**
     * @return array<string, float>
     */
    private function orderValueByMonth(ReportFilterData $filters, string $valueExpression): array
    {
        $ownerIds = $this->ownerIds($filters);

        // Attributed by `sales_id`, never `created_by`: orders arrive from a
        // spreadsheet import one administrator runs, so the creator column
        // credits every order to the importer instead of the rep who sold it.
        $query = Order::query()
            ->whereBetween('order_date', [$filters->startDate, $filters->endDate])
            ->when($ownerIds !== null, fn (Builder $q) => $q->whereIn('sales_id', $ownerIds))
            ->when($filters->principalId, fn (Builder $q) => $q->where('principal_id', $filters->principalId))
            ->when($filters->distributorId, fn (Builder $q) => $q->where('distributor_id', $filters->distributorId))
            ->when($filters->customerId, fn (Builder $q) => $q->where('end_customer_id', $filters->customerId))
            ->when($filters->territoryId, fn (Builder $q) => $q->whereIn('sales_id', OrgScopeService::userIdsInTerritory((int) $filters->territoryId)));

        return $this->monthlyTotals(
            PrincipalScopeService::applyToOrders($query, $filters->principalIds),
            'order_date',
            $valueExpression,
        );
    }

    /**
     * The users whose numbers this report adds up, or null for the whole
     * company. Picking a manager reports the book they carry (their team's
     * reps), so a manager's target is read against the team's leads and orders
     * rather than the few they entered themselves.
     *
     * @return list<int>|null
     */
    private function ownerIds(ReportFilterData $filters): ?array
    {
        if ($filters->userId) {
            $picked = User::find($filters->userId);

            return $picked ? TargetScopeService::ownerIdsFor($picked) : [(int) $filters->userId];
        }

        return empty($filters->userIds) ? null : array_map('intval', $filters->userIds);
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

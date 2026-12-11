<?php

namespace App\Services\Reports;

use App\DTOs\ReportFilterData;
use App\DTOs\SalesReportData;
use App\Models\Order;
use App\Models\OrgUnit;
use App\Models\Territory;
use App\Services\OrgScopeService;
use App\Services\PrincipalScopeService;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;

class SalesReportService
{
    public function generate(ReportFilterData $filters): SalesReportData
    {
        return Cache::remember(
            "sales_report_{$filters->toCacheKey()}",
            now()->addMinutes(5),
            fn () => $this->calculateReport($filters)
        );
    }

    private function calculateReport(ReportFilterData $filters): SalesReportData
    {
        $primaryQuery = $this->buildBaseQuery($filters);

        $totalRevenue = (clone $primaryQuery)->sum('total_amount');
        $totalNetSales = (clone $primaryQuery)->sum('net_sales_total');

        // Derive gross sales from order_items since total_hna_gross_sales was dropped
        $totalGrossSales = (clone $this->buildBaseQueryWithItems($filters))
            ->sum('order_items.subtotal');

        $totalOrders = (clone $primaryQuery)->count();
        $averageOrderValue = $totalOrders > 0 ? $totalRevenue / $totalOrders : 0;
        $overdueRevenue = 0;

        return new SalesReportData(
            totalRevenue: $totalRevenue,
            totalNetSales: $totalNetSales,
            totalGrossSales: $totalGrossSales,
            totalOrders: $totalOrders,
            averageOrderValue: $averageOrderValue,
            overdueRevenue: $overdueRevenue,
            revenueByPeriod: $this->getRevenueByPeriod($filters),
            revenueBySalesRep: $this->getRevenueBySalesRep($filters),
            revenueByTerritory: $this->getRevenueByTerritory($filters),
            revenueByPrincipal: $this->getRevenueByPrincipal($filters),
            revenueBySegment: $this->getRevenueBySegment($filters),
            revenueByCustomerGroup: $this->getRevenueByCustomerGroup($filters),
        );
    }

    private function buildBaseQuery(ReportFilterData $filters): Builder
    {
        $query = Order::query()
            ->whereBetween('order_date', [$filters->startDate, $filters->endDate]);

        $query = PrincipalScopeService::applyToOrders($query, $filters->principalIds);

        if ($filters->salesUserIds !== null) {
            $query->whereIn('orders.sales_id', $filters->salesUserIds);
        }

        $needsCustomerJoin = $filters->customerGroupId
            || $filters->segmentId
            || $filters->subSegmentId
            || $filters->cdNcdType;

        if ($needsCustomerJoin) {
            $query->leftJoin('customers', 'orders.end_customer_id', '=', 'customers.id');
        }

        if ($filters->territoryId) {
            $query->leftJoin('users', 'orders.sales_id', '=', 'users.id')
                ->whereIn('users.id', OrgScopeService::userIdsInTerritory((int) $filters->territoryId));
        }

        if ($filters->principalId) {
            $query->where('principal_id', $filters->principalId);
        }

        if ($filters->distributorId) {
            $query->where('distributor_id', $filters->distributorId);
        }

        if ($filters->customerId) {
            $query->where('end_customer_id', $filters->customerId);
        }

        if ($filters->customerGroupId) {
            $query->where('customers.customer_group_id', $filters->customerGroupId);
        }

        if ($filters->segmentId) {
            $query->where('customers.segment_id', $filters->segmentId);
        }

        if ($filters->subSegmentId) {
            $query->where('customers.sub_segment_id', $filters->subSegmentId);
        }

        if ($filters->itemId) {
            $query->where('order_items.item_id', $filters->itemId);
        }

        if ($filters->leadId) {
            $query->where('lead_id', $filters->leadId);
        }

        if ($filters->cdNcdType) {
            $query->where('customers.cd_ncd_type', $filters->cdNcdType);
        }

        return $query;
    }

    private function buildBaseQueryWithItems(ReportFilterData $filters): Builder
    {
        $query = $this->buildBaseQuery($filters);

        // Avoid duplicate join if itemId filter already added it
        if ($this->hasJoin($query, 'order_items')) {
            return $query;
        }

        return $query->join('order_items', 'orders.id', '=', 'order_items.order_id');
    }

    /**
     * Base query with `users` bound to the order's sales rep. The territory
     * filter already joins that table, and joining it twice makes the alias
     * collide.
     */
    private function buildBaseQueryWithSalesUser(ReportFilterData $filters, bool $joinItems = true): Builder
    {
        $query = $joinItems ? $this->buildBaseQueryWithItems($filters) : $this->buildBaseQuery($filters);

        if ($this->hasJoin($query, 'users')) {
            return $query;
        }

        return $query->join('users', function ($join) {
            self::joinSalesUser($join);
        });
    }

    private function hasJoin(Builder $query, string $table): bool
    {
        return collect($query->getQuery()->joins ?? [])
            ->contains(fn ($join) => str_contains($join->table, $table));
    }

    private static function joinSalesUser(JoinClause $join): void
    {
        $join->on('orders.sales_id', '=', 'users.id')
            ->where('users.is_active', true);
    }

    private function getRevenueByPeriod(ReportFilterData $filters): Collection
    {
        return $this->buildBaseQuery($filters)
            ->selectRaw('YEAR(order_date) as year, MONTH(order_date) as month, SUM(total_amount) as revenue, COUNT(*) as orders')
            ->groupBy('year', 'month')
            ->orderBy('year')
            ->orderBy('month')
            ->get()
            ->map(fn ($row) => [
                'period' => Carbon::create($row->year, $row->month)->format('M Y'),
                'revenue' => (float) $row->revenue,
                'orders' => $row->orders,
            ]);
    }

    private function getRevenueBySalesRep(ReportFilterData $filters): Collection
    {

        $orders = $this->buildBaseQueryWithSalesUser($filters, joinItems: (bool) $filters->itemId)
            ->select('orders.id', 'orders.sales_id', 'orders.total_amount')
            ->distinct();

        return Order::query()
            ->fromSub($orders, 'orders')
            ->join('users', fn ($join) => $join
                ->on('orders.sales_id', '=', 'users.id')
                ->where('users.is_active', true))
            ->selectRaw('users.id as user_id, users.name as user_name, SUM(orders.total_amount) as po, COUNT(*) as orders')
            ->selectRaw('SUM(COALESCE('.Order::paidAmountSubquery().', 0)) as invoice')
            ->groupBy('users.id', 'users.name')
            ->orderByDesc('po')
            ->limit(10)
            ->get()
            ->map(fn ($row): array => [
                'user_id' => (int) $row->user_id,
                'name' => (string) $row->user_name,
                'po' => (float) $row->po,
                'invoice' => (float) $row->invoice,
                'orders' => (int) $row->orders,
            ]);
    }

    private function getRevenueByTerritory(ReportFilterData $filters): Collection
    {
        $territories = OrgUnit::effectiveTerritoryMap();
        $names = Territory::query()->pluck('name', 'id')->all();

        return $this->buildBaseQueryWithSalesUser($filters)
            ->selectRaw('users.id as user_id, users.org_unit_id, SUM(order_items.subtotal) as revenue, COUNT(DISTINCT orders.id) as orders')
            ->groupBy('users.id', 'users.org_unit_id')
            ->get()
            ->groupBy(fn ($row): int => $territories[$row->org_unit_id][0] ?? 0)
            ->map(fn (Collection $rows, int $territoryId): array => [
                'territory_id' => $territoryId === 0 ? null : $territoryId,
                'name' => $names[$territoryId] ?? 'Unassigned',
                'revenue' => (float) $rows->sum('revenue'),
                'orders' => (int) $rows->sum('orders'),
            ])
            ->sortByDesc('revenue')
            ->take(10)
            ->values();
    }

    private function getRevenueByPrincipal(ReportFilterData $filters): Collection
    {
        return $this->buildBaseQueryWithItems($filters)
            ->leftJoin('principals', 'order_items.principal_id', '=', 'principals.id')
            ->selectRaw('order_items.principal_id, principals.name as principal_name, SUM(order_items.subtotal) as revenue, COUNT(DISTINCT orders.id) as orders')
            ->groupBy('order_items.principal_id', 'principals.name')
            ->orderByDesc('revenue')
            ->limit(10)
            ->get()
            ->map(fn ($row) => [
                'principal_id' => $row->principal_id,
                'name' => $row->principal_name ?? 'Unknown',
                'revenue' => (float) $row->revenue,
                'orders' => $row->orders,
            ]);
    }

    private function getRevenueBySegment(ReportFilterData $filters): Collection
    {
        return $this->buildBaseQueryWithItems($filters)
            ->leftJoin('customers', 'orders.end_customer_id', '=', 'customers.id')
            ->leftJoin('segments', 'customers.segment_id', '=', 'segments.id')
            ->selectRaw('customers.segment_id, segments.name as segment_name, SUM(order_items.subtotal) as revenue, COUNT(DISTINCT orders.id) as orders')
            ->whereNotNull('customers.segment_id')
            ->groupBy('customers.segment_id', 'segments.name')
            ->orderByDesc('revenue')
            ->get()
            ->map(fn ($row) => [
                'segment_id' => $row->segment_id,
                'name' => $row->segment_name ?? 'Unknown',
                'revenue' => (float) $row->revenue,
                'orders' => $row->orders,
            ]);
    }

    private function getRevenueByCustomerGroup(ReportFilterData $filters): Collection
    {
        return $this->buildBaseQueryWithItems($filters)
            ->leftJoin('customers', 'orders.end_customer_id', '=', 'customers.id')
            ->leftJoin('customer_groups', 'customers.customer_group_id', '=', 'customer_groups.id')
            ->selectRaw('customers.customer_group_id, customer_groups.name as group_name, SUM(order_items.subtotal) as revenue, COUNT(DISTINCT orders.id) as orders')
            ->whereNotNull('customers.customer_group_id')
            ->groupBy('customers.customer_group_id', 'customer_groups.name')
            ->orderByDesc('revenue')
            ->get()
            ->map(fn ($row) => [
                'customer_group_id' => $row->customer_group_id,
                'name' => $row->group_name ?? 'Unknown',
                'revenue' => (float) $row->revenue,
                'orders' => $row->orders,
            ]);
    }

    private function territoryNameFor(?int $unitId): ?string
    {
        if ($unitId === null) {
            return null;
        }

        $territoryId = OrgUnit::effectiveTerritoryMap()[$unitId][0] ?? null;

        return $territoryId === null
            ? null
            : Territory::query()->whereKey($territoryId)->value('name');
    }

    public function getExportData(ReportFilterData $filters): Collection
    {
        return $this->buildBaseQuery($filters)
            ->with(['customer:id,name', 'customer.segment:id,name', 'principal:id,name', 'creator:id,name', 'creator.orgUnit:id', 'orderItems.item:id,name'])
            ->orderBy('order_date', 'desc')
            ->get()
            ->map(function ($order) {
                $totalQuantity = $order->orderItems->sum('quantity');
                $totalGrossSales = $order->orderItems->sum('subtotal');
                $itemName = $order->orderItems->first()?->item?->name;

                return [
                    'Order Number' => $order->order_number,
                    'Order Date' => $order->order_date?->format('d M Y'),
                    'Customer' => $order->customer?->name,
                    'Territory' => $this->territoryNameFor($order->creator?->org_unit_id),
                    'Principal' => $order->principal?->name,
                    'Segment' => $order->customer?->segment?->name,
                    'Item' => $itemName,
                    'Quantity' => $totalQuantity,
                    'Gross Sales' => $totalGrossSales,
                    'Discount' => $order->discount_amount,
                    'Net Sales' => $order->net_sales_total,
                    'Total Amount' => $order->total_amount,
                    'Payment Status' => null,
                    'Sales Rep' => $order->creator?->name,
                ];
            });
    }
}

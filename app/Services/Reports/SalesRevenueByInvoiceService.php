<?php

namespace App\Services\Reports;

use App\Enums\Role;
use App\Filament\Resources\Orders\OrderResource;
use App\Filament\Traits\HasVisibilityScope;
use App\Models\Department;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\OrgUnit;
use App\Models\Principal;
use App\Models\Territory;
use App\Models\User;
use App\Services\PrincipalScopeService;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

final class SalesRevenueByInvoiceService
{
    /** @var array<int, list<int>>|null */
    private ?array $territoryByUnit = null;

    /** @var array<int, string>|null */
    private ?array $territoryNames = null;

    /** @var array<int, User>|null */
    private ?array $supervisorsByUnit = null;

    use HasVisibilityScope;

    public const DIMENSIONS = [
        'territory', 'sales_rep', 'sales_supervisor', 'principal', 'marketing', 'customer',
    ];

    public const METRICS = ['total', 'paid'];

    public function __construct(
        private CarbonInterface $startDate,
        private CarbonInterface $endDate,
        private ?User $user = null,
    ) {}

    /**
     * @return list<array{key: string, label: string, value: float}>
     */
    public function breakdown(string $dimension, string $metric): array
    {
        $totals = [];

        foreach ($this->orders($metric) as $order) {
            $amount = $metric === 'paid' ? $order->paidAmount() : (float) $order->total_amount;

            foreach ($this->weights($order)[$dimension] ?? [] as $key => $group) {
                $totals[$key] ??= ['key' => (string) $key, 'label' => $group['label'], 'value' => 0.0];
                $totals[$key]['value'] += $amount * $group['weight'];
            }
        }

        usort($totals, fn (array $a, array $b): int => $b['value'] <=> $a['value']);

        return array_map(
            fn (array $row): array => [...$row, 'value' => round($row['value'], 2)],
            $totals,
        );
    }

    /**
     * @return array{rows: list<array<string, mixed>>, count: int, total: float}
     */
    public function invoices(string $dimension, string $metric, ?string $groupKey): array
    {
        $rows = [];

        foreach ($this->orders($metric) as $order) {
            $weightsByDimension = $this->weights($order);
            $weights = $weightsByDimension[$dimension] ?? [];
            $weight = $groupKey === null ? 1.0 : ($weights[$groupKey]['weight'] ?? null);

            if ($weight === null) {
                continue;
            }

            $total = (float) $order->total_amount;
            $paid = $order->paidAmount();
            $amount = $metric === 'paid' ? $paid : $total;
            $paymentDate = $order->paymentStatuses
                ->whereIn('status', ['partial', 'full'])
                ->map(fn ($payment) => $payment->effective_date)
                ->filter()
                ->sortByDesc(fn ($date) => $date->getTimestamp())
                ->first();

            $rows[] = [
                'order_id' => $order->id,
                'order_number' => $order->order_number,
                'url' => OrderResource::getUrl('view', ['record' => $order]),
                'order_date' => $order->order_date?->format('Y-m-d'),
                'payment_date' => $paymentDate?->format('Y-m-d'),
                'customer' => $order->customer?->name ?? 'Unassigned',
                'rep' => $order->sales?->name ?? 'Unassigned',
                'supervisor' => $order->sales?->orgUnit?->leader?->name ?? 'Unassigned',
                'territory' => $this->territoryFor($order)['name'] ?? 'Unassigned',
                'principals' => implode(', ', array_column($weightsByDimension['principal'], 'label')),
                'marketing' => implode(', ', array_column($weightsByDimension['marketing'], 'label')),
                'total' => $total,
                'paid' => $paid,
                'remaining' => max(0.0, $total - $paid),
                'share' => round($amount * $weight, 2),
            ];
        }

        usort($rows, fn (array $a, array $b): int => $b['share'] <=> $a['share']);

        return [
            'rows' => array_slice($rows, 0, 25),
            'count' => count($rows),
            'total' => round(array_sum(array_column($rows, 'share')), 2),
        ];
    }

    /**
     * @return array<string, array<string, array{label: string, weight: float}>>
     */
    private function weights(Order $order): array
    {
        $principals = $this->principalWeights($order);
        $supervisor = $this->salesSupervisorFor($order);
        $territory = $this->territoryFor($order);

        return [
            'territory' => [
                $this->key($territory['id'] ?? null) => [
                    'label' => $territory['name'] ?? 'Unassigned',
                    'weight' => 1.0,
                ],
            ],
            'sales_rep' => [
                $this->key($order->sales_id) => [
                    'label' => $order->sales?->name ?? 'Unassigned',
                    'weight' => 1.0,
                ],
            ],
            'sales_supervisor' => [
                $this->key($supervisor?->id) => [
                    'label' => $supervisor?->name ?? 'Unassigned',
                    'weight' => 1.0,
                ],
            ],
            'customer' => [
                $this->key($order->end_customer_id) => [
                    'label' => $order->customer?->name ?? 'Unassigned',
                    'weight' => 1.0,
                ],
            ],
            'principal' => $principals,
            'marketing' => $this->marketingWeights($order, $principals),
        ];
    }

    private function salesSupervisorFor(Order $order): ?User
    {
        $sales = $order->sales;

        if ($this->isSalesSupervisor($sales)) {
            return $sales;
        }

        $unit = $sales?->orgUnit;

        if ($unit === null) {
            return null;
        }

        if ($this->isSalesSupervisor($unit->leader)) {
            return $unit->leader;
        }

        $this->supervisorsByUnit ??= $this->loadSupervisorsByUnit();

        return $this->supervisorsByUnit[$unit->id] ?? null;
    }

    /**
     * @return array<int, User>
     */
    private function loadSupervisorsByUnit(): array
    {
        return User::query()
            ->whereNotNull('org_unit_id')
            ->with(['department', 'roles'])
            ->orderBy('id')
            ->get()
            ->filter(fn (User $user): bool => $this->isSalesSupervisor($user))
            ->unique('org_unit_id')
            ->mapWithKeys(fn (User $user): array => [$user->org_unit_id => $user])
            ->all();
    }

    /**
     * The territory the sale's unit belongs to, inherited from an ancestor when
     * the unit itself carries no tag.
     *
     * @return array{id: int, name: string}|null
     */
    private function territoryFor(Order $order): ?array
    {
        $unitId = $order->sales?->org_unit_id;

        if ($unitId === null) {
            return null;
        }

        $this->territoryByUnit ??= OrgUnit::effectiveTerritoryMap();
        $territoryId = $this->territoryByUnit[$unitId][0] ?? null;

        if ($territoryId === null) {
            return null;
        }

        $this->territoryNames ??= Territory::query()->pluck('name', 'id')->all();
        $name = $this->territoryNames[$territoryId] ?? null;

        return $name === null ? null : ['id' => $territoryId, 'name' => $name];
    }

    private function isSalesSupervisor(?User $user): bool
    {
        if ($user === null || $user->department?->name !== Department::SALES) {
            return false;
        }

        return $user->hasAnyRole([
            Role::SalesSupervisorClinicalDiagnostic->value,
            Role::SalesSupervisorLifeScience->value,
            Role::AreaSalesManager->value,
        ]);
    }

    /**
     * @return array<string, array{label: string, weight: float}>
     */
    private function principalWeights(Order $order): array
    {
        $principals = $order->orderItems
            ->mapWithKeys(fn (OrderItem $item): array => [
                $this->key($this->itemPrincipal($item)?->id) => $this->itemPrincipal($item),
            ]);
        $shares = $order->orderItems
            ->groupBy(fn (OrderItem $item): string => $this->key($this->itemPrincipal($item)?->id))
            ->map(fn (Collection $items): float => (float) $items->sum('subtotal'));

        if ($shares->sum() <= 0) {
            return [
                $this->key($order->principal_id) => [
                    'label' => $order->principal?->name ?? 'Unassigned',
                    'weight' => 1.0,
                ],
            ];
        }

        $total = (float) $shares->sum();

        return $shares
            ->mapWithKeys(fn (float $subtotal, string $key): array => [
                $key => [
                    'label' => $key === 'unassigned'
                        ? 'Unassigned'
                        : ($principals->get($key)?->name ?? 'Unassigned'),
                    'weight' => $subtotal / $total,
                ],
            ])
            ->all();
    }

    /**
     * @param  array<string, array{label: string, weight: float}>  $principals
     * @return array<string, array{label: string, weight: float}>
     */
    private function marketingWeights(Order $order, array $principals): array
    {
        $result = [];

        foreach ($principals as $principalKey => $share) {
            $principal = $principalKey === 'unassigned'
                ? null
                : ($order->orderItems
                    ->map(fn (OrderItem $item): ?Principal => $this->itemPrincipal($item))
                    ->first(fn (?Principal $candidate): bool => $candidate?->id === (int) $principalKey)
                    ?? $order->principal);
            $users = $principal?->marketingUsers ?? collect();

            if ($users->isEmpty()) {
                $result['unassigned'] ??= ['label' => 'Unassigned Marketing', 'weight' => 0.0];
                $result['unassigned']['weight'] += $share['weight'];

                continue;
            }

            foreach ($users as $user) {
                $result[(string) $user->id] ??= ['label' => $user->name, 'weight' => 0.0];
                $result[(string) $user->id]['weight'] += $share['weight'] / $users->count();
            }
        }

        return $result;
    }

    private function itemPrincipal(OrderItem $item): ?Principal
    {
        return $item->principal ?? $item->item?->principal;
    }

    private function key(int|string|null $value): string
    {
        return $value === null ? 'unassigned' : (string) $value;
    }

    /**
     * @return Collection<int, Order>
     */
    private function orders(string $metric): Collection
    {
        $query = Order::query()
            ->whereBetween('orders.order_date', [
                $this->startDate->toDateString(),
                $this->endDate->toDateString(),
            ])
            ->when(
                $metric === 'paid',
                fn (Builder $q): Builder => $q->whereHas(
                    'paymentStatuses',
                    fn (Builder $payments): Builder => $payments->whereIn('status', ['partial', 'full']),
                ),
            );

        $query = PrincipalScopeService::orders($query, $this->user);

        $visibleIds = self::dashboardUserIds($this->user);

        if ($visibleIds !== null) {
            $query->whereIn('orders.sales_id', $visibleIds);
        }

        return $query
            ->with([
                'sales.orgUnit.leader',
                'customer',
                'paymentStatuses',
                'principal.marketingUsers',
                'orderItems.principal.marketingUsers',
                'orderItems.item.principal.marketingUsers',
            ])
            ->get();
    }
}

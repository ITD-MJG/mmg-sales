<?php

namespace App\Filament\Widgets;

use App\DTOs\ReportFilterData;
use App\Filament\Resources\Orders\OrderResource;
use App\Filament\Widgets\Concerns\FormatsKpiValues;
use App\Services\Reports\SalesRevenueByInvoiceService;
use Filament\Widgets\Concerns\InteractsWithPageFilters;
use Filament\Widgets\Widget;

class SalesRevenueWidget extends Widget
{
    use FormatsKpiValues;
    use InteractsWithPageFilters;

    protected static bool $isLazy = false;

    protected int|string|array $columnSpan = 'full';

    protected static ?int $sort = 35;

    protected string $view = 'filament.widgets.sales-revenue';

    public string $dimension = 'territory';

    public string $metric = 'total';

    /** @var list<array{key: string, label: string, value: float}>|null */
    private ?array $breakdown = null;

    public function updatedDimension(): void
    {
        $this->breakdown = null;
    }

    public function updatedMetric(): void
    {
        $this->breakdown = null;
    }

    /**
     * The top five groups only; the widget is a leaderboard, not a full report.
     *
     * @return list<array{key: string, label: string, value: float}>
     */
    public function getBreakdown(): array
    {
        return $this->breakdown ??= array_slice(
            $this->service()->breakdown($this->dimension, $this->metric),
            0,
            5,
        );
    }

    /**
     * Breakdown rows ready to render: money string, share of the total and the
     * bar width relative to the largest group.
     *
     * @return list<array{key: string, label: string, amount: string, share: float, width: float}>
     */
    public function getGroups(): array
    {
        $groups = $this->getBreakdown();
        $total = array_sum(array_column($groups, 'value'));
        $peak = $groups === [] ? 1.0 : max(1.0, ...array_column($groups, 'value'));

        return array_map(fn (array $group): array => [
            'key' => $group['key'],
            'label' => $group['label'],
            'amount' => $this->money($group['value']),
            'share' => $total > 0 ? round($group['value'] / $total * 100, 1) : 0.0,
            'width' => max(1.5, round($group['value'] / $peak * 100, 1)),
            'url' => $this->orderUrl($group['key']),
        ], $groups);
    }

    public function getTotal(): float
    {
        return array_sum(array_column($this->getBreakdown(), 'value'));
    }

    public function getSummary(): string
    {
        $groups = count($this->getBreakdown());

        return $this->money($this->getTotal()).' · '.$groups.' '.$this->groupNoun($groups);
    }

    /**
     * @return array<string, string>
     */
    public function getDimensionOptions(): array
    {
        return [
            'territory' => 'Territory',
            'sales_rep' => 'Sales Rep',
            'sales_supervisor' => 'Sales Supervisor',
            'principal' => 'Principal',
            'marketing' => 'Marketing',
            'customer' => 'Customer',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function getMetricOptions(): array
    {
        return [
            'total' => 'Total PO',
            'paid' => 'Total Invoice',
        ];
    }

    /**
     * Orders list URL for one breakdown row, including the unassigned bucket.
     */
    private function orderUrl(string $key): ?string
    {
        $isUnassigned = in_array($key, ['unassigned', 'marketing:unassigned'], true);

        if (! ctype_digit($key) && ! $isUnassigned) {
            return null;
        }

        $key = $isUnassigned ? 'unassigned' : $key;

        $filter = match ($this->dimension) {
            'sales_rep' => 'sales_id',
            'sales_supervisor' => 'sales_supervisor_id',
            'principal' => 'principal_id',
            'marketing' => 'marketing_id',
            'customer' => 'customer_id',
            default => 'territory_id',
        };

        return OrderResource::getUrl('index', [
            'filters' => [
                $filter => ['value' => $key],
                // Total PO counts every order; only Total Invoice is limited to paid ones.
                ...($this->metric === 'paid' ? ['payment_status' => ['values' => ['partial', 'full']]] : []),
                ...$this->periodFilters(),
            ],
        ]);
    }

    /**
     * The dashboard period as Orders list filters, so the link counts the same orders.
     *
     * @return array<string, array{value: string}>
     */
    private function periodFilters(): array
    {
        $filters = ReportFilterData::fromArray($this->pageFilters ?? []);

        return match (true) {
            $filters->startDate->isSameMonth($filters->endDate) => [
                'order_month' => ['value' => $filters->startDate->format('Y-m')],
            ],
            $filters->startDate->isSameYear($filters->endDate) => [
                'order_year' => ['value' => (string) $filters->startDate->year],
            ],
            default => [],
        };
    }

    private function groupNoun(int $count): string
    {
        $noun = match ($this->dimension) {
            'sales_rep' => 'sales rep',
            'sales_supervisor' => 'supervisor',
            'principal' => 'principal',
            'marketing' => 'marketing channel',
            'customer' => 'customer',
            default => 'territory',
        };

        return str($noun)->plural($count)->toString();
    }

    private function service(): SalesRevenueByInvoiceService
    {
        $filters = ReportFilterData::fromArray($this->pageFilters ?? []);

        return new SalesRevenueByInvoiceService(
            $filters->startDate,
            $filters->endDate,
            auth()->user(),
        );
    }
}

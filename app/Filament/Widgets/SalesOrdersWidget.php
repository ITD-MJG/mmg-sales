<?php

namespace App\Filament\Widgets;

use App\Filament\Resources\Orders\Pages\ListOrders;
use App\Models\Order;
use App\Services\PrincipalScopeService;
use Filament\Widgets\Concerns\InteractsWithPageTable;
use Filament\Widgets\StatsOverviewWidget as BaseWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;
use Illuminate\Support\Facades\Auth;
use NumberFormatter;

class SalesOrdersWidget extends BaseWidget
{
    use InteractsWithPageTable;

    protected function getTablePage(): string
    {
        return ListOrders::class;
    }

    protected function getStats(): array
    {
        $user = Auth::user();

        if (! $user) {
            return [];
        }

        $formatter = new NumberFormatter('id_ID', NumberFormatter::CURRENCY);

        // Staff outside Sales and Marketing are not credited per person, so
        // the personal filters would hide most of the company's orders.
        $wholeCompany = ! $user->isSalesOrMarketingDepartment();

        $orders = fn () => PrincipalScopeService::orders(Order::query(), $user);
        $onlyOwn = fn ($query) => $wholeCompany ? $query : $query->where('created_by', $user->id);

        // The Month filter narrows the stats to that month; without it the
        // order stats stay year-to-date as before.
        $monthFilter = $this->tableFilters['order_month']['value'] ?? null;
        $year = $monthFilter ? (int) substr($monthFilter, 0, 4) : now()->year;
        $month = $monthFilter ? (int) substr($monthFilter, 5, 2) : now()->month;

        $forPeriod = function ($query) use ($monthFilter, $year, $month) {
            $query->whereYear('order_date', $year);

            return $monthFilter ? $query->whereMonth('order_date', $month) : $query;
        };

        $openCount = $forPeriod(
            $orders()
                ->whereDoesntHave('deliveryStatuses')
                ->whereDoesntHave('paymentStatuses')
        )->count();

        $shippedCount = $forPeriod(
            $onlyOwn($orders())
                ->whereHas('deliveryStatuses', fn ($q) => $q->whereNotNull('shipped_date'))
        )->count();

        $paidCount = $forPeriod(
            $onlyOwn($orders())
                ->whereHas('paymentStatuses', fn ($q) => $q->where('status', 'full'))
        )->count();

        $totalOrders = $monthFilter ? $forPeriod($orders())->count() : $orders()->count();

        $periodLabel = $monthFilter ? now()->setDate($year, $month, 1)->translatedFormat('F Y') : 'YTD';

        return [
            Stat::make('Open Orders', $openCount.' orders')
                ->description($periodLabel)
                ->descriptionIcon('heroicon-m-clock')
                ->color('warning'),
            Stat::make('Shipped Orders', $shippedCount.' orders')
                ->description($periodLabel)
                ->descriptionIcon('heroicon-m-truck')
                ->color('primary'),
            Stat::make('Paid Orders', $paidCount.' orders')
                ->description($periodLabel)
                ->descriptionIcon('heroicon-m-banknotes')
                ->color('success'),
            Stat::make('Total Orders', $totalOrders.' orders')
                ->description($monthFilter ? $periodLabel : 'All-time')
                ->descriptionIcon('heroicon-m-shopping-bag')
                ->color('info'),
        ];
    }
}

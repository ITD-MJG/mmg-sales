<?php

namespace App\Filament\Widgets;

use App\Filament\Resources\Orders\Pages\ListOrders;
use App\Models\Order;
use App\Models\Target;
use App\Services\PrincipalScopeService;
use Filament\Widgets\Concerns\InteractsWithPageTable;
use Filament\Widgets\StatsOverviewWidget as BaseWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;
use Illuminate\Support\Facades\Auth;
use NumberFormatter;

class SalesTargetWidget extends BaseWidget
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

        $wholeCompany = ! $user->isSalesOrMarketingDepartment();

        // Follow the Month filter when present; otherwise show the current month.
        $monthFilter = $this->tableFilters['order_month']['value'] ?? null;
        $year = $monthFilter ? (int) substr($monthFilter, 0, 4) : now()->year;
        $month = $monthFilter ? (int) substr($monthFilter, 5, 2) : now()->month;

        $targets = Target::query()->where('year', $year);
        if (! $wholeCompany) {
            $targets->where('user_id', $user->id);
        }

        $monthlyTarget = (float) (clone $targets)
            ->where('month', $month)
            ->sum('monthly_target');
        // A year has no annual row any more; its annual target is the sum of
        // the rep's (or, company-wide, everyone's) monthly targets.
        $annualTarget = (float) $targets->sum('monthly_target');

        // Attributed through `sales_id`: orders arrive from an import run by an
        // administrator, so `created_by` credits the importer, not the rep.
        $revenue = function () use ($user, $wholeCompany, $year) {
            $query = PrincipalScopeService::orders(Order::query(), $user)
                ->whereYear('order_date', $year);

            return $wholeCompany ? $query : $query->where('sales_id', $user->id);
        };

        $annualRevenue = (float) $revenue()->sum('total_amount');
        $monthlyRevenue = (float) $revenue()
            ->whereMonth('order_date', $month)
            ->sum('total_amount');

        $annualAchievement = $annualTarget > 0 ? ($annualRevenue / $annualTarget) * 100 : 0;
        $monthlyAchievement = $monthlyTarget > 0 ? ($monthlyRevenue / $monthlyTarget) * 100 : 0;

        $lowerAchievement = min($annualAchievement, $monthlyAchievement);
        $color = 'danger';
        if ($lowerAchievement >= 100) {
            $color = 'success';
        } elseif ($lowerAchievement >= 75) {
            $color = 'warning';
        }

        $formatter = new NumberFormatter('id_ID', NumberFormatter::CURRENCY);

        return [
            Stat::make('Monthly Target', $formatter->formatCurrency($monthlyTarget, 'IDR'))
                ->description(now()->setDate($year, $month, 1)->translatedFormat('F Y'))
                ->descriptionIcon('heroicon-m-calendar'),
            Stat::make('Annual Target', $formatter->formatCurrency($annualTarget, 'IDR'))
                ->description($year.' target')
                ->descriptionIcon('heroicon-m-flag'),
            Stat::make('Target Achievement', number_format($monthlyAchievement, 1).'% monthly / '.number_format($annualAchievement, 1).'% annual')
                ->color($color),
        ];
    }
}

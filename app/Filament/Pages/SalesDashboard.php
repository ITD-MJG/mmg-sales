<?php

namespace App\Filament\Pages;

use App\Filament\Pages\Concerns\HasPeriodFilter;
use App\Filament\Widgets\DashboardShortcutsWidget;
use App\Filament\Widgets\EstimateRevenue;
use App\Filament\Widgets\InvoiceVsTargetChart;
use App\Filament\Widgets\LeadStatusChart;
use App\Filament\Widgets\RecentActivitiesWidget;
use App\Filament\Widgets\SalesKpiWidget;
use App\Filament\Widgets\SalesRepRevenueLeaderboardWidget;
use App\Filament\Widgets\SalesRevenueByInvoiceWidget;
use App\Filament\Widgets\StaleLeadsWidget;
use App\Filament\Widgets\TargetVsAchievementChart;
use App\Filament\Widgets\UpcomingLeadsWidget;
use Filament\Pages\Dashboard as BaseDashboard;
use Filament\Pages\Dashboard\Concerns\HasFiltersForm;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Widgets\WidgetConfiguration;

class SalesDashboard extends BaseDashboard
{
    use HasFiltersForm;
    use HasPeriodFilter;

    protected static string $routePath = '/sales';

    protected static ?string $title = 'Sales';

    protected static ?string $navigationLabel = 'Sales';

    protected static ?int $navigationSort = -1;

    /**
     * In the sidebar because this is where sales users land after signing in;
     * the shortcuts widget still carries Analytics, which stays out of it.
     */
    protected static bool $shouldRegisterNavigation = true;

    protected static string|\BackedEnum|null $navigationIcon = Heroicon::OutlinedChartBar;

    public static function canAccess(): bool
    {
        return auth()->user()?->can('view_sales_dashboard') ?? false;
    }

    public function getColumns(): int|array
    {
        return 3;
    }

    /**
     * The rep's own numbers, the order, lead and invoice charts against target,
     * then the invoice breakdown and the lists that say what to do next. The
     * single-column widgets close each row so the grid leaves no gaps.
     */
    public function getWidgets(): array
    {
        return [
            new WidgetConfiguration(DashboardShortcutsWidget::class, ['currentDashboard' => static::class]),
            SalesKpiWidget::class,
            TargetVsAchievementChart::class,
            EstimateRevenue::class,
            InvoiceVsTargetChart::class,
            SalesRevenueByInvoiceWidget::class,
            UpcomingLeadsWidget::class,
            LeadStatusChart::class,
            StaleLeadsWidget::class,
            RecentActivitiesWidget::class,
            SalesRepRevenueLeaderboardWidget::class,
        ];
    }

    public function mount(): void
    {
        $this->mountPeriodFilter();
    }

    public function filtersForm(Schema $schema): Schema
    {
        return $schema->components([
            $this->periodFilter(),
        ]);
    }
}

<?php

namespace App\Filament\Pages;

use App\Filament\Pages\Concerns\HasPeriodFilter;
use App\Filament\Widgets\ActivityTypeChart;
use App\Filament\Widgets\DashboardShortcutsWidget;
use App\Filament\Widgets\LeadsNearingCompletionWidget;
use App\Filament\Widgets\LeadsOverview;
use App\Filament\Widgets\LeadStatusBarChart;
use App\Filament\Widgets\RecentActivitiesWidget;
use App\Filament\Widgets\StaleLeadsWidget;
use App\Filament\Widgets\TopCustomerByLeadsChart;
use App\Filament\Widgets\TopSalesRepresentativeByLeadsChart;
use Filament\Pages\Dashboard as BaseDashboard;
use Filament\Pages\Dashboard\Concerns\HasFiltersForm;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Widgets\WidgetConfiguration;

/**
 * Lead pipeline view for the sales and marketing ladder.
 *
 * The widgets read their period from the page filters, so one date selection
 * moves every panel at once — except the charts, which count all time.
 */
class LeadsDashboard extends BaseDashboard
{
    use HasFiltersForm;
    use HasPeriodFilter;

    protected static string $routePath = '/leads-dashboard';

    protected static ?string $title = 'Leads Dashboard';

    protected static ?string $navigationLabel = 'Leads Dashboard';

    protected static ?int $navigationSort = 0;

    /**
     * Reached through the dashboard shortcuts widget instead of the sidebar,
     * so the sidebar keeps one dashboard entry rather than three.
     */
    protected static bool $shouldRegisterNavigation = false;

    protected static string|\BackedEnum|null $navigationIcon = Heroicon::OutlinedUserGroup;

    public static function canAccess(): bool
    {
        return auth()->user()?->can('view_leads_dashboard') ?? false;
    }

    public function getColumns(): int|array
    {
        return 4;
    }

    public function getWidgets(): array
    {
        return [
            new WidgetConfiguration(DashboardShortcutsWidget::class, ['currentDashboard' => static::class]),
            LeadsOverview::class,
            ActivityTypeChart::class,
            LeadStatusBarChart::class,
            TopCustomerByLeadsChart::class,
            TopSalesRepresentativeByLeadsChart::class,
            RecentActivitiesWidget::class,
            LeadsNearingCompletionWidget::class,
            StaleLeadsWidget::class,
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

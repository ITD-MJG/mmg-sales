<?php

namespace App\Filament\Pages;

use App\Filament\Widgets\DashboardShortcutsWidget;
use App\Filament\Widgets\LeadsAtRiskWidget;
use App\Filament\Widgets\OrganizationKpiWidget;
use Filament\Pages\Dashboard as BaseDashboard;
use Filament\Widgets\WidgetConfiguration;
use Illuminate\Http\Exceptions\HttpResponseException;

class Dashboard extends BaseDashboard
{
    protected static ?string $title = 'Dashboard';

    protected static ?string $navigationLabel = 'Dashboard';

    protected static ?int $navigationSort = -2;

    /**
     * Sales is where users land after login, so the panel home forwards there;
     * this dashboard stays reachable for users who cannot open Sales.
     */
    public function mount(): void
    {
        if (SalesDashboard::canAccess()) {
            throw new HttpResponseException(redirect(SalesDashboard::getUrl()));
        }
    }

    public function getColumns(): int|array
    {
        return 3;
    }

    /**
     * The figures, then the list of leads that are slipping. The funnel moved to
     * the Leads dashboard and the monthly order trend to the Sales dashboard,
     * where the person reading them can act on the number.
     *
     * Scoped through the visibility contract, so a rep lands on their own
     * territory rather than the company total.
     */
    public function getWidgets(): array
    {
        return [
            new WidgetConfiguration(DashboardShortcutsWidget::class, ['currentDashboard' => static::class]),
            OrganizationKpiWidget::class,
            LeadsAtRiskWidget::class,
        ];
    }
}

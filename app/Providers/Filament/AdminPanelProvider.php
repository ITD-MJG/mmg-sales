<?php

namespace App\Providers\Filament;

use App\Filament\Pages\Dashboard;
use App\Filament\Resources\Activities\Pages\ListActivities;
use App\Filament\Pages\SalesDashboard;
use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Navigation\NavigationGroup;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\Support\Enums\Width;
use Filament\Support\Facades\FilamentView;
use Filament\View\PanelsRenderHook;
use Illuminate\Contracts\View\View;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\View\Middleware\ShareErrorsFromSession;
use Leandrocfe\FilamentApexCharts\FilamentApexChartsPlugin;

class AdminPanelProvider extends PanelProvider
{
    /**
     * Load the Chart.js bundle for every admin page.
     *
     * Registered here rather than in the widget view because widget views are
     * rendered inside a Livewire snapshot; a `@vite` there emits a malformed
     * tag on the snapshot element and re-registers the module on each render.
     */
    public function boot(): void
    {
        FilamentView::registerRenderHook(
            PanelsRenderHook::HEAD_END,
            fn (): View => view('filament.charts.assets'),
        );

        FilamentView::registerRenderHook(
            PanelsRenderHook::PAGE_START,
            fn (): View => view('filament.resources.activities.export-download-poller'),
            scopes: ListActivities::class,
        );
    }

    public function panel(Panel $panel): Panel
    {
        return $panel
            ->default()
            ->id('admin')
            ->path('admin')
            // Sales users land on their own numbers. Everyone else keeps the
            // homepage: the Sales dashboard is gated on view_sales_dashboard.
            ->homeUrl(fn (): string => auth()->user()?->can('view_sales_dashboard')
                ? SalesDashboard::getUrl()
                : Dashboard::getUrl())
            ->viteTheme('resources/css/filament/admin/theme.css')
            ->login()
            ->profile()
            ->brandName('MMG Healthcare CRM')
            ->brandLogo(asset('assets/logo/MMG-logo.png'))
            ->brandLogoHeight('3rem')
            ->favicon(asset('assets/logo/MMG-logo.png'))
            ->maxContentWidth(Width::Full)
            ->databaseNotifications()
            ->globalSearch(false)
            ->plugins([
                FilamentApexChartsPlugin::make(),
            ])
            ->navigationGroups([
                NavigationGroup::make()
                    ->label('Sales'),
                NavigationGroup::make()
                    ->label('CRM'),
                NavigationGroup::make()
                    ->label('Reports'),
                NavigationGroup::make()
                    ->label('Product & Inventory'),
                NavigationGroup::make()
                    ->label('Organization'),
                NavigationGroup::make()
                    ->label('System Settings'),
            ])->colors([
                'primary' => '#0891b2',
            ])
            ->discoverResources(in: app_path('Filament/Resources'), for: 'App\Filament\Resources')
            ->discoverPages(in: app_path('Filament/Pages'), for: 'App\Filament\Pages')
            ->pages([
                Dashboard::class,
            ])
            ->discoverWidgets(in: app_path('Filament/Widgets'), for: 'App\Filament\Widgets')
            ->widgets([
            ])
            ->middleware([
                EncryptCookies::class,
                AddQueuedCookiesToResponse::class,
                StartSession::class,
                AuthenticateSession::class,
                ShareErrorsFromSession::class,
                PreventRequestForgery::class,
                SubstituteBindings::class,
                DisableBladeIconComponents::class,
                DispatchServingFilamentEvent::class,
            ])
            ->authMiddleware([
                Authenticate::class,
            ]);
    }
}

<?php

namespace Tests\Feature;

use App\Filament\Pages\Dashboard;
use App\Filament\Pages\LeadsDashboard;
use App\Filament\Pages\SalesDashboard;
use App\Filament\Widgets\ActivityTypeChart;
use App\Filament\Widgets\DashboardShortcutsWidget;
use App\Filament\Widgets\EstimateRevenue;
use App\Filament\Widgets\InvoiceVsTargetChart;
use App\Filament\Widgets\LeadsAtRiskWidget;
use App\Filament\Widgets\LeadsNearingCompletionWidget;
use App\Filament\Widgets\LeadsOverview;
use App\Filament\Widgets\LeadStatusBarChart;
use App\Filament\Widgets\LeadStatusChart;
use App\Filament\Widgets\OrganizationKpiWidget;
use App\Filament\Widgets\RecentActivitiesWidget;
use App\Filament\Widgets\SalesKpiWidget;
use App\Filament\Widgets\SalesRepInvoiceWidget;
use App\Filament\Widgets\SalesRepPurchaseOrderWidget;
use App\Filament\Widgets\SalesRevenueWidget;
use App\Filament\Widgets\StaleLeadsWidget;
use App\Filament\Widgets\TargetVsAchievementChart;
use App\Filament\Widgets\TopCustomerByLeadsChart;
use App\Filament\Widgets\TopSalesRepresentativeByLeadsChart;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Filament\Facades\Filament;
use Filament\Widgets\WidgetConfiguration;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\seed;

uses(RefreshDatabase::class);

beforeEach(function () {
    seed(RolesAndPermissionsSeeder::class);
});

/**
 * @param  array<string | WidgetConfiguration>  $widgets
 * @return array<string>
 */
function widgetClasses(array $widgets): array
{
    return array_map(
        fn (string|WidgetConfiguration $widget): string => $widget instanceof WidgetConfiguration ? $widget->widget : $widget,
        $widgets,
    );
}

function widgetSets(): array
{
    return [
        'sales' => [
            'page' => SalesDashboard::class,
            'widgets' => [
                DashboardShortcutsWidget::class,
                SalesKpiWidget::class,
                TargetVsAchievementChart::class,
                InvoiceVsTargetChart::class,
                SalesRevenueWidget::class,
                SalesRepPurchaseOrderWidget::class,
                SalesRepInvoiceWidget::class,
            ],
        ],
        'leads' => [
            'page' => LeadsDashboard::class,
            'widgets' => [
                DashboardShortcutsWidget::class,
                LeadsOverview::class,
                ActivityTypeChart::class,
                LeadStatusBarChart::class,
                TopCustomerByLeadsChart::class,
                TopSalesRepresentativeByLeadsChart::class,
                RecentActivitiesWidget::class,
                LeadsNearingCompletionWidget::class,
                StaleLeadsWidget::class,
            ],
        ],
    ];
}

it('renders each dashboard with its widget set', function (string $page, array $widgets) {
    $user = User::factory()->create();
    $user->assignRole('Super Admin');
    actingAs($user);

    $this->get($page::getUrl())
        ->assertSuccessful()
        ->assertSee($page::getNavigationLabel());

    expect(widgetClasses((new $page)->getWidgets()))->toBe($widgets);
})->with(fn () => collect(widgetSets())->map(fn (array $set) => [$set['page'], $set['widgets']])->all());

it('serves the home dashboard to users without sales access', function () {
    $user = User::factory()->create();
    actingAs($user);

    $this->get(Dashboard::getUrl())
        ->assertSuccessful()
        ->assertSee(Dashboard::getNavigationLabel());

    expect(widgetClasses((new Dashboard)->getWidgets()))->toBe([
        DashboardShortcutsWidget::class,
        OrganizationKpiWidget::class,
        LeadsAtRiskWidget::class,
    ]);
});

it('forwards the panel home to the Sales dashboard for sales users', function () {
    $user = User::factory()->create();
    $user->givePermissionTo('view_sales_dashboard');
    actingAs($user);

    $this->get(Dashboard::getUrl())->assertRedirect(SalesDashboard::getUrl());
});

it('hides the Sales dashboard from users without view_sales_dashboard', function () {
    $user = User::factory()->create();
    actingAs($user);

    expect(SalesDashboard::canAccess())->toBeFalse();

    $this->get(SalesDashboard::getUrl())->assertForbidden();
});

it('shows the Sales dashboard to users with view_sales_dashboard', function () {
    $user = User::factory()->create();
    $user->givePermissionTo('view_sales_dashboard');
    actingAs($user);

    expect(SalesDashboard::canAccess())->toBeTrue();

    $this->get(SalesDashboard::getUrl())->assertSuccessful();
});

it('hides the Leads dashboard from users without view_leads_dashboard', function () {
    $user = User::factory()->create();
    actingAs($user);

    expect(LeadsDashboard::canAccess())->toBeFalse();

    $this->get(LeadsDashboard::getUrl())->assertForbidden();
});

it('shows the Leads dashboard to users with view_leads_dashboard', function () {
    $user = User::factory()->create();
    $user->givePermissionTo('view_leads_dashboard');
    actingAs($user);

    expect(LeadsDashboard::canAccess())->toBeTrue();

    $this->get(LeadsDashboard::getUrl())->assertSuccessful();
});

it('renders dashboard shortcut links to Sales and Leads for a user with both', function () {
    $user = User::factory()->create();
    $user->assignRole('Super Admin');
    actingAs($user);

    $this->get(SalesDashboard::getUrl())
        ->assertSuccessful()
        ->assertSee(SalesDashboard::getUrl(), escape: false)
        ->assertSee(LeadsDashboard::getUrl(), escape: false);
});

it('omits the Leads shortcut for a user without view_leads_dashboard', function () {
    $user = User::factory()->create();
    $user->givePermissionTo('view_sales_dashboard');
    actingAs($user);

    expect(DashboardShortcutsWidget::canView())->toBeTrue();

    $this->get(SalesDashboard::getUrl())
        ->assertSuccessful()
        ->assertSee(SalesDashboard::getUrl(), escape: false)
        ->assertDontSee(LeadsDashboard::getUrl(), escape: false);
});

it('omits the shortcuts widget for a user with neither dashboard permission', function () {
    $user = User::factory()->create();
    actingAs($user);

    expect(DashboardShortcutsWidget::canView())->toBeFalse();

    $this->get(Dashboard::getUrl())
        ->assertSuccessful()
        ->assertDontSee(SalesDashboard::getUrl(), escape: false)
        ->assertDontSee(LeadsDashboard::getUrl(), escape: false);
});

it('keeps Sales out of the sidebar, like Leads', function () {
    expect(Dashboard::shouldRegisterNavigation())->toBeTrue()
        ->and(SalesDashboard::shouldRegisterNavigation())->toBeFalse()
        ->and(LeadsDashboard::shouldRegisterNavigation())->toBeFalse();
});

it('still serves each dashboard at its own URL', function (string $page) {
    $user = User::factory()->create();
    $user->assignRole('Super Admin');
    actingAs($user);

    $this->get($page::getUrl())->assertSuccessful();
})->with([
    'sales' => [SalesDashboard::class],
    'leads' => [LeadsDashboard::class],
]);

it('lands a sales user on the Sales dashboard after signing in', function () {
    $user = User::factory()->create();
    $user->givePermissionTo('view_sales_dashboard');
    actingAs($user);

    expect(Filament::getHomeUrl())->toBe(SalesDashboard::getUrl());
});

it('lands everyone else on the homepage', function () {
    $user = User::factory()->create();
    actingAs($user);

    expect(Filament::getHomeUrl())->toBe(Dashboard::getUrl());
});

it('sends the site root to the dashboard the visitor may open', function (bool $canSeeSales, string $expectedPage) {
    $user = User::factory()->create();

    if ($canSeeSales) {
        $user->givePermissionTo('view_sales_dashboard');
    }

    actingAs($user);

    $this->get('/')->assertRedirect($expectedPage::getUrl());
})->with([
    'sales user' => [true, SalesDashboard::class],
    'everyone else' => [false, Dashboard::class],
]);

function shortcutAnchor(string $html, string $url): string
{
    preg_match_all('/<a\b[^>]*>/', $html, $matches);

    foreach ($matches[0] as $anchor) {
        if (str_contains($anchor, 'fi-btn') && str_contains($anchor, 'href="'.$url.'"')) {
            return $anchor;
        }
    }

    return '';
}

it('marks the dashboard being viewed as active in the shortcuts group', function (string $current, string $other) {
    $user = User::factory()->create();
    $user->assignRole('Super Admin');
    actingAs($user);

    $html = Livewire::test(DashboardShortcutsWidget::class, ['currentDashboard' => $current])->html();

    expect(shortcutAnchor($html, $current::getUrl()))
        ->toContain('aria-current="page"')
        ->toContain('fi-color-primary')
        ->and(shortcutAnchor($html, $other::getUrl()))
        ->not->toContain('aria-current')
        ->not->toContain('fi-color-primary');
})->with([
    'on sales' => [SalesDashboard::class, LeadsDashboard::class],
    'on leads' => [LeadsDashboard::class, SalesDashboard::class],
]);

it('lists the Sales dashboard ahead of the permission-gated Leads dashboard', function () {
    $user = User::factory()->create();
    $user->assignRole('Super Admin');
    actingAs($user);

    $html = Livewire::test(DashboardShortcutsWidget::class)->html();

    expect($html)->not->toContain('Homepage')
        ->and(strpos($html, SalesDashboard::getUrl()))->toBeLessThan(strpos($html, LeadsDashboard::getUrl()));
});

it('leaves every shortcut inactive when no dashboard claims the group', function () {
    $user = User::factory()->create();
    $user->assignRole('Super Admin');
    actingAs($user);

    $html = Livewire::test(DashboardShortcutsWidget::class)->html();

    expect($html)->toContain(SalesDashboard::getUrl())
        ->toContain(LeadsDashboard::getUrl())
        ->not->toContain('aria-current')
        ->not->toContain('fi-color-primary');
});

it('renders the shortcut group inline instead of as a lazy placeholder', function () {
    $user = User::factory()->create();
    $user->assignRole('Super Admin');
    actingAs($user);

    expect(DashboardShortcutsWidget::isLazy())->toBeFalse();

    $html = $this->get(SalesDashboard::getUrl())->assertSuccessful()->getContent();

    expect($html)->not->toContain('Homepage')
        ->and(shortcutAnchor($html, SalesDashboard::getUrl()))->not->toBeEmpty()
        ->and(shortcutAnchor($html, LeadsDashboard::getUrl()))->not->toBeEmpty();
});

it('navigates the shortcut group without a full page load', function () {
    $user = User::factory()->create();
    $user->assignRole('Super Admin');
    actingAs($user);

    $html = Livewire::test(DashboardShortcutsWidget::class)->html();

    foreach ([SalesDashboard::getUrl(), LeadsDashboard::getUrl()] as $url) {
        expect(shortcutAnchor($html, $url))->toContain('wire:navigate');
    }
});

it('tells the shortcuts group which dashboard hosts it', function (string $page) {
    $configuration = collect((new $page)->getWidgets())
        ->first(fn (string|WidgetConfiguration $widget): bool => ($widget instanceof WidgetConfiguration ? $widget->widget : $widget) === DashboardShortcutsWidget::class);

    expect($configuration)->toBeInstanceOf(WidgetConfiguration::class)
        ->and($configuration->getProperties())->toBe(['currentDashboard' => $page]);
})->with([
    'homepage' => [Dashboard::class],
    'sales' => [SalesDashboard::class],
    'leads' => [LeadsDashboard::class],
]);

it('opens the leads dashboard with activity type and horizontal bar funnel sharing one row equally', function (): void {
    $widgets = widgetClasses((new LeadsDashboard)->getWidgets());

    $activityType = array_search(ActivityTypeChart::class, $widgets, true);

    expect($activityType)->not->toBeFalse()
        ->and($widgets[$activityType])->toBe(ActivityTypeChart::class)
        ->and(app(ActivityTypeChart::class)->getColumnSpan())->toBe(2)
        ->and($widgets[$activityType + 1])->toBe(LeadStatusBarChart::class)
        ->and(app(LeadStatusBarChart::class)->getColumnSpan())->toBe(2)
        ->and($widgets[$activityType + 2])->toBe(TopCustomerByLeadsChart::class)
        ->and(app(TopCustomerByLeadsChart::class)->getColumnSpan())->toBe(2)
        ->and($widgets[$activityType + 3])->toBe(TopSalesRepresentativeByLeadsChart::class)
        ->and(app(TopSalesRepresentativeByLeadsChart::class)->getColumnSpan())->toBe(2)
        ->and($widgets)->not->toContain(EstimateRevenue::class)
        ->and($widgets)->not->toContain(LeadStatusChart::class)
        ->and(app(LeadsOverview::class)->getColumnSpan())->toBe('full')
        ->and(app(RecentActivitiesWidget::class)->getColumnSpan())->toBe('full');

    $user = User::factory()->create();
    $user->assignRole('Super Admin');
    actingAs($user);

    $this->get(LeadsDashboard::getUrl())
        ->assertSuccessful()
        ->assertDontSee('Leads Overview')
        ->assertSee('Leads Count This Month')
        ->assertSee('Activity Type')
        ->assertSee('Activities logged by the team by type, all time.')
        ->assertSee('Sales Funnel (Horizontal Bar)')
        ->assertSee('Top Customer by Leads')
        ->assertSee('Top Sales Representatives')
        ->assertDontSee('Leads vs Target');
});

it('gives revenue a full row and halves the next row between the rep tables', function (): void {
    $widgets = widgetClasses((new SalesDashboard)->getWidgets());

    $revenue = array_search(SalesRevenueWidget::class, $widgets, true);

    expect((new SalesDashboard)->getColumns())->toBe(4)
        ->and(app(SalesRevenueWidget::class)->getColumnSpan())->toBe('full')
        ->and($revenue)->not->toBeFalse()
        ->and($widgets[$revenue + 1])->toBe(SalesRepPurchaseOrderWidget::class)
        ->and($widgets[$revenue + 2])->toBe(SalesRepInvoiceWidget::class)
        ->and(app(SalesRepPurchaseOrderWidget::class)->getColumnSpan())->toBe(2)
        ->and(app(SalesRepInvoiceWidget::class)->getColumnSpan())->toBe(2);
});

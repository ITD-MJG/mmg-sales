<?php

use App\Enums\Role as RoleEnum;
use App\Filament\Pages\SalesDashboard;
use App\Filament\Widgets\SalesRevenueWidget;
use App\Models\Customer;
use App\Models\Department;
use App\Models\Order;
use App\Models\OrgUnit;
use App\Models\PaymentStatus;
use App\Models\Principal;
use App\Models\Territory;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Spatie\Permission\Models\Role as PermissionRole;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);

    $this->admin = User::factory()->create();
    $this->admin->assignRole('Super Admin');
    $this->actingAs($this->admin);

    $order = Order::factory()->create([
        'sales_id' => $this->admin->id,
        'total_amount' => 1000,
        'order_date' => '2026-03-10',
    ]);

    PaymentStatus::create([
        'order_id' => $order->id,
        'status' => 'full',
        'amount' => 1000,
        'effective_date' => '2026-03-15',
    ]);
});

/** @return array<string, mixed> */
function marchFilters(): array
{
    return ['pageFilters' => ['start_date' => '2026-03-01', 'end_date' => '2026-03-31']];
}

test('each breakdown row links to the orders it counts', function () {
    $territory = Territory::factory()->create();
    $department = Department::factory()->create(['name' => Department::SALES]);
    $supervisor = User::factory()->create(['department_id' => $department->id]);
    PermissionRole::findOrCreate(RoleEnum::SalesSupervisorClinicalDiagnostic->value, 'web');
    $supervisor->assignRole(RoleEnum::SalesSupervisorClinicalDiagnostic->value);
    $marketing = User::factory()->create();
    $customer = Customer::factory()->create();
    $principal = Principal::factory()->create();
    $principal->marketingUsers()->attach($marketing->id);
    $unit = OrgUnit::factory()->create(['leader_user_id' => $supervisor->id]);
    $unit->territories()->sync([$territory->id]);
    $sales = User::factory()->create(['org_unit_id' => $unit->id]);

    $order = Order::factory()->create([
        'sales_id' => $sales->id,
        'end_customer_id' => $customer->id,
        'principal_id' => $principal->id,
        'total_amount' => 500,
        'order_date' => '2026-03-20',
    ]);

    PaymentStatus::create([
        'order_id' => $order->id,
        'status' => 'partial',
        'amount' => 500,
        'effective_date' => '2026-03-21',
    ]);

    $dimensions = [
        'territory' => ['territory_id', $territory->id],
        'sales_rep' => ['sales_id', $sales->id],
        'sales_supervisor' => ['sales_supervisor_id', $supervisor->id],
        'principal' => ['principal_id', $principal->id],
        'marketing' => ['marketing_id', $marketing->id],
        'customer' => ['customer_id', $customer->id],
    ];

    foreach ($dimensions as $dimension => [$filter, $id]) {
        $groups = Livewire::test(SalesRevenueWidget::class, marchFilters())
            ->set('dimension', $dimension)
            ->instance()
            ->getGroups();

        $group = collect($groups)->first(fn (array $group): bool => (string) $group['key'] === (string) $id);

        expect($group)->not->toBeNull("{$dimension} should list the order's row")
            ->and($group['url'])->toBeString();

        parse_str((string) parse_url($group['url'], PHP_URL_QUERY), $query);

        expect($query['filters'][$filter]['value'])->toBe((string) $id)
            ->and($query['filters']['order_month']['value'])->toBe('2026-03')
            ->and($query['filters'])->not->toHaveKey('payment_status');
    }
});

test('following a breakdown link opens exactly the orders it counted', function () {
    $sales = User::factory()->create();
    $otherSales = User::factory()->create();

    $counted = Order::factory()->create(['sales_id' => $sales->id, 'total_amount' => 400, 'order_date' => '2026-03-05']);
    $unpaid = Order::factory()->create(['sales_id' => $sales->id, 'total_amount' => 900, 'order_date' => '2026-03-06']);
    $other = Order::factory()->create(['sales_id' => $otherSales->id, 'total_amount' => 700, 'order_date' => '2026-03-07']);

    PaymentStatus::create(['order_id' => $counted->id, 'status' => 'full', 'amount' => 400, 'effective_date' => '2026-03-05']);
    PaymentStatus::create(['order_id' => $other->id, 'status' => 'full', 'amount' => 700, 'effective_date' => '2026-03-07']);

    $group = collect(Livewire::test(SalesRevenueWidget::class, marchFilters())
        ->set('dimension', 'sales_rep')
        ->set('metric', 'paid')
        ->instance()
        ->getGroups())->first(fn (array $row): bool => (string) $row['key'] === (string) $sales->id);

    parse_str((string) parse_url($group['url'], PHP_URL_QUERY), $query);

    expect($query['filters']['payment_status']['values'])->toContain('full', 'partial');

    $this->get($group['url'])
        ->assertOk()
        ->assertSee($counted->order_number)
        ->assertDontSee($unpaid->order_number)
        ->assertDontSee($other->order_number);
});

test('the unassigned Total PO link opens the unpaid orders the amount includes', function () {
    $paid = Order::factory()->create(['sales_id' => null, 'total_amount' => 300, 'order_date' => '2026-03-05']);
    $unpaid = Order::factory()->create(['sales_id' => null, 'total_amount' => 900, 'order_date' => '2026-03-06']);

    PaymentStatus::create(['order_id' => $paid->id, 'status' => 'full', 'amount' => 300, 'effective_date' => '2026-03-05']);

    $widget = Livewire::test(SalesRevenueWidget::class, marchFilters())
        ->set('dimension', 'sales_rep')
        ->instance();

    $group = collect($widget->getGroups())->first(fn (array $row): bool => $row['key'] === 'unassigned');

    expect($group)->not->toBeNull();

    $this->get($group['url'])
        ->assertOk()
        ->assertSee($paid->order_number)
        ->assertSee($unpaid->order_number);
});

test('the unassigned bucket links to unassigned orders', function () {
    $groups = collect(Livewire::test(SalesRevenueWidget::class, marchFilters())->instance()->getGroups());

    $unassigned = $groups->first(fn (array $group): bool => $group['key'] === 'unassigned');

    expect($unassigned)->not->toBeNull()
        ->and($unassigned['url'])->toBeString();

    parse_str((string) parse_url($unassigned['url'], PHP_URL_QUERY), $query);

    expect($query['filters']['territory_id']['value'])->toBe('unassigned');
});

test('the breakdown rows render as links to the orders list', function () {
    Livewire::test(SalesRevenueWidget::class, marchFilters())
        ->set('dimension', 'sales_rep')
        ->assertSee('orders?filters', false)
        ->assertSee('wire:navigate', false);
});

test('the widget renders its heading, summary and group value', function () {
    Livewire::test(SalesRevenueWidget::class, marchFilters())
        ->assertSee('Sales Revenue')
        ->assertSee('1.000')
        ->assertSee('1 territory')
        ->assertDontSee('No invoices in this period.');
});

test('the widget no longer renders an invoice table', function () {
    Livewire::test(SalesRevenueWidget::class, marchFilters())
        ->assertDontSee('Payment date')
        ->assertDontSee('Order date')
        ->assertDontSee('Showing 1 to');
});

test('changing the group by dimension regroups the values', function () {
    Livewire::test(SalesRevenueWidget::class, marchFilters())
        ->assertDontSee($this->admin->name)
        ->set('dimension', 'sales_rep')
        ->assertSee($this->admin->name)
        ->assertSee('1 sales rep')
        ->assertSee('1.000');
});

test('value select switches between Total PO and Total Invoice', function () {
    $order = Order::factory()->create([
        'sales_id' => $this->admin->id,
        'total_amount' => 5000,
        'order_date' => '2026-03-11',
    ]);

    PaymentStatus::create([
        'order_id' => $order->id,
        'status' => 'partial',
        'amount' => 200,
        'effective_date' => '2026-03-12',
    ]);

    Order::factory()->create([
        'sales_id' => $this->admin->id,
        'total_amount' => 5000,
        'order_date' => '2026-03-12',
    ]);

    $component = Livewire::test(SalesRevenueWidget::class, marchFilters())
        ->assertSee('Total PO')
        ->assertSee('Total Invoice');

    expect($component->instance()->getTotal())->toBe(11000.0);

    $component->set('metric', 'paid');
    expect($component->instance()->getTotal())->toBe(1200.0);
    $component->assertSee('1.200');
});

test('groups are listed from the largest value down', function () {
    $other = User::factory()->create();
    $other->assignRole('Super Admin');

    $bigOrder = Order::factory()->create([
        'sales_id' => $other->id,
        'total_amount' => 9000,
        'order_date' => '2026-03-12',
    ]);

    PaymentStatus::create([
        'order_id' => $bigOrder->id,
        'status' => 'full',
        'amount' => 9000,
        'effective_date' => '2026-03-13',
    ]);

    $groups = Livewire::test(SalesRevenueWidget::class, marchFilters())
        ->set('dimension', 'sales_rep')
        ->instance()
        ->getGroups();

    expect($groups)->toHaveCount(2)
        ->and($groups[0]['amount'])->toContain('9.000')
        ->and($groups[0]['share'])->toBe(90.0)
        ->and($groups[1]['share'])->toBe(10.0);
});

test('only the top five groups are shown', function () {
    foreach (range(1, 6) as $index) {
        $rep = User::factory()->create();
        $rep->assignRole('Super Admin');

        $order = Order::factory()->create([
            'sales_id' => $rep->id,
            'total_amount' => 1000 * $index,
            'order_date' => '2026-03-14',
        ]);

        PaymentStatus::create([
            'order_id' => $order->id,
            'status' => 'full',
            'amount' => 1000 * $index,
            'effective_date' => '2026-03-15',
        ]);
    }

    $groups = Livewire::test(SalesRevenueWidget::class, marchFilters())
        ->set('dimension', 'sales_rep')
        ->instance()
        ->getGroups();

    expect($groups)->toHaveCount(5)
        ->and($groups[0]['amount'])->toContain('6.000')
        ->and(collect($groups)->pluck('amount')->last())->toContain('2.000');
});

test('the widget renders an empty state when the period has no invoices', function () {
    Livewire::test(SalesRevenueWidget::class, [
        'pageFilters' => ['start_date' => '2025-01-01', 'end_date' => '2025-01-31'],
    ])
        ->assertSee('No invoices in this period.')
        ->assertSee('0 territories');
});

test('the sales dashboard hosts the widget with a period filter form', function () {
    Livewire::test(SalesDashboard::class)
        ->assertSee('Sales Revenue')
        ->assertSee('Month')
        ->assertSee('Year');
});

test('the unassigned Sales Supervisor link shows only orders with no resolved supervisor', function () {
    $department = Department::factory()->create(['name' => Department::SALES]);
    $manager = User::factory()->create(['department_id' => $department->id]);
    $manager->assignRole(RoleEnum::AreaSalesManager->value);
    $unit = OrgUnit::factory()->create(['leader_user_id' => $manager->id]);
    $rep = User::factory()->create(['department_id' => $department->id, 'org_unit_id' => $unit->id]);
    $assigned = Order::factory()->create(['sales_id' => $rep->id, 'total_amount' => 400, 'order_date' => '2026-03-05']);

    $orphanRep = User::factory()->create(['department_id' => $department->id]);
    $unassigned = Order::factory()->create(['sales_id' => $orphanRep->id, 'total_amount' => 600, 'order_date' => '2026-03-06']);
    $noSales = Order::factory()->create(['sales_id' => null, 'total_amount' => 100, 'order_date' => '2026-03-07']);

    $groups = collect(Livewire::test(SalesRevenueWidget::class, marchFilters())
        ->set('dimension', 'sales_supervisor')
        ->instance()
        ->getGroups());

    $assignedGroup = $groups->first(fn (array $group): bool => (string) $group['key'] === (string) $manager->id);
    $unassignedGroup = $groups->first(fn (array $group): bool => $group['key'] === 'unassigned');

    expect($assignedGroup)->not->toBeNull()
        ->and($unassignedGroup)->not->toBeNull();

    $this->get($assignedGroup['url'])
        ->assertOk()
        ->assertSee($assigned->order_number)
        ->assertDontSee($unassigned->order_number)
        ->assertDontSee($noSales->order_number);

    $this->get($unassignedGroup['url'])
        ->assertOk()
        ->assertSee($unassigned->order_number)
        ->assertSee($noSales->order_number)
        ->assertDontSee($assigned->order_number);
});

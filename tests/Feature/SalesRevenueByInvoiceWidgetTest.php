<?php

use App\Filament\Pages\SalesDashboard;
use App\Filament\Widgets\SalesRevenueByInvoiceWidget;
use App\Models\Order;
use App\Models\PaymentStatus;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;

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

test('the widget renders its heading, summary and group value', function () {
    Livewire::test(SalesRevenueByInvoiceWidget::class, marchFilters())
        ->assertSee('Sales Revenue (By Invoice)')
        ->assertSee('1.000')
        ->assertSee('1 territory')
        ->assertDontSee('No invoices in this period.');
});

test('the widget no longer renders an invoice table', function () {
    Livewire::test(SalesRevenueByInvoiceWidget::class, marchFilters())
        ->assertDontSee('Payment date')
        ->assertDontSee('Order date')
        ->assertDontSee('Showing 1 to');
});

test('changing the group by dimension regroups the values', function () {
    Livewire::test(SalesRevenueByInvoiceWidget::class, marchFilters())
        ->assertDontSee($this->admin->name)
        ->set('dimension', 'sales_rep')
        ->assertSee($this->admin->name)
        ->assertSee('1 sales rep')
        ->assertSee('1.000');
});

test('changing the value metric switches between total and paid amounts', function () {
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

    $component = Livewire::test(SalesRevenueByInvoiceWidget::class, marchFilters());

    expect($component->instance()->getTotal())->toBe(6000.0);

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

    $groups = Livewire::test(SalesRevenueByInvoiceWidget::class, marchFilters())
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

    $groups = Livewire::test(SalesRevenueByInvoiceWidget::class, marchFilters())
        ->set('dimension', 'sales_rep')
        ->instance()
        ->getGroups();

    expect($groups)->toHaveCount(5)
        ->and($groups[0]['amount'])->toContain('6.000')
        ->and(collect($groups)->pluck('amount')->last())->toContain('2.000');
});

test('the widget renders an empty state when the period has no invoices', function () {
    Livewire::test(SalesRevenueByInvoiceWidget::class, [
        'pageFilters' => ['start_date' => '2025-01-01', 'end_date' => '2025-01-31'],
    ])
        ->assertSee('No invoices in this period.')
        ->assertSee('0 territories');
});

test('the sales dashboard hosts the widget with a period filter form', function () {
    Livewire::test(SalesDashboard::class)
        ->assertSee('Sales Revenue (By Invoice)')
        ->assertSee('Period');
});

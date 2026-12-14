<?php

namespace Tests\Feature;

use App\Filament\Resources\Orders\Pages\ListOrders;
use App\Models\Order;
use App\Models\PaymentStatus;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;

use function Pest\Laravel\seed;

uses(RefreshDatabase::class);

beforeEach(function () {
    seed(RolesAndPermissionsSeeder::class);
});

test('orders table shows the stored net sales amount', function () {
    $user = User::factory()->create();
    // Without a role the panel denies the list and Filament has no table to
    // assert against; the sibling order-list tests authorize the same way.
    $user->assignRole('Super Admin');
    $order = Order::factory()->create([
        'created_by' => $user->id,
        'net_sales_total' => null,
        'total_amount' => 98765,
    ]);

    Livewire::actingAs($user)
        ->test(ListOrders::class)
        ->assertTableColumnStateSet('total_amount', 98765, $order);
});

test('orders table shows what was paid and totals it across the filtered orders', function () {
    $user = User::factory()->create();
    $user->assignRole('Super Admin');
    $partial = Order::factory()->create(['total_amount' => 1000, 'order_date' => '2026-03-10']);
    $full = Order::factory()->create(['total_amount' => 500, 'order_date' => '2026-03-11']);
    $unpaid = Order::factory()->create(['total_amount' => 700, 'order_date' => '2026-03-12']);
    $outside = Order::factory()->create(['total_amount' => 900, 'order_date' => '2026-04-01']);

    foreach ([[$partial, 'partial', 300], [$full, 'full', 500], [$outside, 'full', 900]] as [$order, $status, $amount]) {
        PaymentStatus::create([
            'order_id' => $order->id,
            'status' => $status,
            'amount' => $amount,
            'effective_date' => $order->order_date,
        ]);
    }

    Livewire::actingAs($user)
        ->test(ListOrders::class)
        ->assertTableColumnStateSet('paid_amount', 300, $partial)
        ->assertTableColumnStateSet('paid_amount', 0, $unpaid)
        ->assertTableColumnSummarySet('paid_amount', 'paid', 1700)
        ->filterTable('order_month', '2026-03')
        ->assertTableColumnSummarySet('paid_amount', 'paid', 800);
});

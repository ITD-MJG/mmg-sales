<?php

namespace Tests\Feature;

use App\Filament\Resources\Orders\Pages\ListOrders;
use App\Models\DeliveryStatus;
use App\Models\Order;
use App\Models\PaymentStatus;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\seed;
use function Pest\Livewire\livewire;

uses(RefreshDatabase::class);

beforeEach(function () {
    seed(RolesAndPermissionsSeeder::class);
    $this->user = User::factory()->create();
    $this->user->assignRole('Super Admin');
    actingAs($this->user);
});

function orderForFilters(string $date, array $attributes = []): Order
{
    return Order::factory()->create([
        'order_date' => $date,
        'total_amount' => 100,
        ...$attributes,
    ]);
}

function paymentFor(Order $order, string $status): void
{
    PaymentStatus::create([
        'order_id' => $order->id,
        'status' => $status,
        'amount' => 100,
        'effective_date' => $order->order_date,
    ]);
}

function deliveryFor(Order $order, array $attributes): void
{
    DeliveryStatus::create(['order_id' => $order->id, ...$attributes]);
}

it('filters orders by month', function () {
    $march = orderForFilters('2026-03-12');
    $april = orderForFilters('2026-04-02');

    livewire(ListOrders::class)
        ->assertCanSeeTableRecords([$march, $april])
        ->filterTable('order_month', '2026-03')
        ->assertCanSeeTableRecords([$march])
        ->assertCanNotSeeTableRecords([$april]);
});

it('filters orders by multiple payment statuses', function () {
    $paid = orderForFilters('2026-03-01');
    $partial = orderForFilters('2026-03-02');
    $pending = orderForFilters('2026-03-03');
    paymentFor($paid, 'full');
    paymentFor($partial, 'partial');

    livewire(ListOrders::class)
        ->filterTable('payment_status', ['full', 'partial'])
        ->assertCanSeeTableRecords([$paid, $partial])
        ->assertCanNotSeeTableRecords([$pending]);
});

it('treats orders without payments as pending when filtering', function () {
    $paid = orderForFilters('2026-03-01');
    $pending = orderForFilters('2026-03-02');
    paymentFor($paid, 'full');

    livewire(ListOrders::class)
        ->filterTable('payment_status', ['pending'])
        ->assertCanSeeTableRecords([$pending])
        ->assertCanNotSeeTableRecords([$paid]);
});

it('filters orders by multiple delivery statuses', function () {
    $delivered = orderForFilters('2026-03-01');
    $shipped = orderForFilters('2026-03-02');
    $transit = orderForFilters('2026-03-03');
    $pending = orderForFilters('2026-03-04');

    deliveryFor($delivered, ['carrier' => 'JNE', 'shipped_date' => '2026-03-02', 'delivered_date' => '2026-03-03']);
    deliveryFor($shipped, ['carrier' => 'JNE', 'shipped_date' => '2026-03-02']);
    deliveryFor($transit, ['carrier' => 'JNE']);

    livewire(ListOrders::class)
        ->filterTable('delivery_status', ['delivered', 'shipped'])
        ->assertCanSeeTableRecords([$delivered, $shipped])
        ->assertCanNotSeeTableRecords([$transit, $pending]);
});

it('treats orders without delivery rows as pending when filtering', function () {
    $delivered = orderForFilters('2026-03-01');
    $pending = orderForFilters('2026-03-02');
    deliveryFor($delivered, ['delivered_date' => '2026-03-03']);

    livewire(ListOrders::class)
        ->filterTable('delivery_status', ['pending'])
        ->assertCanSeeTableRecords([$pending])
        ->assertCanNotSeeTableRecords([$delivered]);
});

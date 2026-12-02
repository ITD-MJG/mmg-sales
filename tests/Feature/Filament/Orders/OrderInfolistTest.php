<?php

namespace Tests\Feature\Filament\Orders;

use App\Filament\Resources\Orders\Pages\ViewOrder;
use App\Models\Order;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;

use function Pest\Laravel\actingAs;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);

    $user = User::factory()->create();
    $user->assignRole('Super Admin');

    actingAs($user);

    $this->order = Order::factory()->create();
});

it('keeps the totals section sticky beside the product list', function () {
    Livewire::test(ViewOrder::class, ['record' => $this->order->getRouteKey()])
        ->assertSeeHtml('lg:sticky')
        ->assertSeeHtml('lg:self-start')
        ->assertSeeHtml('lg:top-20');
});

it('shows the latest delivery and payment status in the order details', function () {
    $this->order->deliveryStatuses()->create(['status' => 'delivered']);
    $this->order->paymentStatuses()->create([
        'status' => 'full',
        'amount' => $this->order->total_amount,
        'effective_date' => now(),
    ]);

    Livewire::test(ViewOrder::class, ['record' => $this->order->getRouteKey()])
        ->assertSee('Delivery Status')
        ->assertSee('Payment Status')
        ->assertSee('Delivered')
        ->assertSee('Paid');
});

it('reads pending for an order with no status row yet', function () {
    Livewire::test(ViewOrder::class, ['record' => $this->order->getRouteKey()])
        ->assertSee('Delivery Status')
        ->assertSee('Payment Status')
        ->assertSee('Pending');
});

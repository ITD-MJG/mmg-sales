<?php

namespace Tests\Feature;

use App\Filament\Resources\Orders\Pages\ListOrders;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Principal;
use App\Models\Product;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;

use function Pest\Laravel\seed;

uses(RefreshDatabase::class);

beforeEach(function () {
    seed(RolesAndPermissionsSeeder::class);
});

test('orders table totals ordered quantities and opens the product breakdown', function () {
    $user = User::factory()->create();
    $user->assignRole('Super Admin');
    $order = Order::factory()->create(['created_by' => $user->id]);
    $principal = Principal::factory()->create(['name' => 'Modal Principal']);
    $product = Product::factory()->create(['name' => 'Click-to-view widget', 'principal_id' => $principal->id]);
    OrderItem::factory()->count(2)->create([
        'order_id' => $order->id,
        'item_id' => $product->id,
        'quantity' => 3,
        'unit_price' => 1500,
        'subtotal' => 4500,
    ]);

    $component = Livewire::actingAs($user)
        ->test(ListOrders::class)
        ->assertTableColumnExists('order_items_sum_quantity')
        ->assertTableColumnStateSet('order_items_sum_quantity', 6, $order)
        ->assertSeeHtml('Total ordered product quantity');

    // The column click mounts an action that must be registered on the table.
    $component->mountTableAction('productList', (string) $order->getKey());
    expect($component->instance()->mountedActions)->toHaveCount(1);

    $action = $component->instance()->getTable()->getAction('productList');
    $action->record($order);
    $html = (string) $action->getModalContent();

    expect($html)
        ->toContain('Click-to-view widget')
        ->toContain('Principal')
        ->toContain('Modal Principal')
        ->toContain('Qty')
        ->toContain('Unit Price')
        ->toContain('Line Total')
        ->toContain('6');
});

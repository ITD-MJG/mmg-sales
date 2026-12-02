<?php

namespace Tests\Feature\Filament\Orders;

use App\Filament\Actions\DeliveryStatusHistoryAction;
use App\Filament\Actions\PaymentStatusHistoryAction;
use App\Filament\Resources\Orders\Pages\ViewOrder;
use App\Models\DeliveryStatus;
use App\Models\Order;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

use function Pest\Laravel\seed;
use function Pest\Livewire\livewire;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    seed(RolesAndPermissionsSeeder::class);

    $this->user = User::factory()->create();
    $this->user->givePermissionTo(['view_any_order', 'view_order']);

    $this->actingAs($this->user);
});

function orderWithHistory(): Order
{
    $order = Order::factory()->create(['total_amount' => 1000000]);

    DeliveryStatus::create([
        'order_id' => $order->id,
        'carrier' => 'JNE',
        'tracking_number' => 'OLD-TRACK-1',
        'shipped_date' => '2026-11-02',
        'created_at' => now()->subDays(3),
    ]);

    DeliveryStatus::create([
        'order_id' => $order->id,
        'carrier' => 'J&T',
        'tracking_number' => 'NEW-TRACK-2',
        'shipped_date' => '2026-11-09',
        'created_at' => now(),
    ]);

    $order->paymentStatuses()->create([
        'amount' => 250000,
        'effective_date' => '2026-11-01',
        'status' => 'partial',
        'notes' => 'First instalment',
        'created_at' => now()->subDays(2),
    ]);

    $order->paymentStatuses()->create([
        'amount' => 750000,
        'effective_date' => '2026-11-20',
        'status' => 'full',
        'notes' => 'Settled',
        'created_at' => now(),
    ]);

    return $order;
}

/**
 * The entry actions live on infolist entries, so they need the schema component
 * context the browser sends when the badge is clicked.
 */
function mountEntryHistoryAction(Order $order, string $action, string $schemaComponent): string
{
    $component = livewire(ViewOrder::class, ['record' => $order->getRouteKey()])
        ->call('mountAction', $action, [], [
            'recordKey' => $order->getRouteKey(),
            'schemaComponent' => $schemaComponent,
        ]);

    return (string) $component->instance()->getMountedAction()->getModalContent()->render();
}

it('opens delivery history from the delivery status entry, newest first', function (): void {
    $order = orderWithHistory();

    $history = mountEntryHistoryAction(
        $order,
        DeliveryStatusHistoryAction::getDefaultName(),
        'infolist.latestDeliveryStatus.status_label',
    );

    expect($history)
        ->toContain('NEW-TRACK-2')
        ->toContain('OLD-TRACK-1')
        ->toContain('J&amp;T')
        ->and(strpos($history, 'NEW-TRACK-2'))->toBeLessThan(strpos($history, 'OLD-TRACK-1'));
});

it('opens payment history from the payment status entry, newest first', function (): void {
    $order = orderWithHistory();

    $history = mountEntryHistoryAction(
        $order,
        PaymentStatusHistoryAction::getDefaultName(),
        'infolist.latestPaymentStatus.status',
    );

    expect($history)
        ->toContain('Settled')
        ->toContain('First instalment')
        ->toContain('750.000')
        ->and(strpos($history, 'Settled'))->toBeLessThan(strpos($history, 'First instalment'));
});

it('shows an empty state when the order has no history', function (): void {
    $order = Order::factory()->create();

    $history = mountEntryHistoryAction(
        $order,
        PaymentStatusHistoryAction::getDefaultName(),
        'infolist.latestPaymentStatus.status',
    );

    expect($history)->toContain('No payment updates recorded for this order yet.');
});

it('makes both status entries clickable on the view page', function (): void {
    $order = orderWithHistory();

    $html = livewire(ViewOrder::class, ['record' => $order->getRouteKey()])->html();

    expect($html)
        ->toContain("mountAction('deliveryStatusHistory'")
        ->toContain("mountAction('paymentStatusHistory'");
});

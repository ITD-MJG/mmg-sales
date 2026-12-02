<?php

namespace App\Filament\Actions;

use App\Models\Order;
use Filament\Actions\Action;
use Illuminate\Contracts\View\View;

/**
 * Read-only timeline of every delivery update on an order, newest first.
 * Attached to the Delivery Status entry of the order infolist.
 */
class DeliveryStatusHistoryAction extends Action
{
    public static function getDefaultName(): ?string
    {
        return 'deliveryStatusHistory';
    }

    protected function setUp(): void
    {
        parent::setUp();

        $this
            ->modalHeading('Delivery status history')
            ->modalDescription('Every delivery update recorded for this order, newest first.')
            ->modalSubmitAction(false)
            ->modalCancelActionLabel('Close')
            ->modalContent(fn (Order $record): View => view('filament.orders.status-history', [
                'empty' => 'No delivery updates recorded for this order yet.',
                'items' => $record->deliveryStatuses()
                    ->orderByDesc('created_at')
                    ->orderByDesc('id')
                    ->get()
                    ->map(fn ($status): array => [
                        'label' => $status->status_label,
                        'color' => match ($status->status) {
                            'delivered' => 'success',
                            'failed_attempt', 'returned' => 'danger',
                            'shipped', 'in_transit', 'out_for_delivery', 'picked_up' => 'info',
                            default => 'gray',
                        },
                        'at' => $status->created_at?->translatedFormat('d M Y H:i') ?? '—',
                        'lines' => array_filter([
                            'Carrier' => $status->carrier ?: null,
                            'Tracking number' => $status->tracking_number ?: null,
                            'Shipped' => $status->shipped_date?->translatedFormat('d M Y'),
                            'Delivered' => $status->delivered_date?->translatedFormat('d M Y'),
                            'Proof of delivery' => $status->proof_of_delivery ? 'Attached' : null,
                        ], fn ($value): bool => filled($value)),
                        'notes' => $status->notes,
                    ])
                    ->all(),
            ]));
    }
}

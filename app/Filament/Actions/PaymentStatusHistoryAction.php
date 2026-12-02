<?php

namespace App\Filament\Actions;

use App\Models\Order;
use Filament\Actions\Action;
use Illuminate\Contracts\View\View;
use NumberFormatter;

/**
 * Read-only timeline of every payment update on an order, newest first.
 * Attached to the Payment Status entry of the order infolist.
 */
class PaymentStatusHistoryAction extends Action
{
    public static function getDefaultName(): ?string
    {
        return 'paymentStatusHistory';
    }

    protected function setUp(): void
    {
        parent::setUp();

        $this
            ->modalHeading('Payment status history')
            ->modalDescription('Every payment update recorded for this order, newest first.')
            ->modalSubmitAction(false)
            ->modalCancelActionLabel('Close')
            ->modalContent(fn (Order $record): View => view('filament.orders.status-history', [
                'empty' => 'No payment updates recorded for this order yet.',
                'items' => $record->paymentStatuses()
                    ->orderByDesc('created_at')
                    ->orderByDesc('id')
                    ->get()
                    ->map(fn ($status): array => [
                        'label' => ucfirst($status->status),
                        'color' => match ($status->status) {
                            'full' => 'success',
                            'partial' => 'warning',
                            default => 'gray',
                        },
                        'at' => $status->created_at?->translatedFormat('d M Y H:i') ?? '—',
                        'lines' => array_filter([
                            'Amount' => $this->money((float) $status->amount),
                            'Effective date' => $status->effective_date?->translatedFormat('d M Y'),
                        ], fn ($value): bool => filled($value)),
                        'notes' => $status->notes,
                    ])
                    ->all(),
            ]));
    }

    private function money(float $amount): string
    {
        return (new NumberFormatter('id_ID', NumberFormatter::CURRENCY))->formatCurrency($amount, 'IDR');
    }
}

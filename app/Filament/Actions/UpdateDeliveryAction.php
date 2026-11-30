<?php

namespace App\Filament\Actions;

use App\Models\DeliveryStatus;
use App\Models\Order;
use App\Support\ProofImage;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\View\View;

class UpdateDeliveryAction extends Action
{
    public static function getDefaultName(): ?string
    {
        return 'updateDelivery';
    }

    protected function setUp(): void
    {
        parent::setUp();

        $this
            ->label('Update Delivery')
            ->icon(Heroicon::Truck)
            ->color('info')
            ->visible(fn () => auth()->user()->can('update_delivery_order'))
            ->modalWidth('2xl')
            // Rendered above the form so the shipment being recorded is
            // entered against the record it extends, not blind to it.
            ->modalContent(fn (Order $record): View => view('filament.actions.delivery-history', [
                'order' => $record,
                'deliveries' => $record->deliveryStatuses()->orderByDesc('id')->get(),
            ]))
            ->form([
                TextInput::make('carrier')
                    ->label('Carrier')
                    ->placeholder('e.g. JNE, J&T, SiCepat'),
                TextInput::make('tracking_number')
                    ->label('Tracking Number')
                    ->placeholder('Enter tracking number'),
                DatePicker::make('shipped_date')
                    ->label('Shipped Date')
                    ->default(now()->toDateString()),
                Select::make('status')
                    ->label('Delivery Status')
                    ->options(DeliveryStatus::STATUS_OPTIONS)
                    ->placeholder('Derive from dates')
                    ->helperText('Leave empty to derive the status from the dates.'),
                DatePicker::make('delivered_date')
                    ->label('Delivered Date')
                    ->afterOrEqual('shipped_date'),
                FileUpload::make('proof_of_delivery')
                    ->label('Proof of Delivery')
                    ->helperText('Photo of the delivered order. Saved as WebP to save space.')
                    ->image()
                    ->disk('public')
                    ->directory('deliveries/proofs')
                    ->acceptedFileTypes(['image/jpeg', 'image/png', 'image/webp'])
                    ->maxSize(5120)
                    // Only meaningful once the order has actually arrived.
                    ->visible(fn (Get $get): bool => filled($get('delivered_date')))
                    ->columnSpanFull(),
                Textarea::make('notes')
                    ->label('Notes')
                    ->rows(3),
            ])
            ->action(function (array $data, Order $record): void {
                // visible() only hides the button; a crafted mount still
                // reaches this closure, so the permission is re-checked here.
                abort_unless(auth()->user()?->can('update_delivery_order'), 403);

                if (filled($data['proof_of_delivery'] ?? null)) {
                    $data['proof_of_delivery'] = ProofImage::webp($data['proof_of_delivery']);
                }

                $record->deliveryStatuses()->create($data);
            })
            // Mounted by name from the per-row buttons in the history table.
            // registerModalActions() keeps them out of the footer, where a
            // button with no delivery to point at would be meaningless.
            ->registerModalActions([
                EditDeliveryAction::make(),
                DeleteDeliveryAction::make(),
            ])
            ->successNotificationTitle('Delivery status updated');
    }
}

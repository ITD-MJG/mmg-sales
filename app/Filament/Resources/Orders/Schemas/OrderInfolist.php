<?php

namespace App\Filament\Resources\Orders\Schemas;

use App\Filament\Actions\DeliveryStatusHistoryAction;
use App\Filament\Actions\PaymentStatusHistoryAction;
use Carbon\Carbon;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class OrderInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Grid::make(4)
                    ->columnSpanFull()
                    ->schema([
                        Section::make('Order Details')
                            ->columnSpan(3)
                            ->schema([
                                Grid::make(3)
                                    ->schema([
                                        TextEntry::make('order_number')
                                            ->label('Order #')
                                            ->weight('bold'),
                                        TextEntry::make('reg_inst')
                                            ->label('Type')
                                            ->badge()
                                            ->color(fn (string $state): string => match ($state) {
                                                'REG' => 'info',
                                                'INST' => 'warning',
                                                'Consumable' => 'success',
                                                default => 'gray',
                                            }),
                                        TextEntry::make('sales_type_id')
                                            ->label('Sales Type'),
                                        TextEntry::make('jual_kso')
                                            ->label('Jual/KSO'),
                                        TextEntry::make('distributor.name')
                                            ->label('Distributor'),
                                        TextEntry::make('order_date')
                                            ->label('Date')
                                            ->date('d M Y')
                                            ->formatStateUsing(fn ($state) => strtoupper(Carbon::parse($state)->translatedFormat('d M Y'))),
                                        TextEntry::make('po_number')
                                            ->label('PO Number')
                                            ->placeholder('-'),
                                        TextEntry::make('payment_method')
                                            ->label('Payment Method'),
                                        TextEntry::make('sales.name')
                                            ->label('Sales / Marketing')
                                            ->weight('bold'),
                                        TextEntry::make('latestDeliveryStatus.status_label')
                                            ->label('Delivery Status')
                                            ->badge()
                                            ->placeholder('Pending')
                                            ->color(fn (?string $state): string => match ($state) {
                                                'Delivered' => 'success',
                                                'Shipped' => 'primary',
                                                'In Transit' => 'info',
                                                default => 'gray',
                                            })
                                            ->tooltip('Click to see the delivery history')
                                            ->action(DeliveryStatusHistoryAction::make()),
                                        TextEntry::make('latestPaymentStatus.status')
                                            ->label('Payment Status')
                                            ->badge()
                                            ->placeholder('Pending')
                                            ->formatStateUsing(fn ($state): string => match ($state) {
                                                'full' => 'Paid',
                                                'partial' => 'Partial',
                                                'pending' => 'Pending',
                                                default => ucfirst($state ?? 'Pending'),
                                            })
                                            ->color(fn ($state): string => match ($state) {
                                                'full' => 'success',
                                                'partial' => 'warning',
                                                'pending' => 'gray',
                                                default => 'gray',
                                            })
                                            ->tooltip('Click to see the payment history')
                                            ->action(PaymentStatusHistoryAction::make()),
                                    ]),
                            ]),

                        Section::make('Customer Details')
                            ->columnSpan(1)
                            ->schema([
                                TextEntry::make('customer.name')
                                    ->label('End Customer')
                                    ->weight('bold'),

                                Grid::make(2)
                                    ->schema([
                                        TextEntry::make('billing_address')
                                            ->label('Billing Address'),
                                        TextEntry::make('shipping_address')
                                            ->label('Shipping Address'),
                                    ]),
                            ]),
                    ]),

                Grid::make(4)
                    ->columnSpanFull()
                    ->schema([
                        Section::make('Product Details')
                            ->columnSpan(3)
                            ->schema([
                                RepeatableEntry::make('orderItems')
                                    ->schema([
                                        Grid::make(4)
                                            ->schema([
                                                TextEntry::make('item.name')
                                                    ->label('Item')
                                                    ->weight('bold'),
                                                TextEntry::make('quantity')
                                                    ->label('Qty'),
                                                TextEntry::make('unit_price')
                                                    ->label('Unit Price')
                                                    ->money('IDR'),
                                                TextEntry::make('subtotal')
                                                    ->label('Line Total')
                                                    ->money('IDR'),
                                            ]),
                                    ]),
                            ]),

                        Section::make('Total')
                            ->columnSpan(1)
                            // Follows the viewport while the tall product list scrolls
                            // past it; lg-only because below that the two stack.
                            ->extraAttributes(['class' => 'lg:sticky lg:top-20 lg:self-start'])
                            ->schema([
                                TextEntry::make('subtotal')
                                    ->label('Gross Sales')
                                    ->money('IDR'),
                                TextEntry::make('discount_on')
                                    ->label('Discount')
                                    ->formatStateUsing(fn ($state) => $state ? $state.'%' : '0%'),
                                TextEntry::make('total_amount')
                                    ->label('Net Sales')
                                    ->money('IDR')
                                    ->weight('bold')
                                    ->color('success'),
                            ]),
                    ]),

                Section::make('Additional Notes')
                    ->columnSpanFull()
                    ->schema([
                        TextEntry::make('notes')
                            ->hiddenLabel()
                            ->placeholder('No additional notes.'),
                    ]),
            ]);
    }
}

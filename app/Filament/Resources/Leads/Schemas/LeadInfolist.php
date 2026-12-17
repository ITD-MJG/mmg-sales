<?php

namespace App\Filament\Resources\Leads\Schemas;

use App\Filament\Resources\Customers\CustomerResource;
use App\Filament\Resources\Users\UserResource;
use App\Models\Lead;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class LeadInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Grid::make(2)
                    ->columnSpanFull()
                    ->schema([
                        Section::make('Lead Details')
                            ->columns(2)
                            ->schema([
                                TextEntry::make('lead_code')
                                    ->label('Lead Code')
                                    ->copyable(),
                                TextEntry::make('customer_name')
                                    ->label('Customer')
                                    ->weight('bold')
                                    ->url(fn ($record): ?string => $record->customer
                                        ? CustomerResource::getUrl('view', ['record' => $record->customer])
                                        : null)
                                    ->openUrlInNewTab(),
                                TextEntry::make('status')
                                    ->badge()
                                    ->formatStateUsing(fn (string $state): string => Lead::STATUS_LABELS[$state] ?? ucfirst($state))
                                    ->color(fn (string $state): string => match ($state) {
                                        'closed_won' => 'success',
                                        'closed_lost' => 'danger',
                                        'decision_maker' => 'primary',
                                        'negotiate' => 'warning',
                                        'convince' => 'info',
                                        'quotation' => 'primary',
                                        'qualification' => 'warning',
                                        'prospect' => 'info',
                                        'hold' => 'gray',
                                        default => 'gray',
                                    }),
                                TextEntry::make('priority')
                                    ->badge()
                                    ->formatStateUsing(fn (string $state): string => ucfirst($state)),
                                TextEntry::make('category')
                                    ->label('Category')
                                    ->badge()
                                    ->formatStateUsing(fn (?string $state): string => Lead::CATEGORY_LABELS[$state] ?? '-')
                                    ->color(fn (?string $state): string => $state === Lead::CATEGORY_REAGENTS ? 'info' : 'gray'),
                                TextEntry::make('confidence_level')
                                    ->label('Confidence')
                                    ->badge()
                                    ->formatStateUsing(fn (int|string|null $state): string => Lead::confidenceLabel($state))
                                    ->color(fn (int|string|null $state): string => match (true) {
                                        $state === null => 'gray',
                                        $state >= 76 => 'success',
                                        $state >= 51 => 'warning',
                                        $state >= 26 => 'info',
                                        default => 'gray',
                                    }),
                                TextEntry::make('email')
                                    ->copyable(),
                                TextEntry::make('phone')
                                    ->copyable(),
                                TextEntry::make('collaborators')
                                    ->label('Assigned To')
                                    ->state(function ($record): ?string {
                                        $names = $record->collaborators->pluck('name')->filter()->values();
                                        $others = $names->count() - 1;

                                        return $names->first().($others > 0 ? ' +'.$others : '');
                                    })
                                    ->tooltip(function ($record): ?string {
                                        $names = $record->collaborators->pluck('name')->filter()->values();

                                        return $names->isEmpty() ? null : $names->implode(', ');
                                    })
                                    ->placeholder('Unassigned'),
                                TextEntry::make('creator.name')
                                    ->label('Created By')

                                    ->url(fn ($record): ?string => $record->creator
                                        ? UserResource::getUrl('view', ['record' => $record->creator])
                                        : null)
                                    ->openUrlInNewTab(),
                                TextEntry::make('created_at')
                                    ->label('Created')
                                    ->dateTime('d M Y H:i'),
                            ]),

                        Section::make('Products')
                            ->schema([
                                RepeatableEntry::make('leadProductItems')
                                    ->label('Lead product items')
                                    ->columns(4)
                                    ->label('')
                                    ->table([
                                        RepeatableEntry\TableColumn::make('Product'),
                                        RepeatableEntry\TableColumn::make('Principal'),
                                        RepeatableEntry\TableColumn::make('Quantity'),
                                        RepeatableEntry\TableColumn::make('Unit Price'),
                                    ])
                                    ->schema([
                                        TextEntry::make('product.name')
                                            ->weight('bold'),
                                        TextEntry::make('product.principal.name'),
                                        TextEntry::make('quantity'),
                                        TextEntry::make('unit_price')
                                            ->money('IDR'),
                                    ])
                                    ->placeholder('No products yet'),
                                Grid::make(3)
                                    ->schema([
                                        TextEntry::make('estimated_revenue')
                                            ->label('Expected Revenue')
                                            ->money('IDR'),
                                        TextEntry::make('expected_closing_date')
                                            ->label('Estimated Closing Date')
                                            ->date('d M Y'),
                                        TextEntry::make('total_value')
                                            ->label('Total Value')
                                            ->money('IDR')
                                            ->state(fn ($record): float => $record->leadProductItems->sum(fn ($item): float => (float) $item->quantity * (float) $item->unit_price)),
                                    ]),
                            ]),
                    ]),

            ]);
    }
}

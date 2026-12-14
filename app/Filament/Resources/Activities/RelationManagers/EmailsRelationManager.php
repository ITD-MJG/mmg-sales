<?php

namespace App\Filament\Resources\Activities\RelationManagers;

use Filament\Actions\ViewAction;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class EmailsRelationManager extends RelationManager
{
    protected static string $relationship = 'emails';

    protected static ?string $title = 'Email History';

    public function infolist(Schema $schema): Schema
    {
        return $schema
            ->columns(2)
            ->components([
                TextEntry::make('user.name')->label('Sent by'),
                TextEntry::make('sent_at')->dateTime('d M Y H:i'),
                TextEntry::make('to')->label('To'),
                TextEntry::make('cc')->label('Cc')->placeholder('-'),
                TextEntry::make('subject')->columnSpanFull(),
                TextEntry::make('body')->label('Message')->html()->columnSpanFull(),
            ]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->recordTitleAttribute('subject')
            ->columns([
                TextColumn::make('subject')->limit(60)->searchable(),
                TextColumn::make('to')->searchable(),
                TextColumn::make('user.name')->label('Sent by'),
                TextColumn::make('sent_at')->dateTime('d M Y H:i')->sortable(),
            ])
            ->recordActions([
                ViewAction::make()->label('Preview'),
            ]);
    }
}

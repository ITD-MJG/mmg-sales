<?php

namespace App\Filament\Resources\OrgUnits\Tables;

use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class OrgUnitsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->reorderable('sort')
            ->defaultSort('sort')
            ->columns([
                TextColumn::make('name')
                    ->searchable()
                    ->sortable(),

                TextColumn::make('parent.name')
                    ->label('Parent')
                    ->placeholder('root')
                    ->sortable(),

                TextColumn::make('leader.name')
                    ->label('Leader')
                    ->placeholder('nobody')
                    ->searchable(),

                TextColumn::make('territories.name')
                    ->label('Territories')
                    ->badge()
                    ->placeholder('none'),

                IconColumn::make('see_all')
                    ->label('All')
                    ->boolean()
                    ->alignCenter(),

                TextColumn::make('users_count')
                    ->label('Members')
                    ->counts('users')
                    ->alignEnd(),

                IconColumn::make('is_active')
                    ->label('Active')
                    ->boolean()
                    ->alignCenter(),
            ])
            ->recordActions([
                EditAction::make(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                ]),
            ]);
    }
}

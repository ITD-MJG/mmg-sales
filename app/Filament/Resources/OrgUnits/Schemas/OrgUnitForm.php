<?php

namespace App\Filament\Resources\OrgUnits\Schemas;

use App\Models\OrgUnit;
use App\Models\Territory;
use Closure;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Builder;

class OrgUnitForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('name')
                    ->required()
                    ->maxLength(120)
                    ->columnSpanFull(),

                Select::make('parent_id')
                    ->label('Parent unit')
                    ->placeholder('— root unit —')
                    ->options(fn (?OrgUnit $record): array => OrgUnit::query()
                        ->when($record, fn (Builder $query) => $query->whereNotIn('id', $record->getAllDescendantIds()))
                        ->orderBy('name')
                        ->pluck('name', 'id')
                        ->all())
                    ->searchable()
                    ->rule(fn (?OrgUnit $record): Closure => function (string $attribute, mixed $value, Closure $fail) use ($record): void {
                        if ($record !== null && $value !== null && in_array((int) $value, $record->getAllDescendantIds(), true)) {
                            $fail('A unit cannot sit beneath itself.');
                        }
                    }),

                Select::make('leader_user_id')
                    ->label('Leader')
                    ->relationship('leader', 'name')
                    ->searchable(['name'])
                    ->preload()
                    ->helperText('Scope is granted by the unit you lead, so this is who sees the team.'),

                Select::make('territories')
                    ->label('Territories')
                    ->relationship('territories', 'name')
                    ->multiple()
                    ->preload()
                    ->helperText('Empty means no territory narrowing — still this subtree, never the whole company.')
                    ->rule(fn (Get $get): Closure => function (string $attribute, mixed $value, Closure $fail) use ($get): void {
                        $outside = OrgUnit::territoriesOutsideParent($get('parent_id'), (array) $value);

                        if ($outside !== []) {
                            $fail('Outside the parent unit: '.Territory::query()->whereKey($outside)->pluck('name')->implode(', ').'.');
                        }
                    }),

                Select::make('position_id')
                    ->label('Rank')
                    ->relationship('position', 'name')
                    ->searchable()
                    ->preload(),

                Select::make('department_id')
                    ->label('Department')
                    ->relationship('department', 'name')
                    ->searchable()
                    ->preload(),

                Toggle::make('see_all')
                    ->label('Sees the whole company')
                    ->helperText('Root units only. A child unit always stays inside its subtree.')
                    ->rule(fn (Get $get): Closure => function (string $attribute, mixed $value, Closure $fail) use ($get): void {
                        if ($value && filled($get('parent_id'))) {
                            $fail('Only a root unit can see the whole company.');
                        }
                    }),

                Toggle::make('is_active')
                    ->label('Active')
                    ->default(true),

                TextInput::make('sort')
                    ->label('Sort order')
                    ->numeric()
                    ->default(0),
            ]);
    }
}

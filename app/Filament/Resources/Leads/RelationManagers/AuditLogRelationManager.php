<?php

namespace App\Filament\Resources\Leads\RelationManagers;

use Carbon\Carbon;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Support\Number;
use Spatie\Activitylog\Models\Activity;
use Throwable;

class AuditLogRelationManager extends RelationManager
{
    private const TRACKED_FIELDS = [
        'estimated_revenue' => 'Expected Revenue',
        'expected_closing_date' => 'Estimated Finish',
    ];

    protected static string $relationship = 'activitiesAsSubject';

    public function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('description')
                    ->label('Change')
                    ->wrap(),

                TextColumn::make('changes')
                    ->label('Field Changes')
                    ->state(fn (Activity $record): string => $this->formatChanges($record))
                    ->wrap(),
                TextColumn::make('event')
                    ->badge()
                    ->color(fn (string $state): string => match ($state) {
                        'created' => 'success',
                        'deleted' => 'danger',
                        default => 'info',
                    }),
                TextColumn::make('causer.name')
                    ->label('By')
                    ->placeholder('—'),
                TextColumn::make('created_at')
                    ->label('When')
                    ->dateTime('Y-m-d H:i:s')
                    ->sortable(),
            ])
            ->paginated(false)
            ->defaultSort('created_at', 'desc');
    }

    private function formatChanges(Activity $activity): string
    {
        $changes = $activity->attribute_changes?->toArray() ?? [];
        $old = $changes['old'] ?? $activity->getProperty('old', []);
        $new = $changes['attributes'] ?? $activity->getProperty('attributes', []);

        if (! is_array($old) || ! is_array($new)) {
            return '—';
        }

        $lines = [];

        foreach (self::TRACKED_FIELDS as $field => $label) {
            if (! array_key_exists($field, $old) && ! array_key_exists($field, $new)) {
                continue;
            }

            $before = $this->formatTrackedValue($field, $old[$field] ?? null);
            $after = $this->formatTrackedValue($field, $new[$field] ?? null);

            $lines[] = "{$label}: {$before} → {$after}";
        }

        return $lines === [] ? '—' : implode("\n", $lines);
    }

    private function formatTrackedValue(string $field, mixed $value): string
    {
        if ($value === null || $value === '') {
            return '—';
        }

        if ($field === 'estimated_revenue') {
            return Number::currency((float) $value, 'IDR');
        }

        if ($field === 'expected_closing_date') {
            try {
                return strtoupper(Carbon::parse($value)->translatedFormat('d M Y'));
            } catch (Throwable) {
                return (string) $value;
            }
        }

        return (string) $value;
    }
}

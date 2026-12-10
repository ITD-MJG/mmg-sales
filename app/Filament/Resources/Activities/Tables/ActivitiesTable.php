<?php

namespace App\Filament\Resources\Activities\Tables;

use App\Enums\Role;
use App\Filament\Resources\Leads\LeadResource;
use App\Filament\Traits\HasVisibilityScope;
use App\Jobs\ExportActivitiesWorkbookJob;
use App\Models\Activity;
use App\Models\ActivityComment;
use App\Models\User;
use Carbon\Carbon;
use Filament\Actions\Action;
use Filament\Actions\BulkAction;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Grouping\Group;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class ActivitiesTable
{
    use HasVisibilityScope;

    /**
     * Records the index page lists, and therefore the set Prev/Next steps
     * through. Both callers share this so navigation cannot drift from the list.
     */
    public static function listVisibilityQuery(Builder $query): Builder
    {
        $user = auth()->user();

        if (! $user) {
            return $query;
        }

        // Global viewers are never narrowed, not even by the Marketing rule
        // below: their tab set opens on an unfiltered "All Activities".
        if ($user->hasGlobalVisibility()) {
            return $query;
        }

        if ($user->department?->name === 'Marketing') {
            return $query->whereHas('lead');
        }

        // Grouped so the visibility predicate stays one unit: callers append
        // their own `where` (ordering, navigation), and an ungrouped orWhere
        // would let `A OR B AND extra` narrow to `A OR (B AND extra)`.
        return $query->where(function (Builder $query) use ($user): void {
            // Apply base visibility scope (user_id-based filtering)
            self::applyVisibilityScope($query, 'user_id');

            $query->orWhereHas('attendees', fn (Builder $attendees): Builder => $attendees->whereKey($user->id));

            $visibleOwnerIds = array_merge([$user->id], $user->subordinateUserIds());
            if ($user->hasAnyRole(Role::names(Role::territoryScoped())) && $user->territory_id) {
                $visibleOwnerIds = User::active()->where('territory_id', $user->territory_id)->pluck('id')->all();
            }
            $leadIds = DB::table('leads')->whereIn('created_by', $visibleOwnerIds)->pluck('id');

            if ($leadIds->isNotEmpty()) {
                $query->orWhereIn('lead_id', $leadIds->unique()->all());
            }
        });
    }

    public static function configure(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(function (Builder $query) {
                self::listVisibilityQuery($query);

                $query->with('attendees:id,name');

                return $query;
            })
            ->defaultSort('performed_at', 'desc')
            // One header per day, drawn as a date separator between the rows.
            // Not offered in the grouping dropdown: the separator is part of
            // the list's shape, not a user preference.
            //
            // The separator title is written by hand rather than left to `->date()`:
            // a date group re-parses the title as a date and formats it with the
            // table's default format, which ignores `getTitleFromRecordUsing()` and
            // cannot be uppercased. `whereDate` in `scopeQueryByKeyUsing()` keeps
            // the day bucketing the `date()` flag would have done.
            ->defaultGroup(
                Group::make('performed_at')
                    ->label('Date')
                    ->titlePrefixedWithLabel(false)
                    ->getKeyFromRecordUsing(fn (Activity $record): string => $record->performed_at->toDateString())
                    ->getTitleFromRecordUsing(fn (Activity $record): string => strtoupper($record->performed_at->translatedFormat('d M Y')))
                    ->scopeQueryByKeyUsing(fn (Builder $query, string $key): Builder => $query->whereDate('activities.performed_at', $key))
                    ->orderQueryUsing(function (Builder $query): Builder {
                        // Group ordering is applied before the table's own sort and
                        // would win, pinning the list to one direction and breaking
                        // the Date column's sortable header. Let the sort order.
                        return $query;
                    }),
            )
            ->columns([
                TextColumn::make('activity_code')
                    ->label('Activity Code')
                    ->searchable()
                    ->sortable(),

                TextColumn::make('lead.lead_code')
                    ->label('Lead Code')
                    ->searchable()
                    ->sortable()
                    ->url(fn (Activity $record): ?string => $record->lead
                        ? LeadResource::getUrl('view', ['record' => $record->lead])
                        : null)
                    ->openUrlInNewTab(),

                TextColumn::make('performed_at')
                    ->label('Date')
                    ->date('d M Y')
                    ->formatStateUsing(fn ($state) => strtoupper(Carbon::parse($state)->translatedFormat('d M Y')))
                    ->sortable(),

                TextColumn::make('customer.name')
                    ->label('Customer')
                    ->searchable()
                    ->sortable(),

                TextColumn::make('subject')
                    ->label('Subject')
                    ->searchable(),

                TextColumn::make('type')
                    ->badge()
                    ->formatStateUsing(fn (string $state): string => ucfirst($state))
                    ->color(fn ($state) => match ($state) {
                        'Online Meeting', 'In-person Meeting' => 'success',
                        'Call', 'Messaging' => 'info',
                        'Demo', 'Presentation' => 'warning',
                        default => 'gray',
                    })
                    ->sortable(),

                TextColumn::make('lead.creator.name')
                    ->label('Lead Creator')
                    ->searchable()
                    ->sortable(),

                TextColumn::make('user.name')
                    ->label('Sales Rep')
                    ->searchable()
                    ->sortable(),

                TextColumn::make('attendees')
                    ->label('Assigned To')
                    ->state(fn (Activity $record): ?string => $record->attendees->first()?->name)
                    ->searchable(query: fn (Builder $query, string $search): Builder => $query->whereHas('attendees', fn (Builder $attendees): Builder => $attendees->where('users.name', 'like', "%{$search}%")))
                    ->formatStateUsing(fn (?string $state, Activity $record): ?string => $state === null ? null : $state.($record->attendees->count() > 1 ? ' + '.($record->attendees->count() - 1) : ''))
                    ->tooltip(fn (Activity $record): ?string => $record->attendees->count() > 1 ? $record->attendees->skip(1)->pluck('name')->implode(', ') : null)
                    ->placeholder('Unassigned')
                    ->toggleable(),

                TextColumn::make('outcome')
                    ->label('Status')
                    ->badge()
                    ->color(fn ($state): string => match ($state) {
                        'Interested' => 'success',
                        'Not Interested' => 'danger',
                        'No Answer' => 'warning',
                        'Need more info' => 'info',
                        default => 'gray',
                    }),

                // The search query is attached to the count column because
                // `comments_count` is a subquery alias with no real column to
                // LIKE against; without it Filament would search a column that
                // does not exist. An activity can carry several comments by
                // several authors, so matching is `whereHas` rather than an
                // equality on a single author.
                TextColumn::make('comments_count')
                    ->label('Comments')
                    ->counts('comments')
                    ->badge()
                    ->color('info')
                    ->sortable()
                    ->searchable(query: fn (Builder $query, string $search): Builder => $query->whereHas(
                        'comments.user',
                        fn (Builder $users): Builder => $users->where('name', 'like', "%{$search}%"),
                    )),
            ])
            ->filters([
                SelectFilter::make('outcome')
                    ->options([
                        'Interested' => 'Interested',
                        'Not Interested' => 'Not Interested',
                        'No Answer' => 'No Answer',
                        'Need more info' => 'Need more info',
                    ]),
                SelectFilter::make('customer')
                    ->label('Customer')
                    ->relationship('customer', 'name', fn ($query) => $query->orderBy('name'))
                    ->searchable()
                    ->preload(),
            ])
            ->headerActions([
                Action::make('exportExcel')
                    ->label('Export to Excel')
                    ->icon('heroicon-o-arrow-down-tray')
                    ->color('success')
                    ->action(fn ($livewire) => self::queueExport($livewire->getFilteredTableQuery()->pluck('id')->all())),
            ])
            ->recordActions([
                ViewAction::make(),
                EditAction::make()
                    ->visible(fn (Activity $record) => self::canModifyRecord($record, 'user_id')),
                Action::make('addComment')
                    ->label('Add Comment')
                    ->icon('heroicon-m-chat-bubble-left')
                    ->color('info')
                    ->form([
                        Textarea::make('comment')
                            ->label('Comment')
                            ->required()
                            ->rows(3)
                            ->maxLength(5000),
                    ])
                    ->action(function (Activity $record, array $data): void {
                        $record->comments()->create([
                            'user_id' => auth()->id(),
                            'comment' => $data['comment'],
                        ]);
                    })
                    ->visible(fn (Activity $record) => auth()->user()?->can('createForActivity', [ActivityComment::class, $record])),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    BulkAction::make('bulkExportExcel')
                        ->label('Bulk Export to Excel')
                        ->icon('heroicon-o-arrow-down-tray')
                        ->color('success')
                        ->action(fn (Collection $records) => self::queueExport($records->modelKeys())),
                    DeleteBulkAction::make()
                        ->visible(fn () => auth()->user()?->hasRole('Super Admin')),
                ]),
            ]);
    }

    protected static function queueExport(array $ids): void
    {
        if ($ids === []) {
            Notification::make()->title('No activities to export')->warning()->send();

            return;
        }

        $fileName = 'activities-export-'.now()->format('Y-m-d_His').'-'.Str::random(6).'.xlsx';

        ExportActivitiesWorkbookJob::dispatch($ids, Auth::id(), $fileName);

        Notification::make()
            ->title('Export queued')
            ->body('We will notify you with a download link when the workbook is ready.')
            ->success()
            ->send();
    }
}

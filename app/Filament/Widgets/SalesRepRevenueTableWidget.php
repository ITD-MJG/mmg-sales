<?php

namespace App\Filament\Widgets;

use App\Filament\Traits\HasVisibilityScope;
use App\Models\User;
use App\Services\DashboardMetricsService;
use Filament\Tables;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget;
use Illuminate\Database\Eloquent\Model;

/**
 * Revenue per rep against the target rows held for them, over the same twelve
 * months the dashboard charts cover.
 *
 * Reps with a target but no revenue are listed too: an empty row is the finding,
 * and a leaderboard built only from orders cannot show it. Each concrete widget
 * ranks and measures one figure (PO or invoice) so the two tables stay apart.
 */
abstract class SalesRepRevenueTableWidget extends TableWidget
{
    use HasVisibilityScope;

    protected int|string|array $columnSpan = 2;

    /** Row key holding the figure this table ranks by. */
    abstract protected function measureKey(): string;

    /** Column label for that figure. */
    abstract protected function measureLabel(): string;

    public function getTableRecordKey(Model|array $record): string
    {
        return (string) (is_array($record) ? $record['user_id'] : $record->user_id);
    }

    public function table(Table $table): Table
    {
        return $table
            ->records(fn (): array => $this->rows())
            ->columns([
                Tables\Columns\TextColumn::make('name')
                    ->label('Sales Rep')
                    ->weight('bold'),

                Tables\Columns\TextColumn::make($this->measureKey())
                    ->label($this->measureLabel())
                    ->money('IDR')
                    ->alignRight(),

                Tables\Columns\TextColumn::make('orders')
                    ->label('Orders')
                    ->alignRight(),

                Tables\Columns\TextColumn::make('target')
                    ->label('Target')
                    ->money('IDR')
                    ->alignRight(),

                Tables\Columns\TextColumn::make('achievement')
                    ->label('Achieved')
                    ->badge()
                    ->formatStateUsing(fn (?float $state): string => $state === null ? '—' : number_format($state, 1).'%')
                    ->color(fn (?float $state): string => match (true) {
                        $state === null => 'gray',
                        $state >= 100 => 'success',
                        $state >= 75 => 'warning',
                        default => 'danger',
                    })
                    ->alignRight(),
            ])
            ->paginated([5, 10])
            ->defaultPaginationPageOption(5);
    }

    /**
     * @return list<array{user_id: int, name: string, po: float, invoice: float, orders: int, target: float, achievement: float|null}>
     */
    protected function rows(): array
    {
        $metrics = app(DashboardMetricsService::class);
        $months = $metrics->recentMonths();
        $visible = self::dashboardUserIds();

        $revenue = $metrics->revenueByRep($months[0], now()->endOfMonth(), $visible)->keyBy('user_id');
        $targets = $metrics->targetTotalsByUser($months, $visible);

        $userIds = $revenue->keys()->merge($targets->keys())->unique()->values();
        $names = User::query()->whereIn('id', $userIds)->pluck('name', 'id');
        $measure = $this->measureKey();

        return $userIds
            ->map(function (int $id) use ($revenue, $targets, $names, $measure): array {
                $po = (float) ($revenue[$id]['po'] ?? 0);
                $invoice = (float) ($revenue[$id]['invoice'] ?? 0);
                $target = (float) ($targets[$id] ?? 0);
                $figure = $measure === 'invoice' ? $invoice : $po;

                return [
                    'user_id' => $id,
                    'name' => (string) ($names[$id] ?? 'User #'.$id),
                    'po' => $po,
                    'invoice' => $invoice,
                    'orders' => (int) ($revenue[$id]['orders'] ?? 0),
                    'target' => $target,
                    'achievement' => $target > 0 ? ($figure / $target) * 100 : null,
                ];
            })
            ->sortByDesc($measure)
            ->values()
            ->all();
    }
}

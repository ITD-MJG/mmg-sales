<?php

namespace App\Filament\Resources\Orders\Tables;

use App\Enums\Role as RoleEnum;
use App\Filament\Actions\UpdateDeliveryAction;
use App\Filament\Actions\UpdatePaymentAction;
use App\Filament\Traits\HasVisibilityScope;
use App\Models\Customer;
use App\Models\Department;
use App\Models\Order;
use App\Models\OrgUnit;
use App\Models\Principal;
use App\Models\Territory;
use App\Models\User;
use App\Services\OrgScopeService;
use Carbon\Carbon;
use Filament\Actions\Action;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Tables\Columns\Summarizers\Sum;
use Filament\Tables\Columns\Summarizers\Summarizer;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;

class OrdersTable
{
    use HasVisibilityScope;

    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('order_number')
                    ->label('Order #')
                    ->searchable()
                    ->sortable()
                    ->weight('bold'),

                TextColumn::make('order_date')
                    ->label('Date')
                    ->date('d M Y')
                    ->formatStateUsing(fn ($state) => strtoupper(Carbon::parse($state)->translatedFormat('d M Y')))
                    ->sortable(),

                TextColumn::make('customer.name')
                    ->label('End Customer')
                    ->searchable()
                    ->sortable()
                    ->limit(25)
                    ->tooltip(fn ($state) => $state),

                TextColumn::make('total_amount')
                    ->label('Net Sales')
                    ->money('IDR')
                    ->sortable()
                    ->summarize(Sum::make()->label('Total')->money('IDR')),
                TextColumn::make('paid_amount')
                    ->label('Paid')
                    ->state(fn (Order $record): float => $record->paidAmount())
                    ->money('IDR')
                    // The summary query wraps the filtered orders as `orders`, which
                    // is what paidAmountSubquery() expects.
                    ->summarize(Summarizer::make('paid')
                        ->label('Total')
                        ->money('IDR')
                        ->using(fn (QueryBuilder $query): float => (float) $query
                            ->selectRaw('COALESCE(SUM('.Order::paidAmountSubquery().'), 0) as paid')
                            ->value('paid'))),
                TextColumn::make('order_items_sum_quantity')
                    ->label('Total Product')
                    ->sum('orderItems', 'quantity')
                    ->badge()
                    ->color('gray')
                    ->tooltip('Total ordered product quantity. Click to view products.')
                    ->action(self::productListAction()),

                TextColumn::make('sales.name')
                    ->label('Sales')
                    ->searchable()
                    ->sortable()
                    ->default('-'),

                TextColumn::make('latestDeliveryStatus.status_label')
                    ->label('Delivery Status')
                    ->badge()
                    ->default('Pending')
                    ->color(fn (?string $state): string => match ($state) {
                        'Delivered' => 'success',
                        'Shipped' => 'primary',
                        'In Transit' => 'info',
                        default => 'gray',
                    }),

                TextColumn::make('latestPaymentStatus.status')
                    ->label('Payment Status')
                    ->badge()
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
                    }),

                // Metadata & Toggleable columns
                TextColumn::make('tahun')
                    ->label('Year')
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),

                TextColumn::make('bulan')
                    ->label('Month')
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),

                TextColumn::make('principal.name')
                    ->label('Principal')
                    ->toggleable(isToggledHiddenByDefault: true),

                TextColumn::make('distributor.name')
                    ->label('Distributor')
                    ->toggleable(isToggledHiddenByDefault: true),

                TextColumn::make('sales_type_id')
                    ->label('Sales Type')
                    ->toggleable(isToggledHiddenByDefault: true),

                // Sales Hierarchy (Hidden by default)
                TextColumn::make('headPosition.name')
                    ->label('Head')
                    ->toggleable(isToggledHiddenByDefault: true),

                TextColumn::make('pmJpmPePosition.name')
                    ->label('PM/JPM/PE')
                    ->toggleable(isToggledHiddenByDefault: true),

                TextColumn::make('rsmAsmPosition.name')
                    ->label('RSM/ASM')
                    ->toggleable(isToggledHiddenByDefault: true),

                TextColumn::make('spvPosition.name')
                    ->label('Supervisor')
                    ->toggleable(isToggledHiddenByDefault: true),

                TextColumn::make('srPosition.name')
                    ->label('SR')
                    ->toggleable(isToggledHiddenByDefault: true),

                TextColumn::make('creator.name')
                    ->label('Created By')
                    ->toggleable(isToggledHiddenByDefault: true),

                TextColumn::make('created_at')
                    ->dateTime()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            // latestDeliveryStatus is a relation, so it can be eager loaded;
            // resolving it per row would cost one query per order.
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->with('latestDeliveryStatus'))
            ->defaultSort('order_date', 'desc')
            ->filters([
                SelectFilter::make('order_month')
                    ->label('Month')
                    ->options(fn (): array => self::monthOptions())
                    ->query(fn (Builder $query, array $data): Builder => filled($data['value'] ?? null)
                        ? $query->whereYear('order_date', (int) substr($data['value'], 0, 4))
                            ->whereMonth('order_date', (int) substr($data['value'], 5, 2))
                        : $query),

                SelectFilter::make('payment_status')
                    ->label('Payment Status')
                    ->multiple()
                    ->options([
                        'full' => 'Paid',
                        'partial' => 'Partial',
                        'pending' => 'Pending',
                    ])
                    ->query(fn (Builder $query, array $data): Builder => self::wherePaymentStatusIn($query, $data['values'] ?? [])),

                SelectFilter::make('delivery_status')
                    ->label('Delivery Status')
                    ->multiple()
                    ->options([
                        'delivered' => 'Delivered',
                        'shipped' => 'Shipped',
                        'in_transit' => 'In Transit',
                        'pending' => 'Pending',
                    ])
                    ->query(fn (Builder $query, array $data): Builder => self::whereDeliveryStatusIn($query, $data['values'] ?? [])),
                SelectFilter::make('order_year')
                    ->label('Year')
                    ->options(fn (): array => self::yearOptions())
                    ->query(fn (Builder $query, array $data): Builder => filled($data['value'] ?? null)
                        ? $query->whereYear('order_date', (int) $data['value'])
                        : $query),

                SelectFilter::make('sales_id')
                    ->label('Sales Rep')
                    ->searchable()
                    ->options(fn (): array => ['unassigned' => 'Unassigned'] + User::query()->orderBy('name')->pluck('name', 'id')->all())
                    ->query(fn (Builder $query, array $data): Builder => filled($data['value'] ?? null)
                        ? ($data['value'] === 'unassigned'
                            ? self::unassignedSalesRep($query)
                            : $query->where('orders.sales_id', $data['value']))
                        : $query),

                SelectFilter::make('territory_id')
                    ->label('Territory')
                    ->searchable()
                    ->options(fn (): array => ['unassigned' => 'Unassigned'] + Territory::query()->orderBy('name')->pluck('name', 'id')->all())
                    ->query(fn (Builder $query, array $data): Builder => filled($data['value'] ?? null)
                        ? ($data['value'] === 'unassigned'
                            ? self::unassignedTerritory($query)
                            : $query->whereIn('orders.sales_id', OrgScopeService::userIdsInTerritory((int) $data['value'])))
                        : $query),

                SelectFilter::make('sales_supervisor_id')
                    ->label('Sales Supervisor')
                    ->searchable()
                    ->options(fn (): array => ['unassigned' => 'Unassigned'] + User::query()
                        ->whereHas('roles', fn (Builder $roles): Builder => $roles->whereIn('name', [
                            RoleEnum::SalesSupervisorClinicalDiagnostic->value,
                            RoleEnum::SalesSupervisorLifeScience->value,
                        ]))
                        ->orderBy('name')
                        ->pluck('name', 'id')
                        ->all())
                    ->query(fn (Builder $query, array $data): Builder => filled($data['value'] ?? null)
                        ? ($data['value'] === 'unassigned'
                            ? self::unassignedSalesSupervisor($query)
                            : $query->whereHas('sales.orgUnit', fn (Builder $unit): Builder => $unit->where('leader_user_id', $data['value'])))
                        : $query),

                SelectFilter::make('customer_id')
                    ->label('Customer')
                    ->searchable()
                    ->options(fn (): array => ['unassigned' => 'Unassigned'] + Customer::query()->orderBy('name')->pluck('name', 'id')->all())
                    ->query(fn (Builder $query, array $data): Builder => filled($data['value'] ?? null)
                        ? ($data['value'] === 'unassigned'
                            ? self::unassignedCustomer($query)
                            : $query->where('orders.end_customer_id', $data['value']))
                        : $query),

                SelectFilter::make('principal_id')
                    ->label('Principal')
                    ->searchable()
                    ->options(fn (): array => ['unassigned' => 'Unassigned'] + Principal::query()->orderBy('name')->pluck('name', 'id')->all())
                    ->query(fn (Builder $query, array $data): Builder => filled($data['value'] ?? null)
                        ? ($data['value'] === 'unassigned'
                            ? self::unassignedPrincipal($query)
                            : $query->where(fn (Builder $order): Builder => $order
                                ->where('orders.principal_id', $data['value'])
                                ->orWhereHas('orderItems', fn (Builder $item): Builder => $item->where('order_items.principal_id', $data['value']))))
                        : $query),

                SelectFilter::make('marketing_id')
                    ->label('Marketing')
                    ->searchable()
                    ->options(fn (): array => ['unassigned' => 'Unassigned'] + User::query()
                        ->whereIn('id', Principal::query()->join('principal_user', 'principal_user.principal_id', '=', 'principals.id')->select('principal_user.user_id'))
                        ->orderBy('name')
                        ->pluck('name', 'id')
                        ->all())
                    ->query(fn (Builder $query, array $data): Builder => filled($data['value'] ?? null)
                        ? ($data['value'] === 'unassigned'
                            ? self::unassignedMarketing($query)
                            : $query->where(fn (Builder $order): Builder => $order
                                ->whereHas('principal.marketingUsers', fn (Builder $user): Builder => $user->where('users.id', $data['value']))
                                ->orWhereHas('orderItems.principal.marketingUsers', fn (Builder $user): Builder => $user->where('users.id', $data['value']))))
                        : $query),
            ])
            ->recordActions([
                ViewAction::make(),
                EditAction::make()
                    ->visible(fn (Order $record) => auth()->user()?->hasRole('Logistics Staff') || self::canModifyRecord($record, 'created_by')),
                UpdateDeliveryAction::make(),
                UpdatePaymentAction::make(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make()
                        ->visible(fn () => auth()->user()?->hasRole('Super Admin')),
                ]),
            ]);
    }

    public static function productListAction(): Action
    {
        return Action::make('productList')
            ->label('')
            ->modalHeading('Products')
            ->modalContent(fn (Order $record) => view('filament.orders.product-list', [
                'items' => $record->orderItems()->with(['item.principal', 'principal'])->get(),
            ]))
            ->modalSubmitAction(false)
            ->modalCancelActionLabel('Close');
    }

    /**
     * @return array<string, string>
     */
    private static function monthOptions(): array
    {
        return Order::query()
            ->whereNotNull('tahun')
            ->whereNotNull('bulan')
            ->select('tahun', 'bulan')
            ->distinct()
            ->orderByDesc('tahun')
            ->orderByDesc('bulan')
            ->get()
            ->mapWithKeys(fn (Order $order): array => [
                sprintf('%04d-%02d', $order->tahun, $order->bulan) => Carbon::create($order->tahun, $order->bulan, 1)->translatedFormat('F Y'),
            ])
            ->all();
    }

    /**
     * @return array<int, string>
     */
    private static function yearOptions(): array
    {
        return Order::query()
            ->whereNotNull('tahun')
            ->select('tahun')
            ->distinct()
            ->orderByDesc('tahun')
            ->pluck('tahun')
            ->mapWithKeys(fn (int $year): array => [$year => (string) $year])
            ->all();
    }

    /**
     * @param  list<string>  $statuses
     */
    private static function wherePaymentStatusIn(Builder $query, array $statuses): Builder
    {
        if ($statuses === []) {
            return $query;
        }

        return $query->where(function (Builder $outer) use ($statuses): void {
            foreach ($statuses as $status) {
                if ($status === 'pending') {
                    $outer->orWhere(fn (Builder $pending): Builder => $pending
                        ->whereDoesntHave('latestPaymentStatusRow')
                        ->orWhereHas('latestPaymentStatusRow', fn (Builder $latest): Builder => $latest->where('status', 'pending')));

                    continue;
                }

                $outer->orWhereHas('latestPaymentStatusRow', fn (Builder $latest): Builder => $latest->where('status', $status));
            }
        });
    }

    /**
     * @param  list<string>  $statuses
     */
    private static function whereDeliveryStatusIn(Builder $query, array $statuses): Builder
    {
        if ($statuses === []) {
            return $query;
        }

        return $query->where(function (Builder $outer) use ($statuses): void {
            foreach ($statuses as $status) {
                $outer->orWhere(match ($status) {
                    'delivered' => fn (Builder $q): Builder => $q->whereHas('latestDeliveryStatus', fn (Builder $latest): Builder => $latest->whereNotNull('delivered_date')),
                    'shipped' => fn (Builder $q): Builder => $q->whereHas('latestDeliveryStatus', fn (Builder $latest): Builder => $latest->whereNotNull('shipped_date')->whereNull('delivered_date')),
                    'in_transit' => fn (Builder $q): Builder => $q->whereHas('latestDeliveryStatus', fn (Builder $latest): Builder => $latest->whereNotNull('carrier')->whereNull('shipped_date')->whereNull('delivered_date')),
                    default => fn (Builder $q): Builder => $q
                        ->whereDoesntHave('latestDeliveryStatus')
                        ->orWhereHas('latestDeliveryStatus', fn (Builder $latest): Builder => $latest
                            ->whereNull('carrier')
                            ->whereNull('shipped_date')
                            ->whereNull('delivered_date')),
                });
            }
        });
    }

    private static function unassignedTerritory(Builder $query): Builder
    {
        $untaggedUnits = array_keys(array_filter(
            OrgUnit::effectiveTerritoryMap(),
            fn (array $territoryIds): bool => $territoryIds === [],
        ));

        $userIds = User::query()
            ->whereNull('org_unit_id')
            ->orWhereIn('org_unit_id', $untaggedUnits)
            ->pluck('id')
            ->all();

        return $query->where(fn (Builder $order): Builder => $order
            ->whereNull('orders.sales_id')
            ->orWhereIn('orders.sales_id', $userIds));
    }

    private static function unassignedSalesRep(Builder $query): Builder
    {
        return $query->whereNull('orders.sales_id');
    }

    private static function unassignedSalesSupervisor(Builder $query): Builder
    {
        return $query->where(fn (Builder $order): Builder => $order
            ->whereNull('orders.sales_id')
            ->orWhereDoesntHave('sales', function (Builder $sales): void {
                $sales->where(fn (Builder $candidate): Builder => $candidate
                    ->where(fn (Builder $supervisor): Builder => self::whereSalesSupervisor($supervisor))
                    ->orWhereHas('orgUnit.leader', fn (Builder $leader): Builder => self::whereSalesSupervisor($leader)));
            }));
    }

    private static function whereSalesSupervisor(Builder $query): Builder
    {
        return $query
            ->whereHas('department', fn (Builder $department): Builder => $department->where('name', Department::SALES))
            ->whereHas('roles', fn (Builder $roles): Builder => $roles->whereIn('name', [
                RoleEnum::SalesSupervisorClinicalDiagnostic->value,
                RoleEnum::SalesSupervisorLifeScience->value,
            ]));
    }

    private static function unassignedCustomer(Builder $query): Builder
    {
        return $query->where(fn (Builder $order): Builder => $order
            ->whereNull('orders.end_customer_id')
            ->orWhereIn('orders.end_customer_id', [0, '']));
    }

    private static function unassignedPrincipal(Builder $query): Builder
    {
        return $query
            ->whereNull('orders.principal_id')
            ->whereDoesntHave('orderItems', fn (Builder $item): Builder => $item->whereNotNull('order_items.principal_id'));
    }

    private static function unassignedMarketing(Builder $query): Builder
    {
        return $query->where(fn (Builder $order): Builder => $order
            ->where(fn (Builder $header): Builder => $header
                ->whereNull('orders.principal_id')
                ->orWhereRaw('NOT EXISTS (SELECT 1 FROM principal_user pu WHERE pu.principal_id = orders.principal_id)'))
            ->where(fn (Builder $items): Builder => $items
                ->whereDoesntHave('orderItems')
                ->orWhereDoesntHave('orderItems', fn (Builder $item): Builder => $item->whereHas('principal.marketingUsers'))));
    }
}

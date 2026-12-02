@php
    $groups = $this->getBreakdown();
    $invoices = $this->getInvoices();
    $max = $groups === [] ? 1 : max(1, ...array_column($groups, 'value'));
    $groupedTotal = max(1, array_sum(array_column($groups, 'value')));
    $format = fn ($value) => 'Rp '.number_format((float) $value, 0, ',', '.');
    $scope = $this->getDashboardLabel();
    $columnClass = 'py-2 pr-3 align-middle';
    $numberClass = 'py-2 px-3 text-right align-middle whitespace-nowrap tabular-nums';
@endphp

<x-filament-widgets::widget>
    <x-filament::section>
        <x-slot name="heading">
            <div class="flex items-center gap-2">
                <x-filament::icon icon="heroicon-o-document-currency-dollar" class="h-5 w-5 text-gray-400 dark:text-gray-500" />

                <span>Sales Revenue (By Invoice)</span>
            </div>
        </x-slot>

        <x-slot name="description">
            <div class="flex flex-wrap items-center gap-x-2 gap-y-1">
                <span>{{ number_format($invoices['count']) }} invoices</span>

                <span aria-hidden="true">&middot;</span>

                <span class="tabular-nums">{{ $format($invoices['total']) }}</span>
            </div>
        </x-slot>

        <div class="mb-4 flex flex-wrap items-end gap-3">
            <div class="flex flex-col gap-1">
                <label for="sales-revenue-dimension" class="text-xs font-medium text-gray-500 dark:text-gray-400">Group by</label>

                <x-filament::input.wrapper>
                    <x-filament::input.select id="sales-revenue-dimension" wire:model.live="dimension">
                        @foreach ($this->getDimensionOptions() as $value => $label)
                            <option value="{{ $value }}">{{ $label }}</option>
                        @endforeach
                    </x-filament::input.select>
                </x-filament::input.wrapper>
            </div>

            <div class="flex flex-col gap-1">
                <label for="sales-revenue-metric" class="text-xs font-medium text-gray-500 dark:text-gray-400">Value</label>

                <x-filament::input.wrapper>
                    <x-filament::input.select id="sales-revenue-metric" wire:model.live="metric">
                        @foreach ($this->getMetricOptions() as $value => $label)
                            <option value="{{ $value }}">{{ $label }}</option>
                        @endforeach
                    </x-filament::input.select>
                </x-filament::input.wrapper>
            </div>

            @if ($selectedKey !== null)
                <x-filament::button
                    color="gray"
                    size="sm"
                    icon="heroicon-m-x-mark"
                    wire:click="clearSelection"
                    class="ms-auto"
                >
                    Clear filter
                </x-filament::button>
            @endif
        </div>

        <div class="space-y-1">
            @forelse ($groups as $group)
                @php
                    $isSelected = $selectedKey === $group['key'];
                    $share = $groupedTotal > 0 ? ($group['value'] / $groupedTotal) * 100 : 0;
                @endphp

                <button
                    type="button"
                    wire:key="group-{{ $dimension }}-{{ $group['key'] }}"
                    wire:click="selectGroup('{{ $group['key'] }}')"
                    aria-pressed="{{ $isSelected ? 'true' : 'false' }}"
                    @class([
                        'block w-full rounded-lg px-3 py-2 text-left transition focus-visible:ring-2 focus-visible:ring-primary-500 focus-visible:outline-hidden',
                        'bg-primary-50 ring-1 ring-primary-500 dark:bg-primary-500/10 dark:ring-primary-400' => $isSelected,
                        'hover:bg-gray-50 dark:hover:bg-white/5' => ! $isSelected,
                    ])
                >
                    <div class="flex items-baseline gap-3 text-sm">
                        <span class="min-w-0 flex-1 truncate font-medium text-gray-900 dark:text-white">
                            {{ $group['label'] }}
                        </span>

                        <span class="shrink-0 font-medium tabular-nums text-gray-900 dark:text-white">
                            {{ $format($group['value']) }}
                        </span>

                        <span class="w-12 shrink-0 text-right text-xs tabular-nums text-gray-500 dark:text-gray-400">
                            {{ number_format($share, 1) }}%
                        </span>
                    </div>

                    <div class="mt-2 h-1.5 overflow-hidden rounded-full bg-gray-100 dark:bg-white/10">
                        <div
                            class="h-full rounded-full bg-primary-500 dark:bg-primary-400"
                            style="width: {{ max(1.5, min(100, ($group['value'] / $max) * 100)) }}%"
                        ></div>
                    </div>
                </button>
            @empty
                <p class="rounded-lg border border-dashed border-gray-300 py-6 text-center text-sm text-gray-500 dark:border-white/10 dark:text-gray-400">
                    No paid invoices in this period.
                </p>
            @endforelse
        </div>

        <div class="mt-6 flex flex-wrap items-center justify-between gap-2">
            <div class="flex items-center gap-2">
                <h3 class="text-sm font-semibold text-gray-900 dark:text-white">Invoices</h3>

                <x-filament::badge :color="$selectedKey === null ? 'gray' : 'primary'" size="sm">
                    {{ $scope }}
                </x-filament::badge>
            </div>

            <span class="text-xs text-gray-500 dark:text-gray-400">Showing {{ count($invoices['rows']) }} of {{ number_format($invoices['count']) }}</span>
        </div>

        <div class="mt-2 overflow-x-auto">
            <table class="w-full min-w-max text-left text-sm">
                <thead class="text-gray-500 dark:text-gray-400">
                    <tr class="text-[0.7rem] font-medium uppercase tracking-wide">
                        <th scope="colgroup" colspan="4" class="py-1 pr-3">Order</th>
                        <th scope="colgroup" colspan="4" class="py-1 px-3">Amounts</th>
                        <th scope="colgroup" colspan="5" class="py-1 pl-4">Attribution</th>
                    </tr>

                    <tr class="border-b border-gray-200 text-xs uppercase dark:border-white/10">
                        <th scope="col" class="py-2 pr-3 whitespace-nowrap">Invoice #</th>
                        <th scope="col" class="py-2 pr-3 whitespace-nowrap">Order Date</th>
                        <th scope="col" class="py-2 pr-3 whitespace-nowrap">Payment Date</th>
                        <th scope="col" class="py-2 pr-3">Customer</th>
                        <th scope="col" class="py-2 px-3 text-right whitespace-nowrap min-w-32">Total</th>
                        <th scope="col" class="py-2 px-3 text-right whitespace-nowrap min-w-32">Paid</th>
                        <th scope="col" class="py-2 px-3 text-right whitespace-nowrap min-w-32">Remaining</th>
                        <th scope="col" class="py-2 px-3 text-right whitespace-nowrap min-w-32">Share</th>
                        <th scope="col" class="py-2 pl-4 pr-3 whitespace-nowrap">Rep</th>
                        <th scope="col" class="py-2 pr-3 whitespace-nowrap">Supervisor</th>
                        <th scope="col" class="py-2 pr-3 whitespace-nowrap">Territory</th>
                        <th scope="col" class="py-2 pr-3">Principals</th>
                        <th scope="col" class="py-2">Marketing</th>
                    </tr>
                </thead>

                <tbody class="divide-y divide-gray-100 dark:divide-white/10">
                    @forelse ($invoices['rows'] as $row)
                        <tr wire:key="invoice-{{ $row['order_id'] }}" class="align-middle hover:bg-gray-50 dark:hover:bg-white/5">
                            <td class="{{ $columnClass }} whitespace-nowrap">
                                <a
                                    href="{{ $row['url'] }}"
                                    class="font-medium text-primary-600 hover:underline dark:text-primary-400"
                                >
                                    {{ $row['order_number'] }}
                                </a>
                            </td>
                            <td class="{{ $columnClass }} whitespace-nowrap">{{ $row['order_date'] }}</td>
                            <td class="{{ $columnClass }} whitespace-nowrap">{{ $row['payment_date'] ?? '—' }}</td>
                            <td class="{{ $columnClass }} w-56" title="{{ $row['customer'] }}">
                                <div class="line-clamp-2">{{ $row['customer'] }}</div>
                            </td>
                            <td class="{{ $numberClass }}">{{ $format($row['total']) }}</td>
                            <td class="{{ $numberClass }}">{{ $format($row['paid']) }}</td>
                            <td class="{{ $numberClass }}">
                                <x-filament::badge :color="$row['remaining'] > 0 ? 'warning' : 'success'" size="sm">
                                    {{ $format($row['remaining']) }}
                                </x-filament::badge>
                            </td>
                            <td class="{{ $numberClass }} font-semibold text-gray-900 dark:text-white">{{ $format($row['share']) }}</td>
                            <td class="{{ $columnClass }} pl-4 whitespace-nowrap">{{ $row['rep'] }}</td>
                            <td class="{{ $columnClass }} whitespace-nowrap">{{ $row['supervisor'] }}</td>
                            <td class="{{ $columnClass }} whitespace-nowrap">{{ $row['territory'] }}</td>
                            <td class="{{ $columnClass }} w-40" title="{{ $row['principals'] }}">
                                <div class="line-clamp-2">{{ $row['principals'] }}</div>
                            </td>
                            <td class="{{ $columnClass }} w-36" title="{{ $row['marketing'] }}">
                                <div class="line-clamp-2">{{ $row['marketing'] }}</div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="13" class="py-6 text-center text-sm text-gray-500 dark:text-gray-400">
                                No invoices match this filter.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </x-filament::section>
</x-filament-widgets::widget>

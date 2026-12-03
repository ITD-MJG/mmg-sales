@php($groups = $this->getGroups())

<x-filament-widgets::widget>
    <x-filament::section>
        <x-slot name="heading">
            Sales Revenue (By Invoice)
        </x-slot>

        <x-slot name="description">
            {{ $this->getSummary() }}
        </x-slot>

        <div class="space-y-5">
            <div class="flex flex-wrap items-end gap-3">
                <div class="w-full sm:w-56">
                    <label for="sales-revenue-dimension" class="mb-1 block text-xs font-medium text-gray-950 dark:text-white">
                        Group by
                    </label>

                    <x-filament::input.wrapper>
                        <x-filament::input.select id="sales-revenue-dimension" wire:model.live="dimension">
                            @foreach ($this->getDimensionOptions() as $value => $label)
                                <option value="{{ $value }}" @selected($dimension === $value)>{{ $label }}</option>
                            @endforeach
                        </x-filament::input.select>
                    </x-filament::input.wrapper>
                </div>

                <div class="w-full sm:w-52">
                    <label for="sales-revenue-metric" class="mb-1 block text-xs font-medium text-gray-950 dark:text-white">
                        Value
                    </label>

                    <x-filament::input.wrapper>
                        <x-filament::input.select id="sales-revenue-metric" wire:model.live="metric">
                            @foreach ($this->getMetricOptions() as $value => $label)
                                <option value="{{ $value }}" @selected($metric === $value)>{{ $label }}</option>
                            @endforeach
                        </x-filament::input.select>
                    </x-filament::input.wrapper>
                </div>
            </div>

            @if ($groups === [])
                <p class="py-10 text-center text-sm text-gray-500 dark:text-gray-400">
                    No invoices in this period.
                </p>
            @else
                <div class="grid grid-cols-1 gap-y-5">
                    @foreach ($groups as $group)
                        <div wire:key="sales-revenue-group-{{ $group['key'] }}">
                            @if ($group['url'])
                                <a
                                    href="{{ $group['url'] }}"
                                    wire:navigate
                                    class="group -mx-2 flex items-baseline justify-between gap-3 rounded-lg px-2 py-1 transition hover:bg-gray-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-primary-500 dark:hover:bg-white/5"
                                    title="Show the orders behind this row"
                                >
                                    <span class="truncate text-sm font-medium text-gray-700 group-hover:text-primary-600 dark:text-gray-200 dark:group-hover:text-primary-400">
                                        {{ $group['label'] }}
                                    </span>

                                    <span class="shrink-0 text-2xl font-semibold tabular-nums tracking-tight text-gray-950 dark:text-white">
                                        {{ $group['amount'] }}
                                    </span>
                                </a>
                            @else
                                <div class="flex items-baseline justify-between gap-3">
                                    <span
                                        class="truncate text-sm font-medium text-gray-700 dark:text-gray-200"
                                        title="{{ $group['label'] }}"
                                    >
                                        {{ $group['label'] }}
                                    </span>

                                    <span class="shrink-0 text-2xl font-semibold tabular-nums tracking-tight text-gray-950 dark:text-white">
                                        {{ $group['amount'] }}
                                    </span>
                                </div>
                            @endif

                            <div class="mt-2 flex items-center gap-3">
                                <div class="h-1.5 flex-1 overflow-hidden rounded-full bg-gray-100 dark:bg-white/10">
                                    <div
                                        class="h-full rounded-full bg-primary-500"
                                        style="width: {{ $group['width'] }}%"
                                    ></div>
                                </div>

                                <span class="w-14 shrink-0 text-right text-xs tabular-nums text-gray-500 dark:text-gray-400">
                                    {{ number_format($group['share'], 1) }}%
                                </span>
                            </div>
                        </div>
                    @endforeach
                </div>
            @endif
        </div>
    </x-filament::section>
</x-filament-widgets::widget>

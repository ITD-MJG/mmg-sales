@props([
    'items' => [],
    'empty' => 'No history recorded yet.',
])

<div class="space-y-3">
    @forelse ($items as $item)
        <div class="rounded-lg border border-gray-200 p-4 dark:border-white/10">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <x-filament::badge :color="$item['color']">
                    {{ $item['label'] }}
                </x-filament::badge>

                <span class="text-xs tabular-nums text-gray-500 dark:text-gray-400">
                    {{ $item['at'] }}
                </span>
            </div>

            @if (($item['lines'] ?? []) !== [])
                <dl class="mt-3 grid gap-x-6 gap-y-1 text-sm sm:grid-cols-2">
                    @foreach ($item['lines'] as $label => $value)
                        <div class="flex gap-1">
                            <dt class="text-gray-500 dark:text-gray-400">{{ $label }}:</dt>
                            <dd class="text-gray-950 dark:text-white">{{ $value }}</dd>
                        </div>
                    @endforeach
                </dl>
            @endif

            @if (filled($item['notes'] ?? null))
                <p class="mt-3 text-sm text-gray-500 dark:text-gray-400">{{ $item['notes'] }}</p>
            @endif
        </div>
    @empty
        <p class="py-6 text-center text-sm text-gray-500 dark:text-gray-400">{{ $empty }}</p>
    @endforelse
</div>

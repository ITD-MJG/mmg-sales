@php
    /**
     * Product lines of one order, shown in the Total Product column modal.
     * Inline styles keep this partial independent of an app CSS rebuild.
     *
     * @var \Illuminate\Support\Collection<int, \App\Models\OrderItem> $items
     */
    $formatter = new NumberFormatter('id_ID', NumberFormatter::CURRENCY);
    $money = fn (float $amount): string => $formatter->formatCurrency($amount, 'IDR');
@endphp
<div>
    @if ($items->isEmpty())
        <p style="padding: .75rem 0; font-size: .875rem; opacity: .7">
            No products in this order.
        </p>
    @else
        <table style="width: 100%; border-collapse: collapse; font-size: .875rem">
            <thead>
                <tr>
                    <th style="padding: .5rem .75rem; text-align: left; font-weight: 600; white-space: nowrap; border-bottom: 1px solid rgba(128, 128, 128, .35)">Product</th>
                    <th style="padding: .5rem .75rem; text-align: left; font-weight: 600; white-space: nowrap; border-bottom: 1px solid rgba(128, 128, 128, .35)">Principal</th>
                    <th style="padding: .5rem .75rem; text-align: right; font-weight: 600; white-space: nowrap; border-bottom: 1px solid rgba(128, 128, 128, .35)">Qty</th>
                    <th style="padding: .5rem .75rem; text-align: right; font-weight: 600; white-space: nowrap; border-bottom: 1px solid rgba(128, 128, 128, .35)">Unit Price</th>
                    <th style="padding: .5rem .75rem; text-align: right; font-weight: 600; white-space: nowrap; border-bottom: 1px solid rgba(128, 128, 128, .35)">Line Total</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($items as $item)
                    <tr>
                        <td style="padding: .5rem .75rem; border-bottom: 1px solid rgba(128, 128, 128, .15)">
                            {{ $item->item?->name ?? 'Unknown product' }}
                        </td>
                        <td style="padding: .5rem .75rem; border-bottom: 1px solid rgba(128, 128, 128, .15)">
                            {{ $item->principal?->name ?? $item->item?->principal?->name ?? '-' }}
                        </td>
                        <td style="padding: .5rem .75rem; text-align: right; white-space: nowrap; border-bottom: 1px solid rgba(128, 128, 128, .15)">
                            {{ number_format((int) $item->quantity) }}
                        </td>
                        <td style="padding: .5rem .75rem; text-align: right; white-space: nowrap; border-bottom: 1px solid rgba(128, 128, 128, .15)">
                            {{ $item->unit_price === null ? '-' : $money((float) $item->unit_price) }}
                        </td>
                        <td style="padding: .5rem .75rem; text-align: right; white-space: nowrap; border-bottom: 1px solid rgba(128, 128, 128, .15)">
                            {{ $item->subtotal === null ? '-' : $money((float) $item->subtotal) }}
                        </td>
                    </tr>
                @endforeach
            </tbody>
            <tfoot>
                <tr>
                    <td colspan="2" style="padding: .625rem .75rem; text-align: right; font-weight: 600; white-space: nowrap; border-top: 2px solid rgba(128, 128, 128, .35)">
                        Total
                    </td>
                    <td style="padding: .625rem .75rem; text-align: right; font-weight: 600; white-space: nowrap; border-top: 2px solid rgba(128, 128, 128, .35)">
                        {{ number_format((int) $items->sum('quantity')) }}
                    </td>
                    <td colspan="2" style="padding: .625rem .75rem; text-align: right; font-weight: 600; white-space: nowrap; border-top: 2px solid rgba(128, 128, 128, .35)">
                        {{ $money((float) $items->sum('subtotal')) }}
                    </td>
                </tr>
            </tfoot>
        </table>
    @endif
</div>

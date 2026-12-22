{{-- The document itself, the same for both companies. Params: $sale, $items (SaleService::items). --}}
@php
    $money = fn ($v) => $v ? number_format($v, floor($v) == $v ? 0 : 2, '.', ' ') : '—';
    $party = $sale->snapshot ?? [];
    $groups = collect($sale->lines)->groupBy(fn ($l) => $l['product_id'].'|'.($l['price'] ?? ''));
    $codes = fn ($item) => collect([__('Class code (MXIK)') => $item['class_code'] ?? null, __('Package code') => $item['package_code'] ?? null])->filter()->map(fn ($v, $k) => $k.': '.$v)->implode(' · ');
@endphp
<div class="card mb16">
    <div class="grid g2">
        @foreach (['seller' => __('Seller'), 'buyer' => __('Client')] as $side => $label)
            <div>
                <div class="small muted">{{ $label }}</div>
                @if ($party[$side] ?? null)
                    <div class="b"><x-logo :path="$party[$side]['logo'] ?? null" size="40" /> {{ $party[$side]['name'] ?? '—' }}</div>
                    <div class="small">{{ __('INN (STIR)') }}: <span class="mono">{{ $party[$side]['tax_id'] ?? '—' }}</span></div>
                    <div class="small">{{ $party[$side]['address'] ?? '' }}</div>
                    <div class="small">{{ $party[$side]['phone'] ?? '' }}</div>
                @else
                    <div class="b">{{ $side === 'seller' ? auth()->user()->holding->name : $sale->buyerName() }}</div>
                    @if ($side === 'buyer' && $sale->buyer_inn)<div class="small">{{ __('INN (STIR)') }}: <span class="mono">{{ $sale->buyer_inn }}</span></div>@endif
                @endif
            </div>
        @endforeach
    </div>
    <div class="kv" style="margin:14px 0 0">
        <div>{{ __('Date') }}</div><div>{{ $sale->date->format('d.m.Y') }}</div>
        <div>{{ __('Invoice number') }}</div><div>{{ $sale->invoice() }}</div>
        @if ($sale->warranty_until)<div>{{ __('Warranty until') }}</div><div>{{ $sale->warranty_until->format('d.m.Y') }}</div>@endif
        @if ($sale->comment)<div>{{ __('Comment') }}</div><div>{{ $sale->comment }}</div>@endif
        @if ($sale->sent_at && $sale->status !== 'draft')<div>{{ __('sale.sent_at') }}</div><div>{{ $sale->sent_at->format('d.m.Y H:i') }}</div>@endif
        @if ($sale->decided_at && in_array($sale->status, ['accepted', 'rejected'], true))<div>{{ __('sale.'.$sale->status) }}</div><div>{{ $sale->decided_at->format('d.m.Y H:i') }}</div>@endif
    </div>
</div>

<div class="tbl mb16">
    <table>
        <thead><tr><th>#</th><th>{{ __('Item') }}</th><th>{{ __('Serial numbers') }}</th><th>{{ __('Quantity') }}</th><th>{{ __('Price per unit') }}</th><th>{{ __('Sum') }}</th></tr></thead>
        <tbody>
            @php($n = 0)
            @foreach ($groups as $rows)
                @php($item = $items['products'][$rows[0]['product_id']] ?? [])
                <tr>
                    <td class="muted">{{ ++$n }}</td>
                    <td><b>{{ $item['name'] ?? '—' }}</b> <span class="small muted">{{ $item['brand'] ?? '' }}</span>@if (! empty($item['official_name']))<div class="small">{{ $item['official_name'] }}</div>@endif @if ($codes($item))<div class="small muted">{{ $codes($item) }}</div>@endif
                        @if (! empty($item['description']))<details class="small muted"><summary>{{ __('Technical parameters') }}</summary><div style="white-space:pre-line">{{ $item['description'] }}</div></details>@endif</td>
                    <td class="mono small">{{ $rows->map(fn ($l) => $l['serial'] ?? '—')->implode(', ') }}</td>
                    <td>{{ $rows->count() }}</td>
                    <td>{{ $money((float) ($rows[0]['price'] ?? 0)) }}</td>
                    <td>{{ $money((float) ($rows[0]['price'] ?? 0) * $rows->count()) }}</td>
                </tr>
            @endforeach
            @foreach ($sale->goods as $g)
                @php($item = $items['consumables'][$g['consumable_id']] ?? [])
                <tr>
                    <td class="muted">{{ ++$n }}</td>
                    <td><b>{{ $item['name'] ?? '—' }}</b>@if (! empty($item['official_name']))<div class="small">{{ $item['official_name'] }}</div>@endif @if ($codes($item))<div class="small muted">{{ $codes($item) }}</div>@endif</td>
                    <td class="muted">—</td>
                    <td>{{ \App\Models\Consumable::qty((float) $g['quantity']) }} {{ ! empty($item['unit']) ? (new \App\Models\Unit)->forceFill($item['unit'])->label() : '' }}</td>
                    <td>{{ $money((float) ($g['price'] ?? 0)) }}</td>
                    <td>{{ $money((float) ($g['price'] ?? 0) * (float) $g['quantity']) }}</td>
                </tr>
            @endforeach
        </tbody>
        <tfoot><tr><td colspan="5" class="b">{{ __('Total') }}</td><td class="b">{{ $money($sale->total()) }}</td></tr></tfoot>
    </table>
</div>

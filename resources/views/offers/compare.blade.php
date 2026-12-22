{{-- The chain's price request; once sent, the comparison: one column per supplier, one supplier picked per line. --}}
@extends('layouts.app')

@section('title', $pr->code())

@php
    $N = fn ($v) => number_format((float) $v, 0, '.', ' ');
    $rows = [...array_map(fn ($l) => ['p:'.$l['key'], $l, 'lines'], $pr->lines), ...array_map(fn ($g) => ['g:'.$g['key'], $g, 'goods'], $pr->goods)];
    $picking = $pr->status === 'sent' && $offers->contains(fn ($o) => $o->isValid());
    // The lowest "all" price on each line, among valid offers.
    $best = [];
    foreach ($rows as [$key, $line, $kind]) {
        $prices = $offers->filter(fn ($o) => $o->status === 'offered' || $o->status === 'accepted')->map(fn ($o) => $o->priceFor($key, true))->filter(fn ($p) => $p !== null);
        $best[$key] = $prices->isEmpty() ? null : $prices->min();
    }
    $item = function ($offer, $key) {
        [$kind, $k] = explode(':', $key, 2);
        $row = ($kind === 'p' ? $offer->lines : $offer->goods)[$k] ?? null;
        if (! $row) return null;
        $snap = $kind === 'p' ? ($offer->snapshot['products'][$row['product_id']] ?? []) : ($offer->snapshot['consumables'][$row['consumable_id']] ?? []);

        return $row + ['name' => $snap['name'] ?? '—', 'brand' => $snap['brand'] ?? null, 'description' => $snap['description'] ?? null];
    };
@endphp

@section('content')
    <div class="ph">
        <div>
            <h1>{{ __('Price request') }} <span class="mono">{{ $pr->code() }}</span> <span class="badge {{ \App\Models\PriceRequest::BADGES[$pr->status] }}">{{ __('pr.'.$pr->status) }}</span></h1>
            <div class="sub">@if ($pr->reply_by){{ __('Reply by') }} {{ $pr->reply_by->format('d.m.Y') }} · @endif{{ __('Sent to :count suppliers', ['count' => count($pr->suppliers)]) }}@if ($pr->comment) · {{ $pr->comment }}@endif</div>
        </div>
        <div class="acts">
            @if ($pr->status === 'draft')
                <form method="POST" action="{{ route('price-requests.destroy', $pr) }}">@csrf @method('DELETE')<button type="submit" class="btn">{{ __('Delete draft') }}</button></form>
                <a class="btn" href="{{ route('price-requests.edit', $pr) }}">{{ __('Edit') }}</a>
                <form method="POST" action="{{ route('price-requests.send', $pr) }}">@csrf<button type="submit" class="btn p">{{ __('Send to the suppliers') }}</button></form>
            @elseif ($pr->status === 'sent')
                <form method="POST" action="{{ route('price-requests.close', $pr) }}">@csrf<button type="submit" class="btn">{{ __('Close without buying') }}</button></form>
            @endif
            <a class="btn" href="{{ route('price-requests.index') }}">← {{ __('Price requests') }}</a>
        </div>
    </div>

    @foreach ($errors->all() as $message)<div class="flash err">{{ $message }}</div>@endforeach

    @if ($pr->status === 'draft')
        <div class="card mb16">
            <p class="small muted">{{ __('Suppliers') }}: {{ collect($pr->suppliers)->map(fn ($id) => $suppliers[$id] ?? '—')->join(', ') ?: '—' }}</p>
        </div>
    @endif

    <form method="POST" action="{{ route('price-requests.accept', $pr) }}" id="compare">
        @csrf
        @foreach ($offers as $o)<input type="hidden" name="versions[{{ $o->id }}]" value="{{ $o->version }}">@endforeach
        <div class="tbl mb16">
            <table class="compare">
                <thead>
                    <tr>
                        <th>{{ __('Requested') }}</th>
                        @foreach ($offers as $o)
                            <th>
                                {{ $o->supplierName() }}
                                <div class="small muted">@if ($o->status === 'requested'){{ __('No answer yet') }}@else<span class="mono">{{ $o->code() }}</span> <span class="badge {{ \App\Models\Offer::BADGES[$o->status] }}">{{ __('offer.'.$o->status) }}</span>@endif</div>
                            </th>
                        @endforeach
                    </tr>
                </thead>
                <tbody>
                    @foreach (['lines' => __('Models'), 'goods' => __('Consumables')] as $kindName => $heading)
                        @continue(empty($pr->{$kindName}))
                        <tr><td colspan="{{ 1 + $offers->count() }}" class="small b muted">{{ $heading }}</td></tr>
                        @foreach ($rows as [$key, $line, $kind])
                            @continue($kind !== $kindName)
                            <tr>
                                <td>
                                    <span class="b">{{ $line['name'] }}</span> × {{ $kind === 'lines' ? $line['quantity'] : rtrim(rtrim(number_format($line['quantity'], 3, '.', ''), '0'), '.') }}
                                    <div class="small muted">{{ $categories[$line[$kind === 'lines' ? 'category_id' : 'consumable_category_id']]?->label() ?? '' }}@if (! empty($line['brand_id'])) · {{ $brands[$line['brand_id']] ?? '' }}@endif</div>
                                    @if ($picking)<label class="small muted"><input type="radio" name="pick[{{ $key }}]" value="" checked> {{ __('Don’t buy') }}</label>@endif
                                </td>
                                @foreach ($offers as $o)
                                    @php($it = in_array($o->status, ['offered', 'accepted', 'not_chosen'], true) ? $item($o, $key) : null)
                                    <td>
                                        @if ($o->status === 'declined')
                                            <span class="muted small">{{ __('Declined') }}</span>
                                        @elseif (! $it)
                                            <span class="muted">{{ $o->status === 'requested' ? '…' : '✕ '.__('can’t supply') }}</span>
                                        @else
                                            <div>@if (! empty($it['substitute']))<span class="badge b-amb" title="{{ __('Another model than asked') }}">⇄ {{ __('substitute') }}</span> @endif{{ $it['name'] }}@if ($it['brand']) <span class="small muted">{{ $it['brand'] }}</span>@endif</div>
                                            @if ($it['description'])<details class="small"><summary>{{ __('Technical parameters') }}</summary><div style="white-space:pre-line">{{ $it['description'] }}</div></details>@endif
                                            <div class="small">
                                                <span class="b">{{ $N($it['price_all']) }}</span>@if ($best[$key] !== null && (float) $it['price_all'] === (float) $best[$key] && $offers->count() > 1) <span title="{{ __('Lowest price') }}">★</span>@endif
                                                · <span class="muted" title="{{ __('Price if you take only some lines') }}">{{ __('part') }}: {{ $N($it['price_part'] ?? $it['price_all']) }}</span>
                                            </div>
                                            @if ($picking && $o->isValid())
                                                <label class="small"><input type="radio" name="pick[{{ $key }}]" value="{{ $o->id }}" data-offer="{{ $o->id }}" data-all="{{ $it['price_all'] }}" data-part="{{ $it['price_part'] ?? $it['price_all'] }}" data-qty="{{ $line['quantity'] }}"> {{ __('Choose') }}</label>
                                            @elseif (isset($o->chosen[$key]))
                                                <span class="badge b-grn">✓ {{ __('chosen') }} · {{ $N($o->chosen[$key]) }}</span>
                                            @endif
                                        @endif
                                    </td>
                                @endforeach
                            </tr>
                        @endforeach
                    @endforeach
                    @if ($offers->isNotEmpty())
                        <tr>
                            <td class="b">{{ __('Total if you take all its lines') }}</td>
                            @foreach ($offers as $o)
                                @php($total = collect($o->offeredKeys())->sum(fn ($k) => $o->priceFor($k, true) * (float) (collect($rows)->firstWhere(0, $k)[1]['quantity'] ?? 0)))
                                <td class="b">{{ $o->offeredKeys() && $o->status !== 'requested' ? $N($total) : '—' }}<div class="small muted">{{ __('Lines') }}: {{ count($o->offeredKeys()) }} / {{ count($rows) }}</div></td>
                            @endforeach
                        </tr>
                        <tr>
                            <td>{{ __('Delivery, days') }} · {{ __('Valid until') }}</td>
                            @foreach ($offers as $o)
                                <td class="small">{{ $o->delivery_days ?? '—' }} · {{ $o->valid_until?->format('d.m.Y') ?? '—' }}@if ($o->comment)<div class="muted">{{ $o->comment }}</div>@endif</td>
                            @endforeach
                        </tr>
                        @if ($picking)
                            <tr>
                                <td class="b">{{ __('Your choice') }}</td>
                                @foreach ($offers as $o)<td class="b" data-sum="{{ $o->id }}">—</td>@endforeach
                            </tr>
                        @endif
                        @if ($pr->status === 'closed')
                            <tr>
                                <td class="b">{{ __('Accepted') }}</td>
                                @foreach ($offers as $o)<td class="b">{{ $o->status === 'accepted' ? $N($o->chosenTotal()) : '—' }}</td>@endforeach
                            </tr>
                        @endif
                    @endif
                </tbody>
            </table>
        </div>
        @if ($picking)
            <p class="small muted">{{ __('Each supplier gave two prices with VAT: one if you take all the lines it offered, a “part” price if you take only some. Your choice counts the price that applies.') }}</p>
            <button type="submit" class="btn p">✓ {{ __('Accept the chosen lines') }}</button>
        @endif
    </form>

    @if ($picking)
        <script>
            (() => {
                const form = document.getElementById('compare');
                // Per supplier: the "all" prices when every line it offered is chosen, else the "part" prices.
                const offered = {};
                form.querySelectorAll('input[data-offer]').forEach(r => (offered[r.dataset.offer] = (offered[r.dataset.offer] || 0) + 1));
                const sum = () => {
                    const picked = [...form.querySelectorAll('input[data-offer]:checked')];
                    form.querySelectorAll('[data-sum]').forEach(cell => {
                        const mine = picked.filter(r => r.dataset.offer === cell.dataset.sum);
                        const all = mine.length === offered[cell.dataset.sum];
                        const total = mine.reduce((s, r) => s + parseFloat(all ? r.dataset.all : r.dataset.part) * parseFloat(r.dataset.qty), 0);
                        cell.textContent = mine.length ? Math.round(total).toLocaleString('ru-RU') : '—';
                    });
                };
                form.addEventListener('change', sum);
                sum();
            })();
        </script>
    @endif
@endsection

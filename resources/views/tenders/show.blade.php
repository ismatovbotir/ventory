{{-- The chain's tender; once sent, the comparison: one column per supplier, one supplier picked per line. --}}
@extends('layouts.app')

@section('title', $pr->code())

@php
    $N = fn ($v) => number_format((float) $v, 0, '.', ' ');
    $rows = [...array_map(fn ($l) => ['p:'.$l['key'], $l, 'lines'], $pr->lines), ...array_map(fn ($g) => ['g:'.$g['key'], $g, 'goods'], $pr->goods),
        ...array_map(fn ($s) => ['s:'.$s['key'], $s + ['title' => $s['model'].' · '.$s['label']], 'services'], $pr->services ?? [])];
    $picking = $pr->status === 'sent' && $offers->contains(fn ($o) => $o->isValid());
    // The lowest "all" price on each line, among valid offers.
    $best = [];
    foreach ($rows as [$key, $line, $kind]) {
        $prices = $offers->filter(fn ($o) => $o->status === 'offered' || $o->status === 'accepted')->map(fn ($o) => $o->priceFor($key, true))->filter(fn ($p) => $p !== null);
        $best[$key] = $prices->isEmpty() ? null : $prices->min();
    }
    $item = function ($offer, $key) {
        [$kind, $k] = explode(':', $key, 2);
        $row = ($offer->{\App\Models\Offer::KINDS[$kind]} ?? [])[$k] ?? null;
        if (! $row) return null;
        $snap = match ($kind) { 'p' => $offer->snapshot['products'][$row['product_id']] ?? [], 'g' => $offer->snapshot['consumables'][$row['consumable_id']] ?? [], default => ['name' => __('Can do')] };

        return $row + ['name' => $snap['name'] ?? '—', 'brand' => $snap['brand'] ?? null, 'description' => $snap['description'] ?? null];
    };
@endphp

@section('content')
    <div class="ph">
        <div>
            <h1>{{ __('Tender') }} <span class="mono">{{ $pr->code() }}</span> <span class="badge {{ \App\Models\Tender::BADGES[$pr->status] }}">{{ __('tender.'.$pr->status) }}</span></h1>
            <div class="sub">@if ($pr->reply_by){{ __('Reply by') }} {{ $pr->reply_by->format('d.m.Y') }} · @endif@if ($pr->open){{ __('Open tender') }} · {{ __('Offers: :count', ['count' => $offers->whereNotIn('status', ['requested'])->count()]) }}@if ($pr->status === 'sent') · <a href="{{ route('open-tenders.show', $pr) }}" target="_blank">{{ __('Public page') }} ↗</a>@endif @else{{ __('Sent to :count suppliers', ['count' => count($pr->suppliers)]) }}@endif</div>
        </div>
        <div class="acts">
            @if ($pr->status === 'draft')
                <form method="POST" action="{{ route('tenders.destroy', $pr) }}">@csrf @method('DELETE')<button type="submit" class="btn">{{ __('Delete draft') }}</button></form>
                <a class="btn" href="{{ route('tenders.edit', $pr) }}">{{ __('Edit') }}</a>
                <form method="POST" action="{{ route('tenders.send', $pr) }}">@csrf<button type="submit" class="btn p">{{ __('Send to the suppliers') }}</button></form>
            @elseif ($pr->status === 'sent')
                <form method="POST" action="{{ route('tenders.close', $pr) }}">@csrf<button type="submit" class="btn">{{ __('Close without buying') }}</button></form>
            @endif
            <a class="btn" href="{{ route('tenders.index') }}"><x-icon name="arrow-left" size="15" /> {{ __('Tenders') }}</a>
        </div>
    </div>
    <x-doc-steps :steps="['draft' => __('tender.draft'), 'sent' => __('tender.sent'), 'closed' => __('tender.closed')]" :current="$pr->status" />

    @foreach ($errors->all() as $message)<div class="flash err">{{ $message }}</div>@endforeach
    @if ($pr->comment)<div class="card mb16"><h3>{{ __('Terms of the tender') }}</h3><div style="white-space:pre-line">{{ $pr->comment }}</div></div>@endif

    @if ($pr->status === 'draft')
        <div class="card mb16">
            <p class="small muted">{{ __('Suppliers') }}: @if ($pr->open){{ __('Any supplier (open tender)') }}@else{{ collect($pr->suppliers)->map(fn ($id) => $suppliers[$id] ?? '—')->join(', ') ?: '—' }}@endif</p>
        </div>
    @endif

    <form method="POST" action="{{ route('tenders.accept', $pr) }}" id="compare">
        @csrf
        @foreach ($offers as $o)<input type="hidden" name="versions[{{ $o->id }}]" value="{{ $o->version }}">@endforeach
        <div class="tbl mb16">
            <table class="compare">
                <thead>
                    <tr>
                        <th>{{ __('Requested') }}</th>
                        @foreach ($offers as $o)
                            <th>
                                <x-logo :path="$o->snapshot['supplier']['logo'] ?? null" size="28" /> {{ $o->supplierName() }}
                                @if (isset($ratings[$o->holding_id]))<div class="small"><a href="{{ route('companies.reviews', $o->holding_id) }}"><x-stars :value="$ratings[$o->holding_id]['avg']" /> {{ $ratings[$o->holding_id]['avg'] }} ({{ $ratings[$o->holding_id]['count'] }})</a></div>@endif
                                <div class="small muted">@if ($o->status === 'requested'){{ __('No answer yet') }}@else<span class="mono">{{ $o->code() }}</span> <span class="badge {{ \App\Models\Offer::BADGES[$o->status] }}">{{ __('offer.'.$o->status) }}</span>@endif</div>
                            </th>
                        @endforeach
                    </tr>
                </thead>
                <tbody>
                    @foreach (['lines' => __('Models'), 'goods' => __('Consumables'), 'services' => __('Services')] as $kindName => $heading)
                        @continue(empty($pr->{$kindName}))
                        <tr><td colspan="{{ 1 + $offers->count() }}" class="small b muted">{{ $heading }}</td></tr>
                        @foreach ($rows as [$key, $line, $kind])
                            @continue($kind !== $kindName)
                            <tr>
                                <td>
                                    @include('tenders.line', ['line' => $line, 'kind' => $kind])
                                    @if ($kind === 'services')
                                        <div class="small muted">{{ __('devices; price per device, each time') }} · {{ $pr->service_from?->format('d.m.Y') }} – {{ $pr->service_to?->format('d.m.Y') }}</div>
                                    @endif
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
                                @foreach ($offers as $o)<td class="b">{{ $o->status === 'accepted' ? $N($o->chosenTotal()) : '—' }}@if ($o->service_agreement_id)<div class="small"><a href="{{ route('agreements.show', $o->service_agreement_id) }}">{{ __('Service agreement') }}</a></div>@endif</td>@endforeach
                            </tr>
                        @endif
                    @endif
                </tbody>
            </table>
        </div>
        @if ($picking)
            <p class="small muted">{{ __('Each supplier gave two prices with VAT: one if you take all the lines it offered, a “part” price if you take only some. Your choice counts the price that applies.') }}</p>
            <button type="submit" class="btn p"><x-icon name="check" size="15" /> {{ __('Accept the chosen lines') }}</button>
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

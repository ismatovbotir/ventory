@extends('layouts.app')

@section('title', __('Marketplace'))

{{-- Marketplace: other companies' listed models and consumables, by category. No prices, no stock; "Ask for a quote" opens a tender to the seller.
     Params: $filters, $items, $counts, $tree, $companies, $ratings, $regions, $mine. --}}
@php
    $goods = $filters['kind'] === 'g';
    $here = fn (array $p = []) => route('market.index', array_filter($p + $filters));
@endphp

@section('content')
    <div class="ph">
        <div>
            <h1>{{ __('Marketplace') }}</h1>
            <div class="sub">{{ __('Equipment and consumables that companies on Ventory sell. Ask for a quote: it opens a tender to that seller.') }}</div>
        </div>
    </div>

    {{-- This company's own listing (only an approved seller lists; Company profile → We sell). --}}
    @unless (auth()->user()->holding->sells())
        @include('company.ask-note', ['kind' => 'sells'])
    @else
    <div class="card" style="margin-bottom:14px">
        @if (! $mine['until'])
            {{ __('Your company sells too? Tick Show on Marketplace on a model in Model catalog or on a consumable.') }}
            {{ __(':months months free from your first item, then :fee UZS per month.', ['months' => \App\Services\Marketplace::freeMonths(), 'fee' => number_format(\App\Services\Marketplace::fee(), 0, '.', ' ')]) }}
        @else
            <span class="b">{{ __('Your items on the Marketplace') }}: {{ $mine['items'] }}</span> ·
            @if ($mine['active'])
                <span class="badge b-grn">{{ $mine['free']?->gte($mine['until']) ? __('Free until :date', ['date' => $mine['until']->format('d.m.Y')]) : __('Paid until :date', ['date' => $mine['until']->format('d.m.Y')]) }}</span>
            @else
                <span class="badge b-red">{{ __('Ended on :date', ['date' => $mine['until']->format('d.m.Y')]) }}</span>
                {{ __('Other companies don’t see your items now.') }}
            @endif
            <span class="muted">{{ __('Then :fee UZS per month. To pay, write to Ventory.', ['fee' => number_format(\App\Services\Marketplace::fee(), 0, '.', ' ')]) }}</span>
        @endif
    </div>
    @endunless

    <nav class="tabs">
        <a href="{{ route('market.index', array_filter(['region' => $filters['region'] ?? null, 'q' => $filters['q'] ?? null])) }}" class="{{ $goods ? '' : 'on' }}">{{ __('Equipment') }}</a>
        <a href="{{ route('market.index', array_filter(['kind' => 'g', 'region' => $filters['region'] ?? null, 'q' => $filters['q'] ?? null])) }}" class="{{ $goods ? 'on' : '' }}">{{ __('Consumables') }}</a>
    </nav>

    <div class="grid" style="grid-template-columns:260px minmax(0,1fr);align-items:start">
        <nav class="card tree" aria-label="{{ __('Categories') }}">
            <a href="{{ $here(['category' => null]) }}" class="{{ empty($filters['category']) ? 'on' : '' }}"><span class="b">{{ __('All categories') }}</span><span class="muted small">{{ $tree->sum(fn ($c) => $counts[$c->id] ?? 0) }}</span></a>
            @foreach ($tree as $cat)
                <a href="{{ $here(['category' => $cat->id]) }}" class="{{ (int) ($filters['category'] ?? 0) === $cat->id ? 'on' : '' }}"><span>@if ($cat->icon)<x-icon :name="$cat->icon" size="16" /> @endif{{ $cat->label() }}</span><span class="muted small">{{ $counts[$cat->id] ?? 0 }}</span></a>
                @foreach ($cat->children as $sub)
                    @continue(! ($counts[$sub->id] ?? 0) && (int) ($filters['category'] ?? 0) !== $sub->id)
                    <a href="{{ $here(['category' => $sub->id]) }}" class="br {{ (int) ($filters['category'] ?? 0) === $sub->id ? 'on' : '' }}"><span>{{ $sub->label() }}</span><span class="muted small">{{ $counts[$sub->id] }}</span></a>
                @endforeach
            @endforeach
        </nav>

        <div>
            <form method="GET" class="filters">
                @if ($goods)<input type="hidden" name="kind" value="g">@endif
                @if (! empty($filters['category']))<input type="hidden" name="category" value="{{ $filters['category'] }}">@endif
                <input name="q" value="{{ $filters['q'] ?? '' }}" placeholder="{{ __('Search') }}" aria-label="{{ __('Search') }}">
                <select name="region" aria-label="{{ __('Region') }}">
                    <option value="">{{ __('All regions') }}</option>
                    @foreach ($regions as $r)<option value="{{ $r->id }}" @selected((string) ($filters['region'] ?? '') === (string) $r->id)>{{ $r->label() }}</option>@endforeach
                </select>
                <button class="btn">{{ __('Show') }}</button>
                <span class="muted small">{{ __('Found') }}: {{ $items->total() }}</span>
            </form>

            @if ($items->isEmpty())
                <div class="card empty">{{ __('Nothing here yet.') }}</div>
            @else
                <div class="grid g3">
                    @foreach ($items as $item)
                        @php($seller = $companies[$item->holding_id] ?? null)
                        <div class="card market-item">
                            <div class="small muted">{{ $goods ? $item->consumableCategory?->label() : $item->category?->label() }}@if (! $goods && $item->brand) · {{ $item->brand->name }}@endif</div>
                            <div class="b" style="font-size:15px;margin:2px 0 6px">{{ $item->name }}</div>
                            @if ($goods)
                                <div class="small">{{ $item->typeLabel() }}@if ($item->sizeLabel()) · {{ $item->sizeLabel() }}@endif @if ($item->unit) · {{ $item->unit->label() }}@endif</div>
                            @elseif ($item->description)
                                <details class="small"><summary>{{ __('Technical parameters') }}</summary><div style="white-space:pre-line">{{ $item->description }}</div></details>
                            @endif
                            <div class="seller">
                                <x-logo :path="$seller?->logo" size="28" />
                                <div>
                                    <div class="b">{{ $seller?->name ?? '—' }}</div>
                                    <div class="small muted">{{ collect([$seller?->region?->label(), $seller?->city?->label()])->filter()->implode(', ') ?: '—' }}
                                        · <a href="{{ route('companies.reviews', $item->holding_id) }}">@if (isset($ratings[$item->holding_id]))<x-stars :value="$ratings[$item->holding_id]['avg']" /> {{ $ratings[$item->holding_id]['avg'] }} ({{ $ratings[$item->holding_id]['count'] }})@else{{ __('No ratings yet.') }}@endif</a></div>
                                </div>
                            </div>
                            <div class="acts">
                                @can('purchasing.manage')
                                    <a class="btn p sm" href="{{ route('tenders.create', ['market' => ($goods ? 'g:' : 'p:').$item->id]) }}">{{ __('Ask for a quote') }}</a>
                                @endcan
                                @if ($seller?->phone)<a class="btn sm" href="tel:{{ preg_replace('/[^\d+]/', '', $seller->phone) }}">{{ $seller->phone }}</a>@endif
                            </div>
                        </div>
                    @endforeach
                </div>
                <div style="margin-top:12px">{{ $items->links() }}</div>
            @endif
        </div>
    </div>
@endsection

@extends('layouts.site')

@section('title', __('Marketplace'))

{{-- The Marketplace for guests: what companies listed, by category. Params: $filters, $items, $counts, $tree, $companies, $ratings, $regions. --}}
@php
    $goods = $filters['kind'] === 'g';
    $here = fn (array $p = []) => route('site.market', array_filter($p + $filters));
@endphp

@section('content')
    <div class="ph">
        <div>
            <h1>{{ __('Marketplace') }}</h1>
            <div class="sub">{{ __('Equipment and consumables sold by companies on Ventory. No prices here: register and ask the seller for a quote.') }}</div>
        </div>
    </div>

    <nav class="tabs">
        <a href="{{ route('site.market', array_filter(['region' => $filters['region'] ?? null, 'q' => $filters['q'] ?? null])) }}" class="{{ $goods ? '' : 'on' }}">{{ __('Equipment') }}</a>
        <a href="{{ route('site.market', array_filter(['kind' => 'g', 'region' => $filters['region'] ?? null, 'q' => $filters['q'] ?? null])) }}" class="{{ $goods ? 'on' : '' }}">{{ __('Consumables') }}</a>
    </nav>

    <div class="grid site-split">
        <nav class="card tree" aria-label="{{ __('Categories') }}">
            <a href="{{ $here(['category' => null]) }}" class="{{ empty($filters['category']) ? 'on' : '' }}"><span class="b">{{ __('All categories') }}</span><span class="muted small">{{ $tree->sum(fn ($c) => $counts[$c->id] ?? 0) }}</span></a>
            @foreach ($tree as $cat)
                <a href="{{ $here(['category' => $cat->id]) }}" class="{{ (int) ($filters['category'] ?? 0) === $cat->id ? 'on' : '' }}"><span>@if ($cat->icon)<x-icon :name="$cat->icon" size="16" /> @endif{{ $cat->label() }}</span><span class="muted small">{{ $counts[$cat->id] ?? 0 }}</span></a>
                @foreach ($cat->children as $sub)
                    @continue(! ($counts[$sub->id] ?? 0) && (int) ($filters['category'] ?? 0) !== $sub->id)
                    <a href="{{ $here(['category' => $sub->id]) }}" class="br {{ (int) ($filters['category'] ?? 0) === $sub->id ? 'on' : '' }}"><span>{{ $sub->label() }}</span><span class="muted small">{{ $counts[$sub->id] ?? 0 }}</span></a>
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
                        @include('site.item', ['seller' => $companies[$item->holding_id] ?? null, 'rating' => $ratings[$item->holding_id] ?? null])
                    @endforeach
                </div>
                <div class="site-pages">{{ $items->links() }}</div>
            @endif
        </div>
    </div>
@endsection

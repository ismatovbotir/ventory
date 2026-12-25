@extends('layouts.site')

@section('title', __('Sellers'))

{{-- Companies approved to sell, for guests: name, logo, region, rating, listed items. Never a phone or email.
     Params: $filters, $companies (paginated), $ratings, $listed, $services, $regions. --}}
@section('content')
    <div class="ph">
        <div>
            <h1>{{ __('Sellers') }}</h1>
            <div class="sub">{{ __('Companies approved by Ventory to sell equipment and consumables. Their contacts are open to registered companies.') }}</div>
        </div>
    </div>

    <form method="GET" class="filters">
        <input name="q" value="{{ $filters['q'] ?? '' }}" placeholder="{{ __('Company name') }}" aria-label="{{ __('Company name') }}">
        <select name="region" aria-label="{{ __('Region') }}">
            <option value="">{{ __('All regions') }}</option>
            @foreach ($regions as $r)<option value="{{ $r->id }}" @selected((string) ($filters['region'] ?? '') === (string) $r->id)>{{ $r->label() }}</option>@endforeach
        </select>
        <button class="btn">{{ __('Show') }}</button>
        <span class="muted small">{{ __('Found') }}: {{ $companies->total() }}</span>
    </form>

    @if ($companies->isEmpty())
        <div class="card empty">{{ __('No sellers yet. Sell equipment? Register your company and ask for approval to sell.') }}</div>
    @else
        <div class="grid g3">
            @foreach ($companies as $c)
                <a class="card seller-card" href="{{ route('site.seller', $c->holding_id) }}">
                    <span class="seller-logo">@if ($c->logo)<x-logo :path="$c->logo" size="44" />@else<x-icon name="building" size="22" />@endif</span>
                    <span class="seller-main">
                        <span class="b">{{ $c->name }}</span>
                        <span class="small muted">{{ collect([$c->region?->label(), $c->city?->label()])->filter()->implode(', ') ?: '—' }}</span>
                        <span class="small">@isset($ratings[$c->holding_id])<x-stars :value="$ratings[$c->holding_id]['avg']" /> {{ $ratings[$c->holding_id]['avg'] }} ({{ $ratings[$c->holding_id]['count'] }})@else<span class="muted">{{ __('No ratings yet.') }}</span>@endisset</span>
                        <span class="seller-tags">
                            @isset($listed[$c->holding_id])<span class="badge b-acc">{{ __('Items on the Marketplace') }}: {{ $listed[$c->holding_id] }}</span>@endisset
                            @isset($services[$c->holding_id])<span class="badge b-blue">{{ __('Also provides service') }}</span>@endisset
                        </span>
                    </span>
                </a>
            @endforeach
        </div>
        <div class="site-pages">{{ $companies->links() }}</div>
    @endif
@endsection

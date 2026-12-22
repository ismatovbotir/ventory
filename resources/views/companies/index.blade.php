{{-- Companies on Ventory. Params: $companies, $holdings (loads by ids), $filters, $types, $links (status by supplier), $regions. --}}
@extends('layouts.app')

@section('title', __('Companies'))

@php
    $my = auth()->user()->holding;
    $can = auth()->user()->can('service.partners');
    $of = $holdings($companies->pluck('holding_id')->all());
@endphp

@section('content')
    <div class="ph">
        <div>
            <h1>{{ __('Companies') }}</h1>
            <div class="sub">{{ __('Companies on Ventory. Nobody sees another company’s devices or stock here.') }} {{ __('Connect to a supplier: once it accepts, it can repair and maintain your devices and send you sale documents.') }}</div>
        </div>
    </div>
    <form method="GET" class="filters">
        <input name="q" value="{{ $filters['q'] ?? '' }}" placeholder="{{ __('Company name') }}" style="width:220px">
        <select name="type" aria-label="{{ __('Company type') }}">
            <option value="">{{ __('All types') }}</option>
            @foreach ($types as $t)<option value="{{ $t }}" @selected(($filters['type'] ?? '') === $t)>{{ (new \App\Models\Holding(['types' => [$t]]))->typeLabel() }}</option>@endforeach
        </select>
        <select name="region" aria-label="{{ __('Region') }}">
            <option value="">{{ __('All regions') }}</option>
            @foreach ($regions as $r)<option value="{{ $r->id }}" @selected((string) ($filters['region'] ?? '') === (string) $r->id)>{{ $r->label() }}</option>@endforeach
        </select>
        <button type="submit" class="btn sm">{{ __('Search') }}</button>
        <span class="muted small">{{ __('Found') }}: {{ $companies->total() }}</span>
    </form>
    <div class="tbl">
        <table>
            <thead><tr><th>{{ __('Company') }}</th><th>{{ __('Type') }}</th><th>{{ __('Region') }}</th><th>{{ __('Rating') }}</th><th>{{ __('Contacts') }}</th><th></th></tr></thead>
            <tbody>
                @forelse ($companies as $c)
                    @php($h = $of[$c->holding_id])
                    <tr>
                        <td class="b"><x-logo :path="$c->logo" size="28" /> {{ $c->name }} @if (isset($links[$h->id]) && in_array($links[$h->id], ['active', 'pending'], true)) <span class="badge {{ $links[$h->id] === 'active' ? 'b-grn' : 'b-amb' }}">{{ __('link.'.$links[$h->id]) }}</span>@endif</td>
                        <td>{{ $h->typeLabel() }}</td>
                        <td>{{ collect([$c->region?->label(), $c->city?->label()])->filter()->implode(', ') ?: '—' }}</td>
                        <td style="white-space:nowrap">@if ($h->hasType('supplier'))<a href="{{ route('companies.reviews', $h->id) }}">@if (isset($ratings[$h->id]))<x-stars :value="$ratings[$h->id]['avg']" /> {{ $ratings[$h->id]['avg'] }} ({{ $ratings[$h->id]['count'] }})@else{{ __('No ratings yet.') }}@endif</a>@else — @endif</td>
                        <td style="white-space:nowrap">{{ $c->phone }}@if ($c->email)<div class="small muted">{{ $c->email }}</div>@endif</td>
                        <td style="text-align:right">
                            @if ($can && $h->hasType('supplier') && ! $h->hidden)
                                @if ($my->hasType('retail'))<a class="btn sm" href="{{ route('agreements.create', ['center' => $h->id]) }}">{{ __('Request service') }}</a>@endif
                                @unless (in_array($links[$h->id] ?? null, ['active', 'pending'], true))
                                    <form method="POST" action="{{ route('centers.connect', $h) }}" style="display:inline">@csrf <button type="submit" class="btn sm p">{{ __('Connect') }}</button></form>
                                @endunless
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="empty">{{ __('No companies found.') }}</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    {{ $companies->links('partials.pagination') }}
@endsection

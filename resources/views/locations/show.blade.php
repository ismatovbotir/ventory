@extends('layouts.app')

@section('title', $location->name)

@php
    $wh = $location->isWarehouse();
    $place = ($wh ? 'wh:' : 'br:').$location->id;
    $devices = fn (array $more = []) => route('stock.index', ['place' => $place] + $more);
@endphp

@section('content')
    <a class="small" href="{{ route('locations.index') }}">← {{ __('Locations') }}</a>
    <div class="ph">
        <div>
            <h1>{{ $location->name }} <span class="badge {{ $wh ? 'b-blue' : 'b-gry' }}">{{ __('location.'.$location->type) }}</span>@if ($location->is_central) <span class="badge b-acc">{{ __('Central') }}</span>@endif</h1>
            <div class="sub">{{ $location->address }}@if ($location->map_url) · <a href="{{ $location->map_url }}" target="_blank" rel="noopener noreferrer">{{ __('Open on map') }} ↗</a>@endif</div>
        </div>
        <div class="acts">
            @if ($others->count() > 1)
                <select aria-label="{{ __('Go to another location') }}" onchange="location.href = this.value" style="max-width:220px">
                    @foreach ($others as $o)<option value="{{ route('locations.show', $o->id) }}" @selected($o->id === $location->id)>{{ $o->name }}</option>@endforeach
                </select>
            @endif
            <a class="btn" href="{{ route('locations.codes', $location->id) }}" title="{{ __('QR code') }}">▦ {{ __('QR code') }}</a>
            @if ($wh)
                @can('stock.manage')<a class="btn" href="{{ route('stock.create', ['warehouse_id' => $location->id]) }}">＋ {{ __('Receive devices') }}</a>@endcan
            @else
                @can('tickets.open')<a class="btn" href="{{ route('tickets.index', ['new' => $location->id]) }}">＋ {{ __('New ticket') }}</a>@endcan
            @endif
            @if (! $openCount)
                @can('stocktake.count')<a class="btn" href="{{ route('stocktakes.index', ['start' => $location->id]) }}">☑ {{ __('Start a count') }}</a>@endcan
            @endif
            @if ($canEdit)<a class="btn p" href="{{ route('locations.index', ['edit' => $location->id, 'from' => 'page']) }}">{{ __('Edit') }}</a>@endif
        </div>
    </div>

    <div class="grid g4 mb16">
        @foreach ($cards as $card)
            <a class="card kpi" href="{{ $card['url'] }}"><div class="l">{{ $card['label'] }}</div><div class="v {{ ! empty($card['warn']) ? 'red' : '' }}">{{ $card['value'] }}</div></a>
        @endforeach
    </div>

    <div class="loc">
        <div>
            @unless ($wh)
                @include('locations.areas', ['branch' => $location])
            @endunless

            <div class="between mb8"><h3>{{ __('Devices') }}</h3><a class="small" href="{{ $devices() }}">{{ __('All devices') }} →</a></div>
            <div class="tbl mb16">
                <table>
                    <thead><tr><th>{{ __('Model') }}</th>@if ($wh)<th>{{ __('Status') }}</th>@endif<th class="num">{{ __('Quantity') }}</th></tr></thead>
                    <tbody>
                        @forelse ($stock as $row)
                            <tr>
                                <td><a href="{{ $devices(['product' => $row->product_id, 'status' => $row->status]) }}">{{ $row->product?->name }}</a></td>
                                @if ($wh)<td><span class="badge {{ \App\Models\Asset::BADGES[$row->status] }}">{{ __('status.'.$row->status) }}</span></td>@endif
                                <td class="b num">{{ $row->total }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="3" class="empty">{{ __('No devices yet.') }}</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            @if ($consumables->isNotEmpty())
                <div class="between mb8"><h3>{{ __('Consumables') }}</h3><a class="small" href="{{ route('consumables.index') }}">{{ __('All consumables') }} →</a></div>
                <div class="tbl mb16">
                    <table>
                        <thead><tr><th>{{ __('Name') }}</th><th class="num">{{ __('Quantity') }}</th></tr></thead>
                        <tbody>
                            @foreach ($consumables as $c)
                                <tr><td><a href="{{ route('consumables.show', $c) }}">{{ $c->name }}</a></td><td class="num"><b>{{ $levels[$c->id] + 0 }}</b> {{ $c->unit?->label() }}</td></tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif

            @if ($waiting->isNotEmpty())
                <h3 class="mb8">{{ __('Handovers waiting for a badge') }}</h3>
                <div class="tbl mb16">
                    <table>
                        <thead><tr><th>{{ __('Document') }}</th><th>{{ __('Type') }}</th><th>{{ __('Employee') }}</th><th class="num">{{ __('Devices') }}</th></tr></thead>
                        <tbody>
                            @foreach ($waiting as $d)
                                <tr><td><a class="b mono" href="{{ route('handovers.show', $d) }}">{{ $d->code() }}</a></td><td>{{ __('handover.'.$d->type) }}</td><td>{{ $d->employee?->label() }}</td><td class="num">{{ $d->items_count }}</td></tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>

        <div class="card">
            <div class="kv">
                <div>{{ __('Region') }}</div><div>{{ $location->region->label() }}@if ($location->city) · {{ $location->city->label() }}@endif</div>
                <div>{{ __('Responsible person') }}</div>
                <div>@if ($wh){{ $location->responsible?->name ?? '—' }}@elseif ($location->responsible)<a href="{{ route('stock.index', ['employee' => $location->responsible->id]) }}" title="{{ __('Devices') }}">{{ $location->responsible->label() }}</a>@else — @endif</div>
                @if ($wh)
                    @if ($location->area)<div>{{ __('Area, m²') }}</div><div>{{ (float) $location->area }}</div>@endif
                    @if ($location->branch)<div>{{ __('At branch') }}</div><div><x-place-link :location="$location->branch" /></div>@endif
                    <div>{{ __('Branches it serves') }}</div>
                    <div>@forelse ($serves as $b)<div><a href="{{ route('locations.show', $b) }}">{{ $b->name }}</a></div>@empty — @endforelse</div>
                @else
                    <div>{{ __('Served by warehouse') }}</div><div><x-place-link :location="$location->servingWarehouse" /></div>
                @endif
            </div>
        </div>
    </div>
@endsection

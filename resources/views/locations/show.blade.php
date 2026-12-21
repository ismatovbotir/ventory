@extends('layouts.app')

@section('title', $location->name)

@php
    $wh = $location->isWarehouse();
@endphp

@section('content')
    <div class="ph">
        <div>
            <h1>{{ $location->name }} <span class="badge {{ $wh ? 'b-blue' : 'b-gry' }}">{{ __('location.'.$location->type) }}</span>@if ($location->is_central) <span class="badge b-acc">{{ __('Central') }}</span>@endif</h1>
            <div class="sub">{{ $location->address }}@if ($location->map_url) · <a href="{{ $location->map_url }}" target="_blank" rel="noopener noreferrer">{{ __('Open on map') }} ↗</a>@endif</div>
        </div>
        <div class="acts">
            <a class="btn" href="{{ route('stock.index', ['place' => ($wh ? 'wh:' : 'br:').$location->id]) }}">▤ {{ __('Devices') }}</a>
            @if ($canEdit)<a class="btn p" href="{{ route('locations.index', ['edit' => $location->id]) }}">{{ __('Edit') }}</a>@endif
            <a class="btn" href="{{ route('locations.index') }}">← {{ __('Locations') }}</a>
        </div>
    </div>

    <div class="card mb16">
        <div class="kv" style="margin:0">
            <div>{{ __('Region') }}</div><div>{{ $location->region->label() }}@if ($location->city) · {{ $location->city->label() }}@endif</div>
            <div>{{ __('Responsible person') }}</div><div>{{ ($wh ? $location->responsible?->name : $location->responsible?->label()) ?? '—' }}</div>
            @if ($wh)
                @if ($location->area)<div>{{ __('Area, m²') }}</div><div>{{ (float) $location->area }}</div>@endif
                @if ($location->branch)<div>{{ __('At branch') }}</div><div><a href="{{ route('locations.show', $location->branch) }}">{{ $location->branch->name }}</a></div>@endif
                <div>{{ __('Branches') }}</div>
                <div>@forelse ($serves as $b)<a href="{{ route('locations.show', $b) }}">{{ $b->name }}</a>@if (! $loop->last), @endif @empty —@endforelse</div>
            @else
                <div>{{ __('Served by warehouse') }}</div><div>@if ($location->servingWarehouse)<a href="{{ route('locations.show', $location->servingWarehouse) }}">{{ $location->servingWarehouse->name }}</a>@else — @endif</div>
            @endif
        </div>
    </div>

    @unless ($wh)
        <div class="between"><h3>{{ __('Areas and spots') }}</h3><a class="btn sm" href="{{ route('locations.codes', $location) }}">▦ {{ __('Print QR codes') }}</a></div>
        @include('locations.areas', ['branch' => $location])
    @endunless

    <h3 style="margin-top:18px">{{ __('Devices') }} <span class="small muted">· {{ $stock->sum('total') }}</span></h3>
    <div class="tbl mb16">
        <table>
            <thead><tr><th>{{ __('Model') }}</th><th>{{ __('Status') }}</th><th>{{ __('Quantity') }}</th></tr></thead>
            <tbody>
                @forelse ($stock as $row)
                    <tr>
                        <td><a href="{{ route('stock.index', ['place' => ($wh ? 'wh:' : 'br:').$location->id, 'product' => $row->product_id, 'status' => $row->status]) }}">{{ $row->product?->name }}</a></td>
                        <td><span class="badge {{ \App\Models\Asset::BADGES[$row->status] }}">{{ __('status.'.$row->status) }}</span></td>
                        <td class="b">{{ $row->total }}</td>
                    </tr>
                @empty
                    <tr><td colspan="3" class="empty">{{ __('No devices yet.') }}</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>

    @if ($waiting->isNotEmpty())
        <h3>{{ __('Handovers waiting for a badge') }}</h3>
        <div class="tbl">
            <table>
                <thead><tr><th>{{ __('Document') }}</th><th>{{ __('Type') }}</th><th>{{ __('Employee') }}</th><th>{{ __('Devices') }}</th></tr></thead>
                <tbody>
                    @foreach ($waiting as $d)
                        <tr><td><a class="b mono" href="{{ route('handovers.show', $d) }}">{{ $d->code() }}</a></td><td>{{ __('handover.'.$d->type) }}</td><td>{{ $d->employee?->label() }}</td><td>{{ $d->items_count }}</td></tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
@endsection

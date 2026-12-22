{{-- What a place's QR code opens: the place, its responsible person and the devices there (phone friendly). --}}
@extends('layouts.app')

@section('title', $place->name)

@php
    $kinds = ['warehouse' => __('Warehouse'), 'branch' => __('Branch'), 'area' => __('Area'), 'spot' => __('Spot')];
    $path = collect([$branch?->name, $kind === 'spot' ? $area?->name : null])->filter()->implode(' › ');
@endphp

@section('content')
    <div class="ph">
        <div>
            <div class="small muted">{{ $kinds[$kind] }}@if ($path && $kind !== 'branch') · {{ $path }}@endif</div>
            <h1>{{ $place->name }}</h1>
            <div class="sub">{{ __('Responsible person') }}: <span class="b">{{ $responsible ?? '—' }}</span>@if (in_array($kind, ['warehouse', 'branch'], true) && $place->address) · {{ $place->address }}@endif</div>
        </div>
        <div class="acts">
            <a class="btn" href="{{ route('locations.show', $branch?->id ?? $place->id) }}">{{ $branch?->name ?? $place->name }} →</a>
        </div>
    </div>

    <div class="grid g3 mb16">
        <div class="card kpi"><div class="l">{{ __('Devices') }}</div><div class="v">{{ $devices->count() }}</div></div>
        <div class="card kpi"><div class="l">{{ __('Models') }}</div><div class="v">{{ $devices->pluck('product_id')->unique()->count() }}</div></div>
        <div class="card kpi"><div class="l">{{ __('status.faulty') }}</div><div class="v">{{ $devices->where('status', \App\Models\Asset::FAULTY)->count() }}</div></div>
    </div>

    <div class="tbl">
        <table>
            <thead><tr><th>{{ __('Inventory number') }}</th><th>{{ __('Model') }}</th><th>{{ __('Serial number') }}</th><th>{{ __('Status') }}</th>@if (in_array($kind, ['branch', 'area'], true))<th>{{ __('Spot') }}</th>@endif<th>{{ __('Responsible person') }}</th></tr></thead>
            <tbody>
                @forelse ($devices as $d)
                    <tr>
                        <td><a class="mono b" href="{{ route('stock.show', $d) }}">{{ $d->inventory_number }}</a></td>
                        <td>{{ $d->product->name }}</td>
                        <td class="mono">{{ $d->serial ?? '—' }}</td>
                        <td>{{ __('status.'.$d->status) }}</td>
                        @if (in_array($kind, ['branch', 'area'], true))<td>{{ collect([$kind === 'branch' ? $d->area?->name : null, $d->spot?->name])->filter()->implode(' › ') ?: '—' }}</td>@endif
                        <td>{{ $d->responsible?->name ?? '—' }}</td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="empty">{{ __('No devices here.') }}</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
@endsection

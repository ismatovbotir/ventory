@extends('layouts.app')

@section('title', $item->name)

@php($Q = fn ($v) => \App\Models\Consumable::qty($v))

@section('content')
    <div class="ph">
        <div>
            <h1>{{ $item->name }}</h1>
            <div class="sub">{{ $item->typeLabel() }}@if ($item->sizeLabel()) · {{ $item->sizeLabel() }}@endif · {{ $item->unit->label() }}@if ($item->sku) · <span class="mono">{{ $item->sku }}</span>@endif · {{ __('Fits category') }}: {{ $item->category?->label() ?? __('Any device') }}</div>
            @if ($item->official_name)<div class="sub">{{ __('Official name') }}: {{ $item->official_name }}</div>@endif
            @if ($item->codes())<div class="sub">@foreach ($item->codes() as $label => $code){{ $label }}: <span class="mono">{{ $code }}</span>@if (! $loop->last) · @endif @endforeach</div>@endif
        </div>
        <div class="acts"><a class="btn" href="{{ route('consumables.index') }}"><x-icon name="arrow-left" size="15" /> {{ __('Consumables') }}</a></div>
    </div>

    @if ($item->hasLabelView())
        <div class="card mb16"><x-label-view :width="$item->width_mm" :height="$item->height_mm" :columns="$item->columns" :type="$item->type" :mark="$item->mark" :mark-mm="$item->mark_mm" :length="$item->length_m" scale="2.4" /></div>
    @endif

    <div class="grid g3 mb16">
        <div class="card kpi"><div class="l">{{ __('Total') }}</div><div class="v {{ $item->min_stock !== null && array_sum($levels) < $item->min_stock ? 'red' : '' }}">{{ $Q(array_sum($levels)) }} <span class="small muted" style="font-weight:400">{{ $item->unit->label() }}</span></div></div>
        <div class="card kpi"><div class="l">{{ __('Minimum') }}</div><div class="v">{{ $Q($item->min_stock) }}</div></div>
        <div class="card kpi"><div class="l">{{ __('Per month') }}</div><div class="v">{{ $perMonth !== null ? '≈ '.$Q($perMonth) : '—' }}</div></div>
    </div>

    <div class="grid g2 mb16" style="align-items:start">
        <div>
            <h3>{{ __('By warehouse') }}</h3>
            <div class="tbl">
                <table>
                    <tbody>
                        @foreach ($warehouses as $wh)
                            <tr><td>{{ $wh->name }}</td><td class="b" style="text-align:right">{{ $Q($levels[$wh->id] ?? 0) }} {{ $item->unit->label() }}</td></tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
        <div>
            <h3>{{ __('Used by branches, last 90 days') }}</h3>
            <div class="tbl">
                <table>
                    <tbody>
                        @forelse ($byBranch as $row)
                            <tr><td>{{ $row->branch?->name }}</td><td class="b" style="text-align:right">{{ $Q($row->total) }} {{ $item->unit->label() }}</td></tr>
                        @empty
                            <tr><td class="empty">{{ __('Nothing issued yet.') }}</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <h3>{{ __('History') }}</h3>
    @include('consumables.movements', ['rows' => $history, 'showItem' => false])
    {{ $history->links('partials.pagination') }}
@endsection

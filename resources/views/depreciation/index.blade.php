@extends('layouts.app')

@section('title', __('Depreciation'))

{{-- Depreciation of devices for a month (App\Services\Depreciation): a management figure, not accounting.
     Params: $filters (month, tab), $month, $totals, $groups, $rows (paginated devices or skipped ones), $skipped. --}}
@php
    $money = fn ($n) => number_format((float) $n, 0, '.', ' ');
    $here = fn (array $p = []) => route('depreciation.index', array_filter($p + ['month' => $filters['month'], 'tab' => $filters['tab']]));
    $tabs = ['category' => __('By category'), 'place' => __('By location'), 'devices' => __('Devices')];
@endphp

@section('content')
    <div class="ph">
        <div>
            <h1>{{ __('Depreciation') }}</h1>
            <div class="sub">{{ __('What your devices cost, how much value they have lost and what they are worth now. For management, not for accounting.') }}</div>
        </div>
        <div class="acts">
            <a href="{{ $here(['export' => 'csv', 'tab' => null]) }}" class="btn"><x-icon name="download" size="15" /> {{ __('Download for Excel') }}</a>
        </div>
    </div>

    <div class="grid g4 mb16">
        <div class="card kpi"><div class="l">{{ __('Purchase value') }}</div><div class="v">{{ $money($totals['price']) }}</div></div>
        <div class="card kpi"><div class="l">{{ __('Depreciated') }}</div><div class="v">{{ $money($totals['accumulated']) }}</div></div>
        <div class="card kpi"><div class="l">{{ __('Residual value') }}</div><div class="v">{{ $money($totals['residual']) }}</div></div>
        <div class="card kpi"><div class="l">{{ __('This month') }}</div><div class="v">{{ $money($totals['this_month']) }}</div></div>
    </div>

    <nav class="tabs">
        @foreach ($tabs as $key => $label)
            <a href="{{ $here(['tab' => $key]) }}" class="{{ $filters['tab'] === $key ? 'on' : '' }}">{{ $label }}</a>
        @endforeach
        <a href="{{ $here(['tab' => 'skipped']) }}" class="{{ $filters['tab'] === 'skipped' ? 'on' : '' }}">{{ __('Not counted') }}@if ($skipped->isNotEmpty()) <span class="cnt">{{ $skipped->count() }}</span>@endif</a>
    </nav>

    <form method="GET" class="filters">
        <input type="hidden" name="tab" value="{{ $filters['tab'] }}">
        <label for="month" class="small muted">{{ __('Month') }}</label>
        <input id="month" type="month" name="month" value="{{ $filters['month'] }}" required>
        <button class="btn">{{ __('Show') }}</button>
        <span class="muted small">{{ __('Devices') }}: {{ $totals['count'] }} · {{ __('sum') }}</span>
    </form>

    <div class="tbl">
        <table>
            @if (in_array($filters['tab'], ['category', 'place'], true))
                <thead><tr><th>{{ $filters['tab'] === 'category' ? __('Category') : __('Location') }}</th><th class="num">{{ __('Devices') }}</th><th class="num">{{ __('Purchase value') }}</th><th class="num">{{ __('Depreciated') }}</th><th class="num">{{ __('Residual value') }}</th><th class="num">{{ __('This month') }}</th></tr></thead>
                <tbody>
                    @forelse ($groups as $g)
                        <tr><td class="b">{{ $g['label'] }}</td><td class="num">{{ $g['count'] }}</td><td class="num">{{ $money($g['price']) }}</td><td class="num">{{ $money($g['accumulated']) }}</td><td class="num b">{{ $money($g['residual']) }}</td><td class="num">{{ $money($g['this_month']) }}</td></tr>
                    @empty
                        <tr><td colspan="6" class="empty">{{ __('Nothing to count yet. A device needs a purchase price, a put into use date and a rate: see Not counted.') }}</td></tr>
                    @endforelse
                </tbody>
            @elseif ($filters['tab'] === 'devices')
                <thead><tr><th>{{ __('Serial number') }}</th><th>{{ __('Model') }}</th><th>{{ __('Location') }}</th><th>{{ __('Put into use') }}</th><th class="num">{{ __('Purchase price') }}</th><th class="num">%</th><th class="num">{{ __('Depreciated') }}</th><th class="num">{{ __('Residual value') }}</th></tr></thead>
                <tbody>
                    @forelse ($rows as $r)
                        @php($a = $r['asset'])
                        <tr>
                            <td><a class="mono b" href="{{ route('stock.show', $a) }}">{{ $a->serial ?? $a->inventory_number }}</a></td>
                            <td>{{ $a->product->name }}<div class="small muted">{{ $a->product->category?->label() }}</div></td>
                            <td>{{ $a->placeName() }}</td>
                            <td>{{ $a->in_use_from->format('d.m.Y') }}</td>
                            <td class="num">{{ $money($r['price']) }}</td>
                            <td class="num">{{ rtrim(rtrim(number_format($r['rate'], 2, '.', ''), '0'), '.') }}</td>
                            <td class="num">{{ $money($r['accumulated']) }}</td>
                            <td class="num b">{{ $money($r['residual']) }}@if ($r['residual'] <= 0)<div><span class="badge b-gry">{{ __('Fully depreciated') }}</span></div>@endif</td>
                        </tr>
                    @empty
                        <tr><td colspan="8" class="empty">{{ __('Nothing to count yet. A device needs a purchase price, a put into use date and a rate: see Not counted.') }}</td></tr>
                    @endforelse
                </tbody>
            @else
                <thead><tr><th>{{ __('Serial number') }}</th><th>{{ __('Model') }}</th><th>{{ __('Location') }}</th><th>{{ __('What is missing') }}</th></tr></thead>
                <tbody>
                    @forelse ($rows as $a)
                        <tr>
                            <td><a class="mono b" href="{{ route('stock.show', $a) }}">{{ $a->serial ?? $a->inventory_number }}</a></td>
                            <td>{{ $a->product->name }}<div class="small muted">{{ $a->product->category?->label() }}</div></td>
                            <td>{{ $a->placeName() }}</td>
                            <td>{{ collect([
                                $a->purchase_price === null ? __('Purchase price') : null,
                                $a->in_use_from ? null : __('Put into use'),
                                app(\App\Services\Depreciation::class)->rate($a) === null ? __('Depreciation, % per year') : null,
                            ])->filter()->implode(', ') }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="4" class="empty">{{ __('Every device is counted.') }}</td></tr>
                    @endforelse
                </tbody>
            @endif
        </table>
    </div>
    @if (in_array($filters['tab'], ['devices', 'skipped'], true)){{ $rows->links() }}@endif
@endsection

@extends('layouts.app')

@section('title', __('Dashboard'))

@section('content')
    <div class="ph">
        <div>
            <h1>{{ __('Dashboard') }}</h1>
            <div class="sub">{{ __('Summary across your whole network') }}</div>
        </div>
        <div class="acts">
            @if ($supplier ?? false)
                @can('sales.manage')<a class="btn p" href="{{ route('sales.create') }}">＋ {{ __('New sale') }}</a>@endcan
            @else
                <a class="btn" title="{{ __('Coming soon') }}">⚒ {{ __('New service request') }}</a>
                @can('stock.manage')
                    <a class="btn p" href="{{ route('stock.create') }}">＋ {{ __('Receive devices') }}</a>
                @endcan
            @endif
        </div>
    </div>

    <div class="grid g5 mb16">
        @foreach ($kpis as $kpi)
            <div class="card kpi">
                <div class="l">{{ $kpi['label'] }}</div>
                <div class="v">{{ number_format($kpi['value'], 0, '.', ' ') }}</div>
            </div>
        @endforeach
    </div>

    <div class="grid g2 mb16">
        <div class="card">
            <h3>{{ __('Alerts') }}</h3>
            @forelse ($alerts as $alert)
                <div class="barrow"><span class="badge b-amb">!</span> {{ $alert }}</div>
            @empty
                <div class="muted">{{ __('No alerts. Everything is in order.') }}</div>
            @endforelse
        </div>

        @unless ($supplier ?? false)
        <div class="card">
            <h3>{{ __('Devices by status') }}</h3>
            @php($max = max(1, $byStatus->max() ?? 0))
            @forelse ($byStatus as $status => $total)
                <div class="barrow">
                    <div class="n">{{ __('status.'.$status) }}</div>
                    <div class="bar"><i style="width: {{ $total / $max * 100 }}%"></i></div>
                    <div class="c">{{ $total }}</div>
                </div>
            @empty
                <div class="muted">{{ __('No devices yet.') }}</div>
            @endforelse
        </div>
        @endunless
    </div>

    @unless ($supplier ?? false)
    <div class="ph" style="margin-bottom:10px">
        <h3 style="margin:0">{{ __('Recent movements') }}</h3>
    </div>
    <div class="tbl">
        <table>
            <thead>
                <tr>
                    <th>{{ __('Date') }}</th>
                    <th>{{ __('Type') }}</th>
                    <th>{{ __('Serial number') }}</th>
                    <th>{{ __('From') }}</th>
                    <th>{{ __('To') }}</th>
                    <th>{{ __('User') }}</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($recentMoves as $move)
                    <tr>
                        <td class="muted">{{ $move->created_at->format('d.m.Y H:i') }}</td>
                        <td><span class="badge b-acc">{{ $move->typeLabel() }}</span></td>
                        <td><a class="mono" href="{{ route('stock.show', $move->asset_id) }}">{{ $move->asset->serial }}</a> <span class="small muted">{{ $move->asset->product->name }}</span></td>
                        <td>{{ $move->fromName() }}</td>
                        <td>{{ $move->toName() }}</td>
                        <td class="muted">{{ $move->user?->name ?? '—' }}</td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="empty">{{ __('No movements yet.') }}</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    @endunless
@endsection

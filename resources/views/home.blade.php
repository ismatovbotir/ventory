@extends('layouts.app')

@section('title', __('Dashboard'))

@section('content')
    <div class="ph">
        <div>
            <h1>{{ __('Dashboard') }}</h1>
            <div class="sub">{{ __('Summary across your whole network') }}</div>
        </div>
        <div class="acts">
            @can('service.request')<a class="btn" href="{{ route('service.create') }}"><x-icon name="wrench" size="15" /> {{ __('New service request') }}</a>@endcan
            @can('stock.manage')
                <a class="btn p" href="{{ route('stock.create') }}"><x-icon name="plus" size="15" /> {{ __('Receive devices') }}</a>
            @endcan
        </div>
    </div>

    <div class="grid g5 mb16">
        @foreach ($kpis as $kpi)
            <a class="card kpi" href="{{ $kpi['url'] }}">
                <div class="l">{{ $kpi['label'] }}</div>
                <div class="v {{ ($kpi['tone'] ?? null) === 'red' ? 'red' : '' }}">{{ number_format($kpi['value'], 0, '.', ' ') }}</div>
            </a>
        @endforeach
    </div>

    <div class="grid g2 mb16">
        {{-- What needs attention today: each line opens the page to act on it. --}}
        <div class="card">
            <div class="between" style="margin-bottom:6px">
                <h3 style="margin:0">{{ __('Needs attention') }}</h3>
                @if ($todo)<span class="badge b-gry">{{ count($todo) }}</span>@endif
            </div>
            @if ($todo)
                <div class="todo">
                    @foreach ($todo as $line)
                        <a href="{{ $line['url'] }}" class="t-{{ $line['tone'] }}">
                            <span class="n">{{ $line['count'] }}</span>
                            <span>{{ $line['text'] }}</span>
                            <span class="go"><x-icon name="chevron-right" size="14" /></span>
                        </a>
                    @endforeach
                </div>
            @else
                <div class="todo-ok"><x-icon name="check-circle" size="18" /> {{ __('No alerts. Everything is in order.') }}</div>
            @endif
        </div>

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
    </div>

    <div class="between" style="margin-bottom:8px">
        <h3 style="margin:0">{{ __('Recent movements') }}</h3>
        @if (Route::has('movements.index'))<a class="small" href="{{ route('movements.index') }}">{{ __('Movement log') }} →</a>@endif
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
@endsection

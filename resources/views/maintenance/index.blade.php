@extends('layouts.app')

@section('title', __('Maintenance'))

@php($canRun = auth()->user()->can('maintenance.run'))

@php($me = auth()->user()->holding_id)

@section('content')
    <div class="ph">
        <div>
            <h1>{{ __('Maintenance') }}</h1>
            <div class="sub">{{ __('Periodic tests of installed devices') }}</div>
        </div>
        <div class="acts">
            <a class="btn" href="{{ route('mtemplates.index') }}">{{ __('Maintenance templates') }}</a>
        </div>
    </div>

    <div class="grid g3 mb16">
        <a class="card kpi" href="{{ route('maintenance.index', ['tab' => 'overdue', 'by' => $by]) }}"><div class="l">{{ __('Overdue') }}</div><div class="v {{ $counts['overdue'] ? 'red' : '' }}">{{ $counts['overdue'] }}</div></a>
        <a class="card kpi" href="{{ route('maintenance.index', ['tab' => 'soon', 'by' => $by]) }}"><div class="l">{{ __('Due within 14 days') }}</div><div class="v">{{ $counts['soon'] }}</div></a>
        <a class="card kpi" href="{{ route('maintenance.index', ['tab' => 'all', 'by' => $by]) }}"><div class="l">{{ __('All planned') }}</div><div class="v">{{ $counts['all'] }}</div></a>
    </div>

    <div class="tabs">
        @foreach (['overdue' => __('Overdue'), 'soon' => __('Due within 14 days'), 'all' => __('All planned'), 'summary' => __('Monthly summary'), 'reports' => __('Reports')] as $key => $label)
            <a href="{{ route('maintenance.index', ['tab' => $key, 'by' => $by]) }}" class="{{ $tab === $key ? 'on' : '' }}">{{ $label }}</a>
        @endforeach
    </div>

    @if ($tab === 'summary')
        <form method="GET" class="filters">
            <input type="hidden" name="tab" value="summary">
            <input type="month" name="month" value="{{ $month->format('Y-m') }}" max="{{ today()->format('Y-m') }}" aria-label="{{ __('Month') }}" onchange="this.form.submit()">
            @include('maintenance.by')
            <button type="submit" class="btn sm">{{ __('Show') }}</button>
        </form>
        @php($clients = $summary->contains(fn ($r) => $r['client'] !== null))
        @php($money = auth()->user()->can('service.partners') && $summary->sum('amount') > 0)
        @php($sum = fn ($n) => number_format($n, 0, '.', ' '))
        <div class="tbl">
            <table>
                <thead><tr>@if ($clients)<th>{{ __('Client') }}</th>@endif<th>{{ __('Branch') }}</th><th>{{ __('Performed by') }}</th><th class="num">{{ __('Planned') }}</th><th class="num">{{ __('Done') }}</th><th class="num">{{ __('Not done') }}</th><th class="num">{{ __('Failed') }}</th>@if ($money)<th class="num">{{ __('By agreement, sum') }}</th>@endif</tr></thead>
                <tbody>
                    @forelse ($summary as $r)
                        <tr>
                            @if ($clients)<td>{{ $r['client'] ?? '—' }}</td>@endif
                            <td>{{ $r['branch'] }}</td><td>{{ $r['performed_by'] }}</td>
                            <td class="num">{{ $r['planned'] }}</td><td class="num">{{ $r['done'] }}</td>
                            <td class="num {{ $r['not_done'] ? 'red b' : '' }}">{{ $r['not_done'] }}</td><td class="num {{ $r['failed'] ? 'red' : '' }}">{{ $r['failed'] }}</td>
                            @if ($money)<td class="num">{{ $r['amount'] ? $sum($r['amount']) : '—' }}</td>@endif
                        </tr>
                    @empty
                        <tr><td colspan="7" class="empty">{{ __('Nothing planned.') }}</td></tr>
                    @endforelse
                    @if ($summary->count() > 1)
                        <tr class="b"><td colspan="{{ $clients ? 3 : 2 }}">{{ __('Total') }}</td>@foreach (['planned', 'done', 'not_done', 'failed'] as $k)<td class="num">{{ $summary->sum($k) }}</td>@endforeach@if ($money)<td class="num">{{ $sum($summary->sum('amount')) }}</td>@endif</tr>
                    @endif
                </tbody>
            </table>
        </div>
        <p class="small muted">{{ __('Planned: tests due by days in the whole month. Tests by counter are only in Done. Past months are counted with today\'s devices and settings.') }}</p>
    @elseif ($tab === 'reports')
        @php($onVentory = $links->whereNotNull('center_holding_id'))
        @if ($onVentory->isNotEmpty())<form method="GET" class="filters"><input type="hidden" name="tab" value="reports">@include('maintenance.by', ['links' => $onVentory])</form>@endif
        <div class="tbl">
            <table>
                <thead><tr><th>{{ __('Date') }}</th><th>{{ __('Serial number') }}</th><th>{{ __('Model') }}</th><th>{{ __('Template') }}</th><th>{{ __('Branch') }}</th><th>{{ __('Performed by') }}</th><th>{{ __('Result') }}</th></tr></thead>
                <tbody>
                    @forelse ($reports as $r)
                        <tr>
                            <td><a href="{{ route('maintenance.report', $r) }}">{{ $r->created_at->format('d.m.Y H:i') }}</a></td>
                            <td><a class="mono" href="{{ route('stock.show', $r->asset) }}">{{ $r->asset->serial }}</a></td>
                            <td>{{ $r->asset->product->name }}</td>
                            <td>{{ $r->title() }}</td>
                            <td>{{ $r->branch?->name ?? '—' }}</td>
                            <td>{{ $r->performer_name }}@if ($r->performerHolding)<div class="small muted">{{ $r->performerHolding->name }}</div>@endif</td>
                            <td>@if ($r->passed)<span class="badge b-grn">{{ __('Passed') }}</span>@else<span class="badge b-red">{{ __('Failed') }}</span>@endif</td>
                        </tr>
                    @empty
                        <tr><td colspan="7" class="empty">{{ __('No reports yet.') }}</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        {{ $reports->links('partials.pagination') }}
    @else
        <form method="GET" class="filters">
            <input type="hidden" name="tab" value="{{ $tab }}">
            <input name="q" value="{{ $q }}" placeholder="{{ __('Serial number') }}" style="width:220px">
            @include('maintenance.by')
            <button type="submit" class="btn sm">{{ __('Search') }}</button>
            <span class="muted small">{{ __('Found') }}: {{ $rows->total() }}</span>
        </form>
        <div class="tbl">
            <table>
                <thead><tr><th>{{ __('Serial number') }}</th><th>{{ __('Model') }}</th><th>{{ __('Branch') }}</th><th>{{ __('Template') }}</th><th>{{ __('Last test') }}</th><th>{{ __('Due') }}</th><th>{{ __('Performed by') }}</th><th></th></tr></thead>
                <tbody>
                    @forelse ($rows as $row)
                        <tr>
                            <td><a class="mono" href="{{ route('stock.show', $row['asset']) }}">{{ $row['asset']->serial }}</a></td>
                            <td>{{ $row['asset']->product->name }}</td>
                            <td>{{ $row['asset']->placeName() }}@if ($row['asset']->holding_id !== $me)<div class="small muted">{{ $row['asset']->holding?->name }}</div>@endif</td>
                            <td>{{ $row['template']->label() }}<div class="small muted">{{ $row['template']->intervalLabel() }}</div></td>
                            <td class="muted">
                                @if ($row['last'])
                                    {{ $row['last']->created_at->format('d.m.Y') }}
                                    @unless ($row['last']->passed)<span class="badge b-red">{{ __('Failed') }}</span>@endunless
                                @else
                                    {{ __('Never') }}
                                @endif
                            </td>
                            @include('maintenance.due', ['row' => $row])
                            <td>@if ($a = $row['agreement']){{ $a->centerName() }}<div class="small muted">№ {{ $a->number }}, {{ __('until :date', ['date' => $a->ends_on->format('d.m.Y')]) }}</div>@else{{ __('In-house') }}@endif</td>
                            <td style="text-align:right">
                                {{-- Another company's test can still be run here, but isn't ours to do. --}}
                                @if ($canRun)<a class="btn sm {{ ! $row['agreement'] || $row['agreement']->center_holding_id === $me ? 'p' : '' }}" href="{{ route('maintenance.create', [$row['asset'], $row['template']]) }}">{{ __('Run test') }}</a>@endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="8" class="empty">{{ $tab === 'overdue' ? __('Nothing is overdue.') : __('Nothing planned.') }}</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        {{ $rows->links('partials.pagination') }}
    @endif
@endsection

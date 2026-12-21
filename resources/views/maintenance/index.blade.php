@extends('layouts.app')

@section('title', __('Maintenance'))

@php($canRun = auth()->user()->can('maintenance.run'))

@section('content')
    <div class="ph">
        <div>
            <h1>{{ __('Maintenance') }}</h1>
            <div class="sub">{{ __('Periodic tests of installed devices') }}</div>
        </div>
        <div class="acts">
            <a class="btn" href="{{ route('mtemplates.index') }}">{{ __('Maintenance templates') }}</a>
            <a class="btn" href="{{ route('tools.index') }}">{{ __('Test tools') }}</a>
        </div>
    </div>

    <div class="grid g3 mb16">
        <a class="card kpi" href="{{ route('maintenance.index', ['tab' => 'overdue']) }}"><div class="l">{{ __('Overdue') }}</div><div class="v {{ $counts['overdue'] ? 'red' : '' }}">{{ $counts['overdue'] }}</div></a>
        <a class="card kpi" href="{{ route('maintenance.index', ['tab' => 'soon']) }}"><div class="l">{{ __('Due within 14 days') }}</div><div class="v">{{ $counts['soon'] }}</div></a>
        <a class="card kpi" href="{{ route('maintenance.index', ['tab' => 'all']) }}"><div class="l">{{ __('All planned') }}</div><div class="v">{{ $counts['all'] }}</div></a>
    </div>

    <div class="tabs">
        @foreach (['overdue' => __('Overdue'), 'soon' => __('Due within 14 days'), 'all' => __('All planned'), 'reports' => __('Reports')] as $key => $label)
            <a href="{{ route('maintenance.index', ['tab' => $key]) }}" class="{{ $tab === $key ? 'on' : '' }}">{{ $label }}</a>
        @endforeach
    </div>

    @if ($tab === 'reports')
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
                            <td>{{ $r->performer_name }}</td>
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
            <button type="submit" class="btn sm">{{ __('Search') }}</button>
            <span class="muted small">{{ __('Found') }}: {{ $rows->total() }}</span>
        </form>
        <div class="tbl">
            <table>
                <thead><tr><th>{{ __('Serial number') }}</th><th>{{ __('Model') }}</th><th>{{ __('Branch') }}</th><th>{{ __('Template') }}</th><th>{{ __('Last test') }}</th><th>{{ __('Due') }}</th><th></th></tr></thead>
                <tbody>
                    @forelse ($rows as $row)
                        <tr>
                            <td><a class="mono" href="{{ route('stock.show', $row['asset']) }}">{{ $row['asset']->serial }}</a></td>
                            <td>{{ $row['asset']->product->name }}</td>
                            <td>{{ $row['asset']->placeName() }}</td>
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
                            <td style="text-align:right">
                                @if ($canRun)<a class="btn sm p" href="{{ route('maintenance.create', [$row['asset'], $row['template']]) }}">{{ __('Run test') }}</a>@endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="7" class="empty">{{ $tab === 'overdue' ? __('Nothing is overdue.') : __('Nothing planned.') }}</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        {{ $rows->links('partials.pagination') }}
    @endif
@endsection

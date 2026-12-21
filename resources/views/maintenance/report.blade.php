@extends('layouts.app')

@section('title', __('Maintenance report'))

@section('content')
    <div class="ph">
        <div>
            <h1>{{ $report->title() }}</h1>
            <div class="sub">{{ __('Maintenance report') }} · {{ $report->created_at->format('d.m.Y H:i') }}</div>
        </div>
        <div class="acts no-print">
            @if ($report->passed)<span class="badge b-grn">{{ __('Passed') }}</span>@else<span class="badge b-red">{{ __('Failed') }}</span>@endif
            @if (! $report->passed && $report->holding_id === auth()->user()->holding_id)
                @can('parts.replace')<a class="btn p" href="{{ route('parts.create', [$report->asset, 'report' => $report->id]) }}">⛭ {{ __('Replace part') }}</a>@endcan
            @endif
            <button type="button" class="btn" onclick="window.print()">⎙ {{ __('Print') }}</button>
            <a class="btn" href="{{ route('stock.show', $report->asset) }}">← {{ __('Device') }}</a>
        </div>
    </div>

    <div class="card mb16">
        <div class="kv" style="margin:0">
            <div>{{ __('Device') }}</div><div><span class="mono">{{ $report->asset->serial }}</span> · {{ $report->asset->product->name }} · {{ $report->asset->inventory_number }}</div>
            <div>{{ __('Branch') }}</div><div>{{ $report->branch?->name ?? '—' }}</div>
            <div>{{ __('Result') }}</div><div class="b {{ $report->passed ? '' : 'red' }}">{{ $report->passed ? __('Passed') : __('Failed') }}</div>
            @if ($report->counter_value !== null)<div>{{ __('Counter reading') }}</div><div>{{ $report->counter_value + 0 }} {{ $report->template['counter_unit'] ?? '' }}</div>@endif
            @if (! empty($report->template['reference']))<div>{{ __('Reference') }}</div><div>{{ $report->template['reference'] }}</div>@endif
            @if ($report->comment)<div>{{ __('Comment') }}</div><div>{{ $report->comment }}</div>@endif
        </div>
    </div>

    <div class="tbl">
        <table>
            <thead><tr><th>#</th><th>{{ __('Step') }}</th><th>{{ __('Value') }}</th><th>{{ __('Allowed') }}</th><th>{{ __('Instrument') }}</th><th>{{ __('Result') }}</th></tr></thead>
            <tbody>
                @foreach ($report->results as $r)
                    <tr>
                        <td class="muted">{{ $r->position }}</td>
                        <td>{{ $r->label() }}</td>
                        <td>
                            @if ($r->type === 'check') {{ $r->value === 'yes' ? __('Yes') : __('No') }}
                            @elseif ($r->type === 'photo' && $r->photoUrl()) <a href="{{ $r->photoUrl() }}" target="_blank"><img src="{{ $r->photoUrl() }}" alt="" style="max-height:80px;border-radius:6px"></a>
                            @else {{ $r->value ?? '—' }} {{ in_array($r->type, ['measure', 'count'], true) ? $r->unit : '' }}
                            @endif
                        </td>
                        <td class="muted small">@if (in_array($r->type, ['measure', 'count'], true)){{ $r->min !== null ? $r->min + 0 : '…' }} – {{ $r->max !== null ? $r->max + 0 : '…' }} {{ $r->unit }}@endif</td>
                        <td class="small">{{ $r->toolUnit?->label() }}@if ($r->toolUnit?->certificate_number)<div class="muted">№ {{ $r->toolUnit->certificate_number }}</div>@endif</td>
                        <td>
                            @if ($r->passed === true)<span class="badge b-grn">✓</span>
                            @elseif ($r->passed === false)<span class="badge b-red">✗</span>
                            @else <span class="muted">—</span>
                            @endif
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>

    <div class="sign">
        <div>{{ __('Performed by') }}: <b>{{ $report->performer_name }}</b>@if ($report->performer_holding_id) · {{ \App\Models\Holding::whereKey($report->performer_holding_id)->value('name') }}@endif<div class="small muted">{{ $report->created_at->format('d.m.Y H:i') }}</div></div>
        <div>{{ __('Responsible at the branch') }}: <b>{{ $report->branch_responsible ?? '—' }}</b></div>
    </div>
@endsection

@extends('layouts.app')

@section('title', __('Corrections'))

@section('content')
    <div class="ph">
        <div>
            <h1>{{ __('Corrections') }}</h1>
            <div class="sub">{{ __('Opening balance of the devices you already have, and write-off of missing devices') }}</div>
        </div>
        @can('stock.correct')
            <div class="acts">
                <a class="btn" href="{{ route('corrections.import') }}"><x-icon name="upload" size="15" /> {{ __('Load from Excel') }}</a>
                <a class="btn" href="{{ route('corrections.create', ['type' => 'writeoff']) }}">＋ {{ __('correction.writeoff') }}</a>
                <a class="btn p" href="{{ route('corrections.create', ['type' => 'opening']) }}">＋ {{ __('correction.opening') }}</a>
            </div>
        @endcan
    </div>

    <form method="GET" class="filters">
        <select name="type" onchange="this.form.submit()" aria-label="{{ __('Type') }}">
            <option value="">{{ __('All types') }}</option>
            @foreach (\App\Models\StockCorrection::TYPES as $t)<option value="{{ $t }}" @selected(($filters['type'] ?? null) === $t)>{{ __('correction.'.$t) }}</option>@endforeach
        </select>
        <select name="status" onchange="this.form.submit()" aria-label="{{ __('Status') }}">
            <option value="">{{ __('All statuses') }}</option>
            @foreach (['draft', 'posted'] as $st)<option value="{{ $st }}" @selected(($filters['status'] ?? null) === $st)>{{ __('receipt.'.$st) }}</option>@endforeach
        </select>
    </form>

    <div class="tbl">
        <table>
            <thead><tr><th>{{ __('Document') }}</th><th>{{ __('Type') }}</th><th>{{ __('Status') }}</th><th>{{ __('Date') }}</th><th>{{ __('Devices') }}</th><th>{{ __('Comment') }}</th><th>{{ __('Who') }}</th><th></th></tr></thead>
            <tbody>
                @forelse ($corrections as $c)
                    <tr>
                        <td><a class="b mono" href="{{ route('corrections.show', $c) }}">{{ $c->code() }}</a></td>
                        <td>{{ $c->typeLabel() }}</td>
                        <td><span class="badge {{ $c->isDraft() ? 'b-amb' : 'b-grn' }}">{{ __('receipt.'.$c->status) }}</span></td>
                        <td>{{ $c->date->format('d.m.Y') }}</td>
                        <td>{{ $c->isDraft() ? count($c->lines ?? []) : $c->lines_count }}</td>
                        <td class="small muted">{{ $c->comment }}</td>
                        <td class="small">{{ $c->user?->name }}</td>
                        <td>@if ($c->isDraft())@can('stock.correct')<a class="btn sm" href="{{ route('corrections.edit', $c) }}">{{ __('Edit') }}</a>@endcan @endif</td>
                    </tr>
                @empty
                    <tr><td colspan="8" class="empty">{{ __('No corrections yet. Start with an opening balance of the equipment you already have.') }}</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    {{ $corrections->links('partials.pagination') }}
@endsection

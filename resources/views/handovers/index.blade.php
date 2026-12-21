@extends('layouts.app')

@section('title', __('Handover'))

@section('content')
    <div class="ph">
        <div>
            <h1>{{ __('Handover') }}</h1>
            <div class="sub">{{ __('Give devices to a person, take them back or pass them on.') }}</div>
        </div>
        @can('handovers.manage')
            <div class="acts">
                <a class="btn" href="{{ route('handovers.create', ['type' => 'return']) }}">{{ __('handover.return') }}</a>
                <a class="btn" href="{{ route('handovers.create', ['type' => 'assign']) }}">{{ __('handover.assign') }}</a>
                <a class="btn p" href="{{ route('handovers.create', ['type' => 'give']) }}">＋ {{ __('handover.give') }}</a>
            </div>
        @endcan
    </div>

    <form method="GET" class="filters">
        <select name="status" onchange="this.form.submit()" aria-label="{{ __('Status') }}">
            <option value="">{{ __('All statuses') }}</option>
            @foreach (\App\Models\Handover::STATUSES as $s)<option value="{{ $s }}" @selected(($filters['status'] ?? null) === $s)>{{ __('handover.'.$s) }}</option>@endforeach
        </select>
        <select name="type" onchange="this.form.submit()" aria-label="{{ __('Type') }}">
            <option value="">{{ __('All types') }}</option>
            @foreach (\App\Models\Handover::TYPES as $t)<option value="{{ $t }}" @selected(($filters['type'] ?? null) === $t)>{{ __('handover.'.$t) }}</option>@endforeach
        </select>
        <select name="employee" onchange="this.form.submit()" aria-label="{{ __('Employee') }}">
            <option value="">{{ __('All employees') }}</option>
            @foreach ($employees as $e)<option value="{{ $e->id }}" @selected(($filters['employee'] ?? null) === $e->id)>{{ $e->label() }}</option>@endforeach
        </select>
    </form>

    <div class="tbl">
        <table>
            <thead><tr><th>{{ __('Document') }}</th><th>{{ __('Type') }}</th><th>{{ __('Status') }}</th><th>{{ __('Employee') }}</th><th>{{ __('From') }}</th><th>{{ __('To') }}</th><th>{{ __('Devices') }}</th><th>{{ __('Who') }}</th></tr></thead>
            <tbody>
                @forelse ($docs as $d)
                    <tr>
                        <td><a class="b mono" href="{{ route('handovers.show', $d) }}">{{ $d->code() }}</a><div class="small muted">{{ $d->created_at->format('d.m.Y H:i') }}</div></td>
                        <td>{{ __('handover.'.$d->type) }}</td>
                        <td><span class="badge {{ \App\Models\Handover::BADGES[$d->status] }}">{{ __('handover.'.$d->status) }}</span></td>
                        <td>{{ $d->employee?->label() }}</td>
                        <td>{{ $d->fromName() }}</td>
                        <td>{{ $d->toName() }}</td>
                        <td>{{ $d->items_count }}</td>
                        <td class="small">{{ $d->user?->name }}</td>
                    </tr>
                @empty
                    <tr><td colspan="8" class="empty">{{ __('No handovers yet.') }}</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    {{ $docs->links('partials.pagination') }}
@endsection

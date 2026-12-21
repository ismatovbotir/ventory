@extends('layouts.app')

@section('title', __('Movement log'))

@section('content')
    <div class="ph">
        <div>
            <h1>{{ __('Movement log') }}</h1>
            <div class="sub">{{ __('Every receive, transfer, issue, return and write-off') }}</div>
        </div>
    </div>

    <form method="GET" class="filters">
        <input name="q" value="{{ $filters['q'] ?? '' }}" placeholder="{{ __('Serial or inventory number') }}" style="width:260px">
        <select name="type" onchange="this.form.submit()" aria-label="{{ __('Type') }}">
            <option value="">{{ __('All types') }}</option>
            @foreach ($types as $type)
                <option value="{{ $type }}" @selected(($filters['type'] ?? '') === $type)>{{ __('move.'.$type) }}</option>
            @endforeach
        </select>
        <button type="submit" class="btn sm">{{ __('Search') }}</button>
        <span class="muted small">{{ __('Found') }}: {{ $movements->total() }}</span>
    </form>

    <div class="tbl">
        <table>
            <thead>
                <tr><th>{{ __('Date') }}</th><th>{{ __('Type') }}</th><th>{{ __('Serial number') }}</th><th>{{ __('Model') }}</th><th>{{ __('From') }}</th><th>{{ __('To') }}</th><th>{{ __('User') }}</th></tr>
            </thead>
            <tbody>
                @forelse ($movements as $move)
                    <tr>
                        <td class="small">{{ $move->created_at->format('d.m.Y H:i') }}</td>
                        <td>
                            {{ $move->typeLabel() }}
                            @if ($move->reason)<span class="badge b-gry">{{ __('return.'.$move->reason) }}</span>@endif
                            @if ($move->comment)<div class="small muted">{{ $move->comment }}</div>@endif
                        </td>
                        <td><a class="mono" href="{{ route('stock.show', $move->asset_id) }}">{{ $move->asset->serial }}</a></td>
                        <td>{{ $move->asset->product->name }}</td>
                        <td>{{ $move->fromName() }}</td>
                        <td>{{ $move->toName() }}@if ($move->toEmployee)<div class="small muted">☺ {{ $move->toEmployee->name }}</div>@endif</td>
                        <td class="small">{{ $move->user?->name ?? '—' }}</td>
                    </tr>
                @empty
                    <tr><td colspan="7" class="empty">{{ __('No movements yet.') }}</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>

    {{ $movements->links('partials.pagination') }}
@endsection

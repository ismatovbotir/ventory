@extends('layouts.app')

@section('title', __('Tenders'))

@section('content')
    <div class="ph">
        <div>
            <h1>{{ __('Tenders') }}</h1>
            <div class="sub">{{ __('Invite your suppliers to a tender, compare their offers and choose a supplier for each line.') }}</div>
        </div>
        <div class="acts"><a class="btn p" href="{{ route('tenders.create') }}"><x-icon name="plus" size="15" /> {{ __('New tender') }}</a></div>
    </div>

    <form method="GET" class="filters">
        <select name="status" onchange="this.form.submit()" aria-label="{{ __('Status') }}">
            <option value="">{{ __('All statuses') }}</option>
            @foreach (\App\Models\Tender::STATUSES as $s)<option value="{{ $s }}" @selected(($filters['status'] ?? null) === $s)>{{ __('tender.'.$s) }}</option>@endforeach
        </select>
    </form>

    <div class="tbl">
        <table>
            <thead><tr><th>№</th><th>{{ __('Status') }}</th><th>{{ __('Date') }}</th><th>{{ __('Reply by') }}</th><th>{{ __('Models') }}</th><th>{{ __('Consumables') }}</th><th>{{ __('Services') }}</th><th>{{ __('Offers') }}</th></tr></thead>
            <tbody>
                @forelse ($requests as $r)
                    <tr>
                        <td><a class="b mono" href="{{ route('tenders.show', $r) }}">{{ $r->code() }}</a></td>
                        <td><span class="badge {{ \App\Models\Tender::BADGES[$r->status] }}">{{ __('tender.'.$r->status) }}</span></td>
                        <td>{{ ($r->sent_at ?? $r->created_at)->format('d.m.Y') }}</td>
                        <td>{{ $r->reply_by?->format('d.m.Y') ?? '—' }}</td>
                        <td>{{ count($r->lines) ?: '—' }}</td>
                        <td>{{ count($r->goods) ?: '—' }}</td>
                        <td>{{ count($r->services ?? []) ?: '—' }}</td>
                        <td>@if ($r->offers_count){{ $r->answered_count }} / {{ $r->offers_count }}@else — @endif</td>
                    </tr>
                @empty
                    <tr><td colspan="8" class="empty">{{ __('No tenders yet.') }}</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    {{ $requests->links('partials.pagination') }}
@endsection

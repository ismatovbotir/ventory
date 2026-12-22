@extends('layouts.app')

@section('title', __('Price requests'))

@section('content')
    <div class="ph">
        <div>
            <h1>{{ __('Price requests') }}</h1>
            <div class="sub">{{ __('Ask your suppliers for prices, compare their offers and choose a supplier for each line.') }}</div>
        </div>
        <div class="acts"><a class="btn p" href="{{ route('price-requests.create') }}">＋ {{ __('New price request') }}</a></div>
    </div>

    <form method="GET" class="filters">
        <select name="status" onchange="this.form.submit()" aria-label="{{ __('Status') }}">
            <option value="">{{ __('All statuses') }}</option>
            @foreach (\App\Models\PriceRequest::STATUSES as $s)<option value="{{ $s }}" @selected(($filters['status'] ?? null) === $s)>{{ __('pr.'.$s) }}</option>@endforeach
        </select>
    </form>

    <div class="tbl">
        <table>
            <thead><tr><th>№</th><th>{{ __('Status') }}</th><th>{{ __('Date') }}</th><th>{{ __('Reply by') }}</th><th>{{ __('Models') }}</th><th>{{ __('Consumables') }}</th><th>{{ __('Offers') }}</th></tr></thead>
            <tbody>
                @forelse ($requests as $r)
                    <tr>
                        <td><a class="b mono" href="{{ route('price-requests.show', $r) }}">{{ $r->code() }}</a></td>
                        <td><span class="badge {{ \App\Models\PriceRequest::BADGES[$r->status] }}">{{ __('pr.'.$r->status) }}</span></td>
                        <td>{{ ($r->sent_at ?? $r->created_at)->format('d.m.Y') }}</td>
                        <td>{{ $r->reply_by?->format('d.m.Y') ?? '—' }}</td>
                        <td>{{ count($r->lines) ?: '—' }}</td>
                        <td>{{ count($r->goods) ?: '—' }}</td>
                        <td>@if ($r->offers_count){{ $r->answered_count }} / {{ $r->offers_count }}@else — @endif</td>
                    </tr>
                @empty
                    <tr><td colspan="7" class="empty">{{ __('No price requests yet.') }}</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    {{ $requests->links('partials.pagination') }}
@endsection

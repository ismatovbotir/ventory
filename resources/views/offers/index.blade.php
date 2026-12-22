@extends('layouts.app')

@section('title', __('Offers'))

@section('content')
    <div class="ph">
        <div>
            <h1>{{ __('Offers') }}</h1>
            <div class="sub">{{ __('Price requests from your clients. Offer your products with two prices; the client picks a supplier for each line.') }}</div>
        </div>
    </div>

    <form method="GET" class="filters">
        <select name="status" onchange="this.form.submit()" aria-label="{{ __('Status') }}">
            <option value="">{{ __('All statuses') }}</option>
            @foreach (\App\Models\Offer::STATUSES as $s)<option value="{{ $s }}" @selected(($filters['status'] ?? null) === $s)>{{ __('offer.'.$s) }}</option>@endforeach
        </select>
    </form>

    <div class="tbl">
        <table>
            <thead><tr><th>№</th><th>{{ __('Status') }}</th><th>{{ __('Client') }}</th><th>{{ __('Request') }}</th><th>{{ __('Reply by') }}</th><th>{{ __('Lines') }}</th><th>{{ __('Amount') }}</th></tr></thead>
            <tbody>
                @forelse ($offers as $o)
                    <tr>
                        <td><a class="b mono" href="{{ route('offers.show', $o) }}">{{ $o->code() }}</a></td>
                        <td><span class="badge {{ \App\Models\Offer::BADGES[$o->status] }}">{{ __('offer.'.$o->status) }}</span></td>
                        <td>{{ $o->buyerName() }}</td>
                        <td class="mono">{{ $o->request['code'] }}</td>
                        <td>{{ filled($o->request['reply_by']) ? \Illuminate\Support\Carbon::parse($o->request['reply_by'])->format('d.m.Y') : '—' }}</td>
                        <td>{{ count($o->offeredKeys()) }} / {{ count($o->request['lines']) + count($o->request['goods']) }}</td>
                        <td>{{ $o->status === 'accepted' ? number_format($o->chosenTotal(), 0, '.', ' ') : '—' }}</td>
                    </tr>
                @empty
                    <tr><td colspan="7" class="empty">{{ __('No price requests yet. Your connected clients can ask you for prices.') }}</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    {{ $offers->links('partials.pagination') }}
@endsection

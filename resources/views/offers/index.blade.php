@extends('layouts.app')

@section('title', __('Offers'))

@section('content')
    <div class="ph">
        <div>
            <h1>{{ __('Offers') }}</h1>
            <div class="sub">{{ __('Tenders from your clients. Offer your products and services with two prices; the client picks a supplier for each line.') }}</div>
        </div>
        <div class="acts"><a class="btn" href="{{ route('companies.reviews', auth()->user()->holding_id) }}">★ {{ __('Your ratings') }}</a></div>
    </div>

    @if ($open->isNotEmpty())
        <div class="card mb16">
            <h3>{{ __('Open tenders') }} <span class="muted">{{ $open->count() }}</span></h3>
            <div class="tbl"><table>
                <thead><tr><th>№</th><th>{{ __('Models') }}</th><th>{{ __('Consumables') }}</th><th>{{ __('Services') }}</th><th>{{ __('Reply by') }}</th><th></th></tr></thead>
                <tbody>
                    @foreach ($open as $t)
                        <tr>
                            <td><a class="b mono" href="{{ route('open-tenders.show', $t) }}">{{ $t->code() }}</a></td>
                            <td>{{ count($t->lines ?? []) ?: '—' }}</td><td>{{ count($t->goods ?? []) ?: '—' }}</td><td>{{ count($t->services ?? []) ?: '—' }}</td>
                            <td>{{ $t->reply_by?->format('d.m.Y') ?? '—' }}</td>
                            <td><form method="POST" action="{{ route('open-tenders.answer', $t) }}">@csrf<button type="submit" class="btn sm p">{{ __('Make an offer') }}</button></form></td>
                        </tr>
                    @endforeach
                </tbody>
            </table></div>
        </div>
    @endif

    <form method="GET" class="filters">
        <select name="status" onchange="this.form.submit()" aria-label="{{ __('Status') }}">
            <option value="">{{ __('All statuses') }}</option>
            @foreach (\App\Models\Offer::STATUSES as $s)<option value="{{ $s }}" @selected(($filters['status'] ?? null) === $s)>{{ __('offer.'.$s) }}</option>@endforeach
        </select>
    </form>

    <div class="tbl">
        <table>
            <thead><tr><th>№</th><th>{{ __('Status') }}</th><th>{{ __('Client') }}</th><th>{{ __('Tender') }}</th><th>{{ __('Reply by') }}</th><th>{{ __('Lines') }}</th><th>{{ __('Amount') }}</th></tr></thead>
            <tbody>
                @forelse ($offers as $o)
                    <tr>
                        <td><a class="b mono" href="{{ route('offers.show', $o) }}">{{ $o->code() }}</a></td>
                        <td><span class="badge {{ \App\Models\Offer::BADGES[$o->status] }}">{{ __('offer.'.$o->status) }}</span></td>
                        <td>{{ $o->buyerName() }}</td>
                        <td class="mono">{{ $o->request['code'] }}</td>
                        <td>{{ filled($o->request['reply_by']) ? \Illuminate\Support\Carbon::parse($o->request['reply_by'])->format('d.m.Y') : '—' }}</td>
                        <td>{{ count($o->offeredKeys()) }} / {{ count($o->request['lines']) + count($o->request['goods']) + count($o->request['services'] ?? []) }}</td>
                        <td>{{ $o->status === 'accepted' ? number_format($o->chosenTotal(), 0, '.', ' ') : '—' }}</td>
                    </tr>
                @empty
                    <tr><td colspan="7" class="empty">{{ __('No tenders yet. Your connected clients can invite you to their tenders.') }}</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    {{ $offers->links('partials.pagination') }}
@endsection

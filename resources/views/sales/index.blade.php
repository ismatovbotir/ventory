{{-- One list for both sides: $buying = the client's Purchases, else the seller's Sales. --}}
@extends('layouts.app')

@php
    $title = $buying ? __('Incoming sales') : __('Sales documents');
    $route = $buying ? 'purchases' : 'sales';
@endphp

@section('title', $title)

@section('content')
    <div class="ph">
        <div>
            <h1>{{ $title }}</h1>
            <div class="sub">{{ $buying ? __('Sales that suppliers sent to your company. Accept one, and its devices and consumables are in your warehouse.') : __('Sell to a client on Ventory: enter the serial numbers and send the document. The client accepts or rejects it.') }}</div>
        </div>
        @unless ($buying)<div class="acts"><a class="btn p" href="{{ route('sales.create') }}"><x-icon name="plus" size="15" /> {{ __('New sale') }}</a></div>@endunless
    </div>

    @if ($buying && \App\Services\TelegramBot::configured())
        <div class="card mb16" style="display:flex;gap:12px;align-items:center;flex-wrap:wrap">
            @include('partials.telegram-connect')
            <a class="small" href="{{ route('company.edit') }}#telegram">{{ __('Who gets which message') }}</a>
        </div>
    @endif

    <form method="GET" class="filters">
        <select name="status" onchange="this.form.submit()" aria-label="{{ __('Status') }}">
            <option value="">{{ __('All statuses') }}</option>
            @foreach (\App\Models\Sale::STATUSES as $s)
                @continue($buying && $s === 'draft')
                <option value="{{ $s }}" @selected(($filters['status'] ?? null) === $s)>{{ __('sale.'.$s) }}</option>
            @endforeach
        </select>
    </form>

    <div class="tbl">
        <table>
            <thead><tr><th>№</th><th>{{ __('Status') }}</th><th>{{ __('Date') }}</th><th>{{ $buying ? __('Seller') : __('Client') }}</th><th>{{ __('Invoice number') }}</th><th>{{ __('Devices') }}</th><th>{{ __('Consumables') }}</th><th>{{ __('Amount') }}</th></tr></thead>
            <tbody>
                @forelse ($sales as $s)
                    <tr>
                        <td><a class="b mono" href="{{ route($route.'.show', $s) }}">{{ $s->code() }}</a></td>
                        <td><span class="badge {{ \App\Models\Sale::BADGES[$s->status] }}">{{ __('sale.'.$s->status) }}</span></td>
                        <td>{{ $s->date->format('d.m.Y') }}</td>
                        <td>{{ $buying ? $s->sellerName() : $s->buyerName() }}</td>
                        <td>{{ $s->invoice_number ?? '—' }}</td>
                        <td>{{ count($s->lines) ?: '—' }}</td>
                        <td>{{ count($s->goods) ?: '—' }}</td>
                        <td>{{ $s->total() ? number_format($s->total(), 0, '.', ' ') : '—' }}</td>
                    </tr>
                @empty
                    <tr><td colspan="8" class="empty">{{ $buying ? __('No incoming sales yet. A supplier needs your INN to send you a sale.') : __('No sales yet.') }}</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    {{ $sales->links('partials.pagination') }}
@endsection

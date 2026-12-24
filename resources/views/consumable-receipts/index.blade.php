@extends('layouts.app')

@section('title', __('Consumable receipts'))

@php($canManage = auth()->user()->can('stock.manage'))

@section('content')
    <div class="ph">
        <div>
            <h1>{{ __('Consumable receipts') }}</h1>
            <div class="sub">{{ __('Deliveries of labels, receipt paper and ribbons into warehouses') }}</div>
        </div>
        @if ($canManage)<div class="acts"><a class="btn p" href="{{ route('consumable-receipts.create') }}"><x-icon name="plus" size="15" /> {{ __('Receive consumables') }}</a></div>@endif
    </div>

    <form method="GET" class="filters">
        <select name="status" onchange="this.form.submit()" aria-label="{{ __('Status') }}">
            <option value="">{{ __('All statuses') }}</option>
            @foreach (['draft', 'posted'] as $s)<option value="{{ $s }}" @selected(($filters['status'] ?? '') === $s)>{{ __('receipt.'.$s) }}</option>@endforeach
        </select>
        <select name="warehouse" onchange="this.form.submit()" aria-label="{{ __('Warehouse') }}">
            <option value="">{{ __('All warehouses') }}</option>
            @foreach ($warehouses as $w)<option value="{{ $w->id }}" @selected(($filters['warehouse'] ?? '') === $w->id)>{{ $w->name }}</option>@endforeach
        </select>
        <input name="q" value="{{ $filters['q'] ?? '' }}" placeholder="{{ __('Number, invoice or INN') }}" style="width:220px">
        <button type="submit" class="btn sm">{{ __('Search') }}</button>
    </form>

    <div class="tbl">
        <table>
            <thead>
                <tr><th>№</th><th>{{ __('Status') }}</th><th>{{ __('Date') }}</th><th>{{ __('Warehouse') }}</th><th>{{ __('Supplier INN') }}</th><th>{{ __('Invoice number') }}</th><th>{{ __('Lines') }}</th><th>{{ __('Amount') }}</th><th>{{ __('User') }}</th><th></th></tr>
            </thead>
            <tbody>
                @forelse ($receipts as $r)
                    <tr>
                        <td><a class="b" href="{{ route('consumable-receipts.show', $r) }}">{{ $r->code() }}</a></td>
                        <td><span class="badge {{ $r->isDraft() ? 'b-amb' : 'b-grn' }}">{{ __('receipt.'.$r->status) }}</span></td>
                        <td>{{ $r->date->format('d.m.Y') }}</td>
                        <td><x-place-link :location="$r->warehouse" /></td>
                        <td class="mono">{{ $r->supplier_inn ?? '—' }}</td>
                        <td>{{ $r->invoice_number ?? '—' }}</td>
                        <td class="b">{{ count($r->lines) }}</td>
                        <td>{{ $r->total() ? number_format($r->total(), 0, '.', ' ') : '—' }}</td>
                        <td class="muted">{{ $r->user->name }}</td>
                        <td style="text-align:right">@if ($canManage && $r->isDraft())<a class="btn sm" href="{{ route('consumable-receipts.edit', $r) }}">{{ __('Edit') }}</a>@endif</td>
                    </tr>
                @empty
                    <tr><td colspan="10" class="empty">{{ __('No receipts yet.') }}</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    {{ $receipts->links('partials.pagination') }}
@endsection

@extends('layouts.app')

@section('title', $receipt->code())

@section('content')
    <div class="ph">
        <div>
            <h1>{{ __('Consumable receipt') }} {{ $receipt->code() }} <span class="badge {{ $receipt->isDraft() ? 'b-amb' : 'b-grn' }}">{{ __('receipt.'.$receipt->status) }}</span></h1>
            <div class="sub">{{ $receipt->date->format('d.m.Y') }} · <x-place-link :location="$receipt->warehouse" /></div>
        </div>
        <div class="acts no-print">
            @can('stock.manage')
                @if ($receipt->isDraft())
                    <form method="POST" action="{{ route('consumable-receipts.destroy', $receipt) }}">@csrf @method('DELETE')<button type="submit" class="btn">{{ __('Delete draft') }}</button></form>
                    <a class="btn" href="{{ route('consumable-receipts.edit', $receipt) }}">{{ __('Edit') }}</a>
                    <form method="POST" action="{{ route('consumable-receipts.post', $receipt) }}">@csrf<button type="submit" class="btn p">{{ __('Post') }}</button></form>
                @elseif (! $receipt->sale)
                    <form method="POST" action="{{ route('consumable-receipts.unpost', $receipt) }}">@csrf<button type="submit" class="btn" title="{{ __('Possible only while the delivered quantities are still in that warehouse.') }}"><x-icon name="undo" size="15" /> {{ __('Return to draft') }}</button></form>
                @endif
            @endcan
            @if ($receipt->sale && auth()->user()->can('stock.manage'))<a class="btn" href="{{ route('purchases.show', $receipt->sale) }}">{{ __('Incoming sale') }} {{ $receipt->sale->code() }}</a>@endif
            <button type="button" class="btn" onclick="window.print()"><x-icon name="printer" size="15" /> {{ __('Print') }}</button>
            <a class="btn" href="{{ route('consumable-receipts.index') }}"><x-icon name="arrow-left" size="15" /> {{ __('Consumable receipts') }}</a>
        </div>
    </div>
    <x-doc-steps :steps="['draft' => __('receipt.draft'), 'posted' => __('receipt.posted')]" :current="$receipt->status" />

    @foreach ($errors->all() as $message)<div class="flash err">{{ $message }}</div>@endforeach
    @if ($receipt->isDraft())<p class="small muted no-print">{{ __('A draft: the quantities are not in stock until you post it.') }}</p>@endif

    <div class="card mb16">
        <div class="kv" style="margin:0">
            <div>{{ __('Supplier INN') }}</div><div class="mono">{{ $receipt->supplier_inn ?? '—' }}</div>
            <div>{{ __('Invoice number') }}</div><div>{{ $receipt->invoice_number ?? '—' }}</div>
            @if ($receipt->sale)<div>{{ __('Seller’s document') }}</div><div class="mono">{{ $receipt->sale->code() }}</div>@endif
            @if ($receipt->comment)<div>{{ __('Comment') }}</div><div>{{ $receipt->comment }}</div>@endif
            <div>{{ __('Received by') }}</div><div>{{ $receipt->user->name }} · {{ ($receipt->posted_at ?? $receipt->created_at)->format('d.m.Y H:i') }}</div>
        </div>
    </div>

    <div class="tbl">
        <table>
            <thead><tr><th>#</th><th>{{ __('Item') }}</th><th>{{ __('Quantity') }}</th><th>{{ __('Price per unit') }}</th><th>{{ __('Sum') }}</th></tr></thead>
            <tbody>
                @foreach ($lines as $line)
                    <tr>
                        <td class="muted">{{ $loop->iteration }}</td>
                        <td>@if ($line->item)<a href="{{ route('consumables.show', $line->item) }}">{{ $line->item->name }}</a>@if ($line->item->official_name)<div class="small muted">{{ $line->item->official_name }}</div>@endif@else — @endif</td>
                        <td>{{ \App\Models\Consumable::qty((float) $line->quantity) }} {{ $line->item?->unit->label() }}</td>
                        <td>{{ $line->price !== null ? number_format((float) $line->price, 2, '.', ' ') : '—' }}</td>
                        <td>{{ $line->price !== null ? number_format((float) $line->price * (float) $line->quantity, 0, '.', ' ') : '—' }}</td>
                    </tr>
                @endforeach
            </tbody>
            <tfoot><tr><td colspan="4" class="b">{{ __('Total') }}: {{ $lines->count() }}</td><td class="b">{{ $receipt->total() ? number_format($receipt->total(), 0, '.', ' ') : '—' }}</td></tr></tfoot>
        </table>
    </div>

    <div class="sign-lines">
        <div>{{ __('Handed over') }}: ____________________</div>
        <div>{{ __('Received') }}: ____________________</div>
    </div>
@endsection

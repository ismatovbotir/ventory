@extends('layouts.app')

@section('title', $receipt->code())

@section('content')
    <div class="ph">
        <div>
            <h1>{{ __('Receipt document') }} {{ $receipt->code() }} <span class="badge {{ $receipt->isDraft() ? 'b-amb' : 'b-grn' }}">{{ __('receipt.'.$receipt->status) }}</span></h1>
            <div class="sub">{{ $receipt->date->format('d.m.Y') }} · <x-place-link :location="$receipt->warehouse" /></div>
        </div>
        <div class="acts no-print">
            @can('stock.manage')
                @if ($receipt->isDraft())
                    <form method="POST" action="{{ route('receipts.destroy', $receipt) }}">@csrf @method('DELETE')<button type="submit" class="btn">{{ __('Delete draft') }}</button></form>
                    <a class="btn" href="{{ route('receipts.edit', $receipt) }}">{{ __('Edit') }}</a>
                    <form method="POST" action="{{ route('receipts.post', $receipt) }}">@csrf<button type="submit" class="btn p">{{ __('Post') }}</button></form>
                @elseif (! $receipt->sale)
                    {{-- Only while its devices are untouched; later changes are new documents (Correction). --}}
                    <form method="POST" action="{{ route('receipts.unpost', $receipt) }}">@csrf<button type="submit" class="btn" title="{{ __('Possible only while none of its devices was moved or used.') }}"><x-icon name="undo" size="15" /> {{ __('Return to draft') }}</button></form>
                @endif
            @endcan
            @if ($receipt->sale && auth()->user()->can('stock.manage'))<a class="btn" href="{{ route('purchases.show', $receipt->sale) }}">{{ __('Incoming sale') }} {{ $receipt->sale->code() }}</a>@endif
            <button type="button" class="btn" onclick="window.print()"><x-icon name="printer" size="15" /> {{ __('Print') }}</button>
            <a class="btn" href="{{ route('receipts.index') }}"><x-icon name="arrow-left" size="15" /> {{ __('Receipts') }}</a>
        </div>
    </div>
    <x-doc-steps :steps="['draft' => __('receipt.draft'), 'posted' => __('receipt.posted')]" :current="$receipt->status" />

    <div class="card mb16">
        <div class="kv" style="margin:0">
            <div>{{ __('Supplier INN') }}</div><div class="mono">{{ $receipt->supplier_inn ?? '—' }}</div>
            <div>{{ __('Invoice number') }}</div><div>{{ $receipt->invoice_number ?? '—' }}</div>
            @if ($receipt->sale)<div>{{ __('Seller’s document') }}</div><div class="mono">{{ $receipt->sale->code() }}</div>@endif
            <div>{{ __('Warranty until') }}</div><div>{{ $receipt->warranty_until?->format('d.m.Y') ?? '—' }}</div>
            @if ($receipt->comment)<div>{{ __('Comment') }}</div><div>{{ $receipt->comment }}</div>@endif
            <div>{{ __('Received by') }}</div><div>{{ $receipt->user->name }} · {{ ($receipt->posted_at ?? $receipt->created_at)->format('d.m.Y H:i') }}</div>
        </div>
    </div>

    @foreach ($errors->all() as $message)<div class="flash err">{{ $message }}</div>@endforeach
    @if ($receipt->isDraft())
        <p class="small muted no-print">{{ __('A draft: its devices are not in stock until you post it.') }}</p>
        <div class="tbl">
            <table>
                <thead><tr><th>#</th><th>{{ __('Model') }}</th><th>{{ __('Inventory number') }}</th><th>{{ __('Serial number') }}</th><th>{{ __('Price') }}</th></tr></thead>
                <tbody>
                    @foreach ($draftLines as $line)
                        <tr>
                            <td class="muted">{{ $loop->iteration }}</td>
                            <td>{{ $line->product?->name ?? '—' }}@if ($line->product?->official_name)<div class="small">{{ $line->product->official_name }}</div>@endif @if ($line->product?->brand)<div class="small muted">{{ $line->product->brand->name }}</div>@endif</td>
                            <td class="mono">{{ $line->inventory ?? '—' }}</td>
                            <td class="mono">{{ $line->serial ?? '—' }}</td>
                            <td>{{ filled($line->price ?? null) ? number_format((float) $line->price, 0, '.', ' ') : '—' }}</td>
                        </tr>
                    @endforeach
                </tbody>
                <tfoot><tr><td colspan="4" class="b">{{ __('Total') }}: {{ $draftLines->count() }}</td><td class="b">{{ $receipt->total() ? number_format($receipt->total(), 0, '.', ' ') : '—' }}</td></tr></tfoot>
            </table>
        </div>
    @else
    <div class="tbl">
        <table>
            <thead>
                <tr><th>#</th><th>{{ __('Model') }}</th><th>{{ __('Inventory number') }}</th><th>{{ __('Serial number') }}</th><th>{{ __('Price') }}</th><th>{{ __('Status') }}</th></tr>
            </thead>
            <tbody>
                @foreach ($lines as $line)
                    <tr>
                        <td class="muted">{{ $loop->iteration }}</td>
                        <td>{{ $line->product->name }}@if ($line->product->official_name)<div class="small">{{ $line->product->official_name }}</div>@endif @if ($line->product->brand)<div class="small muted">{{ $line->product->brand->name }}</div>@endif</td>
                        <td class="mono"><a href="{{ route('stock.show', $line) }}">{{ $line->inventory_number }}</a></td>
                        <td class="mono">{{ $line->serial ?? '—' }}</td>
                        <td>{{ $line->purchase_price !== null ? number_format((float) $line->purchase_price, 0, '.', ' ') : '—' }}</td>
                        <td><span class="badge {{ \App\Models\Asset::BADGES[$line->status] ?? 'b-gry' }}">{{ __('status.'.$line->status) }}</span></td>
                    </tr>
                @endforeach
            </tbody>
            <tfoot>
                <tr>
                    <td colspan="4" class="b">{{ __('Total') }}: {{ $lines->count() }}</td>
                    <td class="b">{{ $lines->sum('purchase_price') ? number_format((float) $lines->sum('purchase_price'), 0, '.', ' ') : '—' }}</td>
                    <td></td>
                </tr>
            </tfoot>
        </table>
    </div>

    @endif

    <div class="sign-lines">
        <div>{{ __('Handed over') }}: ____________________</div>
        <div>{{ __('Received') }}: ____________________</div>
    </div>
@endsection

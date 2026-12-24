@extends('layouts.app')

@section('title', __('Receipt document'))

@php
    $receipt ??= null; // a draft being edited
    $saved = $receipt ? [
        'date' => $receipt->date->toDateString(), 'warehouse_id' => $receipt->warehouse_id, 'supplier_inn' => $receipt->supplier_inn,
        'invoice_number' => $receipt->invoice_number, 'warranty_until' => $receipt->warranty_until?->toDateString(), 'comment' => $receipt->comment,
    ] : [];
    $in = fn ($key, $default = '') => old($key, request($key, $saved[$key] ?? $default));
    $problems = $preview ? collect($preview)->filter(fn ($r) => $r['state'] !== 'ok' || $r['inv_state']) : collect();
    // Lines: the checked preview, the lines sent before a validation error, or the draft's lines.
    $lines = $preview ?? (old('lines') ? \App\Services\StockService::units(old('lines')) : ($receipt?->lines ?? []));
    $names = $products->pluck('name', 'id');
@endphp

@section('content')
    <div class="ph">
        <div>
            <h1>{{ __('Receipt document') }}@if ($receipt) {{ $receipt->code() }} <span class="badge b-amb">{{ __('receipt.draft') }}</span>@endif</h1>
            <div class="sub">{{ __('One document per delivery: every line is one device with its own inventory number.') }}</div>
        </div>
        <div class="acts">
            <a class="btn" href="{{ route('receipts.index') }}">{{ __('Receipts') }}</a>
            <a class="btn" href="{{ route('stock.import') }}"><x-icon name="upload" size="15" /> {{ __('Import') }}</a>
        </div>
    </div>

    @if ($products->isEmpty() || $warehouses->isEmpty())
        <div class="card">
            {{ __('First add at least one model and one warehouse.') }}
            <a href="{{ route('catalog.index') }}">{{ __('Model catalog') }}</a> ·
            <a href="{{ route('locations.index') }}">{{ __('Warehouses') }}</a>
        </div>
    @else
        <form method="POST" action="{{ $receipt ? route('receipts.update', $receipt) : route('stock.store') }}" id="receipt-form">
            @csrf
            @if ($receipt) @method('PUT') @endif
            <div class="card mb16">
                <h3>{{ __('Document') }}</h3>
                <div class="grid g3">
                    <div class="fld">
                        <label for="date">{{ __('Date') }}</label>
                        <input id="date" type="date" name="date" value="{{ $in('date', today()->toDateString()) }}" max="{{ today()->toDateString() }}" required>
                        @error('date')<span class="err-text">{{ $message }}</span>@enderror
                    </div>
                    <div class="fld">
                        <label for="warehouse_id">{{ __('Warehouse') }}</label>
                        <select id="warehouse_id" name="warehouse_id" required>
                            @foreach ($warehouses as $warehouse)
                                <option value="{{ $warehouse->id }}" @selected($in('warehouse_id') === $warehouse->id)>{{ $warehouse->name }}</option>
                            @endforeach
                        </select>
                        @error('warehouse_id')<span class="err-text">{{ $message }}</span>@enderror
                    </div>
                    <div class="fld">
                        <label for="supplier_inn">{{ __('Supplier INN') }}</label>
                        <input id="supplier_inn" name="supplier_inn" value="{{ $in('supplier_inn') }}" inputmode="numeric" pattern="\d{9}|\d{14}" maxlength="14" class="mono" placeholder="123456789">
                        <span class="hint">{{ __('9 digits (company) or 14 digits (individual PINFL).') }}</span>
                        @error('supplier_inn')<span class="err-text">{{ $message }}</span>@enderror
                    </div>
                    <div class="fld">
                        <label for="invoice_number">{{ __('Invoice number') }}</label>
                        <input id="invoice_number" name="invoice_number" value="{{ $in('invoice_number') }}" maxlength="255">
                    </div>
                    <div class="fld">
                        <label for="warranty_until">{{ __('Warranty until') }}</label>
                        <input id="warranty_until" type="date" name="warranty_until" value="{{ $in('warranty_until') }}">
                    </div>
                    <div class="fld">
                        <label for="comment">{{ __('Comment') }}</label>
                        <input id="comment" name="comment" value="{{ $in('comment') }}" maxlength="1000">
                    </div>
                </div>
            </div>

            <div class="card mb16">
                <h3>{{ __('Add devices') }}</h3>
                <div class="add-lines">
                    <div class="fld">
                        <label for="add-product">{{ __('Model') }}</label>
                        {{-- Type to find a model; the list suggests catalog models (name or part number). --}}
                        <input id="add-product" list="add-product-list" autocomplete="off" placeholder="{{ __('Start typing a model') }}"
                               value="{{ $products->firstWhere('id', request('product_id'))?->name }}">
                        <datalist id="add-product-list">
                            @foreach ($products as $product)
                                <option value="{{ $product->name }}" data-id="{{ $product->id }}">@if ($product->part_number){{ $product->part_number }}@endif</option>
                            @endforeach
                        </datalist>
                        <span class="err-text" id="add-product-error" hidden>{{ __('Choose a model from the list.') }}</span>
                    </div>
                    <div class="fld">
                        <label for="add-qty">{{ __('Quantity') }}</label>
                        <input id="add-qty" type="number" value="1" min="1" max="1000" step="1">
                    </div>
                    <div class="fld">
                        <label for="add-price">{{ __('Price per device') }}</label>
                        <input id="add-price" type="number" min="0" step="0.01" placeholder="{{ __('sum') }}">
                    </div>
                    <button type="button" class="btn p" id="add-lines"><x-icon name="plus" size="15" /> {{ __('Add lines') }}</button>
                </div>
                <p class="small muted" style="margin:0">{{ __('Each device gets a system inventory number (ULID). Press IDs on a line to type serial numbers or your ERP numbers.') }}</p>
            </div>

            <div class="card">
                <h3>
                    {{ __('Lines') }} <span class="small muted" id="line-count" data-template="{{ __(':count devices, :serials with a serial number') }}"></span>
                    @if ($preview)
                        · {{ count($preview) - $problems->count() }} {{ __('ready') }}@if ($problems->isNotEmpty()), <span class="red">{{ $problems->count() }} {{ __('with problems') }}</span>@endif
                    @endif
                </h3>
                @error('lines')<p class="err-text">{{ $message }}</p>@enderror
                @error('lines.*')<p class="err-text">{{ $message }}</p>@enderror
                @include('partials.device-lines', ['lines' => $lines, 'names' => $names])

                <div class="savebar">
                    {{-- Check: show problems. Save draft: keep it without devices. Post: put the devices in stock (locked afterwards). --}}
                    <button type="submit" name="save" value="check" class="btn">{{ __('Check') }}</button>
                    <button type="submit" name="save" value="draft" class="btn">{{ __('Save draft') }}</button>
                    @if (! $preview || $problems->isEmpty())
                        <button type="submit" name="save" value="post" class="btn p">{{ $preview ? __('Post: :count devices', ['count' => count($preview)]) : __('Post') }}</button>
                    @endif
                </div>
            </div>
        </form>
    @endif
@endsection

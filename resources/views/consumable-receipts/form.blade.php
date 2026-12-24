@extends('layouts.app')

@section('title', __('Consumable receipt'))

@php
    $saved = $receipt ? [
        'date' => $receipt->date->toDateString(), 'warehouse_id' => $receipt->warehouse_id, 'supplier_inn' => $receipt->supplier_inn,
        'invoice_number' => $receipt->invoice_number, 'comment' => $receipt->comment,
    ] : [];
    $in = fn ($key, $default = '') => old($key, $saved[$key] ?? $default);
    // Lines: sent back after an error, the draft's, or the items ticked on Consumables (one line each).
    $lines = old('lines') ?? $receipt?->lines ?? collect((array) request('items'))->filter(fn ($id) => is_string($id))->map(fn ($id) => ['consumable_id' => $id, 'quantity' => '', 'price' => ''])->values()->all();
    if (! $lines) {
        $lines = [['consumable_id' => '', 'quantity' => '', 'price' => '']];
    }
@endphp

@section('content')
    <div class="ph">
        <div>
            <h1>{{ __('Consumable receipt') }}@if ($receipt) {{ $receipt->code() }} <span class="badge b-amb">{{ __('receipt.draft') }}</span>@endif</h1>
            <div class="sub">{{ __('One document per delivery: item, quantity and price per line.') }}</div>
        </div>
        <div class="acts"><a class="btn" href="{{ route('consumable-receipts.index') }}">{{ __('Consumable receipts') }}</a></div>
    </div>

    @if ($items->isEmpty() || $warehouses->isEmpty())
        <div class="card">{{ __('First add at least one consumable item and one warehouse.') }} <a href="{{ route('consumables.index') }}">{{ __('Consumables') }}</a> · <a href="{{ route('locations.index') }}">{{ __('Warehouses') }}</a></div>
    @else
        @foreach ($errors->get('lines*') as $messages)@foreach ((array) $messages as $m)<div class="flash err">{{ $m }}</div>@endforeach @endforeach
        @error('receipt')<div class="flash err">{{ $message }}</div>@enderror
        <form method="POST" action="{{ $receipt ? route('consumable-receipts.update', $receipt) : route('consumable-receipts.store') }}">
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
                            @foreach ($warehouses as $w)<option value="{{ $w->id }}" @selected($in('warehouse_id') === $w->id)>{{ $w->name }}</option>@endforeach
                        </select>
                    </div>
                    <div class="fld">
                        <label for="supplier_inn">{{ __('Supplier INN') }}</label>
                        <input id="supplier_inn" name="supplier_inn" value="{{ $in('supplier_inn') }}" inputmode="numeric" pattern="\d{9}|\d{14}" maxlength="14" class="mono" placeholder="123456789">
                        @error('supplier_inn')<span class="err-text">{{ $message }}</span>@enderror
                    </div>
                    <div class="fld">
                        <label for="invoice_number">{{ __('Invoice number') }}</label>
                        <input id="invoice_number" name="invoice_number" value="{{ $in('invoice_number') }}" maxlength="255">
                        @error('invoice_number')<span class="err-text">{{ $message }}</span>@enderror
                    </div>
                    <div class="fld" style="grid-column:span 2">
                        <label for="comment">{{ __('Comment') }}</label>
                        <input id="comment" name="comment" value="{{ $in('comment') }}" maxlength="1000">
                    </div>
                </div>
            </div>

            <div class="card">
                <h3>{{ __('Lines') }}</h3>
                <div class="tbl">
                    <table id="c-lines">
                        <thead><tr><th style="width:36px">#</th><th>{{ __('Item') }}</th><th style="width:140px">{{ __('Quantity') }}</th><th style="width:160px">{{ __('Price per unit') }}</th><th style="width:140px">{{ __('Sum') }}</th><th style="width:40px"></th></tr></thead>
                        <tbody>
                            @foreach ($lines as $i => $line)
                                <tr>
                                    <td class="muted small n">{{ $loop->iteration }}</td>
                                    <td><select name="lines[{{ $i }}][consumable_id]" required aria-label="{{ __('Item') }}">
                                        <option value="">—</option>
                                        @foreach ($items as $it)<option value="{{ $it->id }}" @selected(($line['consumable_id'] ?? '') === $it->id)>{{ $it->name }} ({{ $it->unit->label() }})</option>@endforeach
                                    </select></td>
                                    <td><input type="number" name="lines[{{ $i }}][quantity]" value="{{ $line['quantity'] ?? '' }}" min="0.001" step="any" required aria-label="{{ __('Quantity') }}" data-q></td>
                                    <td><input type="number" name="lines[{{ $i }}][price]" value="{{ $line['price'] ?? '' }}" min="0" step="0.01" aria-label="{{ __('Price per unit') }}" data-p></td>
                                    <td class="mono" data-sum>—</td>
                                    <td><button type="button" class="btn sm" data-remove aria-label="{{ __('Remove line') }}"><x-icon name="x" size="15" /></button></td>
                                </tr>
                            @endforeach
                        </tbody>
                        <tfoot><tr><td colspan="4"><button type="button" class="btn sm" id="c-add"><x-icon name="plus" size="15" /> {{ __('Add line') }}</button></td><td class="b mono" id="c-total"></td><td></td></tr></tfoot>
                    </table>
                </div>
                <p class="small muted">{{ __('Post needs the supplier INN and invoice number; without them save a draft.') }}</p>
                <div class="savebar">
                    <button type="submit" name="save" value="draft" class="btn">{{ __('Save draft') }}</button>
                    <button type="submit" name="save" value="post" class="btn p">{{ __('Post') }}</button>
                </div>
            </div>
        </form>
        <script>
            (() => {
                const body = document.querySelector('#c-lines tbody');
                const money = n => new Intl.NumberFormat('ru-RU', { maximumFractionDigits: 2 }).format(n);
                let next = body.rows.length;
                const refresh = () => {
                    let total = 0;
                    [...body.rows].forEach((r, k) => {
                        r.querySelector('.n').textContent = k + 1;
                        const s = (parseFloat(r.querySelector('[data-q]').value) || 0) * (parseFloat(r.querySelector('[data-p]').value) || 0);
                        r.querySelector('[data-sum]').textContent = s ? money(s) : '—';
                        total += s;
                    });
                    document.getElementById('c-total').textContent = total ? money(total) : '';
                };
                document.getElementById('c-add').addEventListener('click', () => {
                    const row = body.rows[0].cloneNode(true), i = next++;
                    row.querySelectorAll('[name]').forEach(el => { el.name = el.name.replace(/lines\[\d+\]/, `lines[${i}]`); el.value = ''; });
                    body.appendChild(row);
                    row.querySelector('select').focus();
                    refresh();
                });
                body.addEventListener('click', e => {
                    if (!e.target.closest('[data-remove]') || body.rows.length === 1) return;
                    e.target.closest('tr').remove();
                    refresh();
                });
                body.addEventListener('input', refresh);
                refresh();
            })();
        </script>
    @endif
@endsection

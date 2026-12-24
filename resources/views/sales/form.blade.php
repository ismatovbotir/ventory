@extends('layouts.app')

@section('title', __('Sale'))

@php
    $saved = $sale ? ['buyer_id' => $sale->buyer_holding_id, 'date' => $sale->date->toDateString(), 'invoice_number' => $sale->invoice_number,
        'warranty_until' => $sale->warranty_until?->toDateString(), 'comment' => $sale->comment] : [];
    $in = fn ($key, $default = '') => old($key, $saved[$key] ?? $default);
    $sent = session()->hasOldInput(); // back after an error: what was typed, even if all lines were removed
    $lines = $sent ? \App\Services\StockService::units(old('lines') ?? []) : ($sale?->lines ?? []);
    $goodsLines = array_values($sent ? (old('goods') ?? []) : ($sale?->goods ?? []));
    $names = $products->pluck('name', 'id');
@endphp

@section('content')
    <div class="ph">
        <div>
            <h1>{{ $sale ? __('Sale').' '.$sale->code() : __('New sale') }}</h1>
            <div class="sub">{{ __('The client gets this document in Ventory and accepts or rejects it.') }}</div>
        </div>
        <div class="acts"><a class="btn" href="{{ route('sales.index') }}"><x-icon name="arrow-left" size="15" /> {{ __('Sales documents') }}</a></div>
    </div>

    @if ($sale?->status === 'rejected')<div class="flash err">{{ __('The client rejected this sale') }}: {{ $sale->reject_reason }}</div>@endif
    @foreach ($errors->all() as $message)<div class="flash err">{{ $message }}</div>@endforeach

    @if ($products->isEmpty() && $goods->isEmpty())
        <div class="card">{{ __('First add what you sell.') }} <a href="{{ route('catalog.index') }}">{{ __('Model catalog') }}</a> · <a href="{{ route('consumables.index') }}">{{ __('Consumables') }}</a></div>
    @else
        <form method="POST" action="{{ $sale ? route('sales.update', $sale) : route('sales.store') }}">
            @csrf
            @if ($sale) @method('PUT') @endif
            <div class="card mb16">
                <h3>{{ __('Document') }}</h3>
                <div class="grid g3">
                    <div class="fld">
                        <label for="buyer_id">{{ __('Client') }}</label>
                        <select id="buyer_id" name="buyer_id">
                            <option value="">—</option>
                            @foreach ($clients as $c)<option value="{{ $c['id'] }}" @selected($in('buyer_id') === $c['id'])>{{ $c['name'] }} · {{ $c['inn'] }}</option>@endforeach
                        </select>
                        <span class="hint">{{ $clients->isEmpty() ? __('No clients yet. A company becomes your client when it connects to you on Companies and you accept.') : __('Companies connected to you.') }}</span>
                    </div>
                    <div class="fld"><label for="date">{{ __('Date') }}</label><input id="date" type="date" name="date" value="{{ $in('date', today()->toDateString()) }}" max="{{ today()->toDateString() }}" required></div>
                    <div class="fld"><label for="invoice_number">{{ __('Invoice number') }}</label><input id="invoice_number" name="invoice_number" value="{{ $in('invoice_number') }}" maxlength="255"><span class="hint">{{ __('Empty: the number of this document.') }}</span></div>
                    <div class="fld"><label for="warranty_until">{{ __('Warranty until') }}</label><input id="warranty_until" type="date" name="warranty_until" value="{{ $in('warranty_until') }}"></div>
                    <div class="fld" style="grid-column:span 2"><label for="comment">{{ __('Comment') }}</label><input id="comment" name="comment" value="{{ $in('comment') }}" maxlength="1000"></div>
                </div>
            </div>

            <div class="card mb16">
                <h3>{{ __('Devices') }} <span class="small muted" id="line-count"></span></h3>
                <div class="add-lines">
                    <div class="fld">
                        <label for="add-product">{{ __('Model') }}</label>
                        <input id="add-product" list="add-product-list" autocomplete="off" placeholder="{{ __('Start typing a model') }}">
                        <datalist id="add-product-list">@foreach ($products as $p)<option value="{{ $p->name }}" data-id="{{ $p->id }}">{{ $p->part_number }}</option>@endforeach</datalist>
                        <span class="err-text" id="add-product-error" hidden>{{ __('Choose a model from the list.') }}</span>
                    </div>
                    <div class="fld"><label for="add-qty">{{ __('Quantity') }}</label><input id="add-qty" type="number" value="1" min="1" max="1000" step="1"></div>
                    <div class="fld"><label for="add-price">{{ __('Price per device') }}</label><input id="add-price" type="number" min="0" step="0.01" placeholder="{{ __('sum') }}"></div>
                    <button type="button" class="btn p" id="add-lines"><x-icon name="plus" size="15" /> {{ __('Add lines') }}</button>
                </div>
                <p class="small muted">{{ __('Press Serial numbers on a line and scan them. Every device needs one before you send the sale.') }}</p>
                @include('partials.device-lines', ['lines' => $lines, 'names' => $names, 'serialsOnly' => true])
            </div>

            <div class="card mb16">
                <h3>{{ __('Consumables') }}</h3>
                @if ($goods->isEmpty())
                    <p class="muted">{{ __('No consumables in your list yet.') }} <a href="{{ route('consumables.index') }}">{{ __('Consumables') }}</a></p>
                @else
                    <div class="tbl"><table id="goods">
                        <thead><tr><th>{{ __('Item') }}</th><th style="width:140px">{{ __('Quantity') }}</th><th style="width:160px">{{ __('Price per unit') }}</th><th style="width:140px">{{ __('Sum') }}</th><th style="width:40px"></th></tr></thead>
                        <tbody></tbody>
                    </table></div>
                    <template id="goods-row"><tr>
                        <td><select data-n="consumable_id" required aria-label="{{ __('Item') }}"><option value="">—</option>@foreach ($goods as $g)<option value="{{ $g->id }}">{{ $g->name }} ({{ $g->unit->label() }})</option>@endforeach</select></td>
                        <td><input type="number" data-n="quantity" min="0.001" step="any" required aria-label="{{ __('Quantity') }}"></td>
                        <td><input type="number" data-n="price" min="0" step="0.01" aria-label="{{ __('Price per unit') }}"></td>
                        <td class="mono" data-sum>—</td>
                        <td><button type="button" class="btn sm" data-remove aria-label="{{ __('Remove line') }}"><x-icon name="x" size="15" /></button></td>
                    </tr></template>
                    <button type="button" class="btn sm" id="goods-add" style="margin-top:8px"><x-icon name="plus" size="15" /> {{ __('Add line') }}</button>
                @endif
            </div>

            <div class="savebar">
                <button type="submit" name="save" value="draft" class="btn">{{ __('Save draft') }}</button>
                <button type="submit" name="save" value="send" class="btn p">{{ __('Send to the client') }}</button>
            </div>
        </form>
        <script>
            (() => {
                const body = document.querySelector('#goods tbody');
                if (!body) return;
                const money = n => new Intl.NumberFormat('ru-RU', { maximumFractionDigits: 2 }).format(n);
                let next = 0;
                const add = (g = {}) => {
                    const row = document.getElementById('goods-row').content.firstElementChild.cloneNode(true), i = next++;
                    row.querySelectorAll('[data-n]').forEach(el => { el.name = `goods[${i}][${el.dataset.n}]`; el.value = g[el.dataset.n] ?? ''; });
                    body.append(row); sum(row);
                    return row;
                };
                const sum = row => { const v = k => parseFloat(row.querySelector(`[data-n=${k}]`).value) || 0, s = v('quantity') * v('price'); row.querySelector('[data-sum]').textContent = s ? money(s) : '—'; };
                @json($goodsLines).forEach(add);
                document.getElementById('goods-add').addEventListener('click', () => add().querySelector('select').focus());
                body.addEventListener('input', e => sum(e.target.closest('tr')));
                body.addEventListener('click', e => { if (e.target.closest('[data-remove]')) e.target.closest('tr').remove(); });
            })();
        </script>
    @endif
@endsection

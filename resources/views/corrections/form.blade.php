@extends('layouts.app')

@section('title', __('correction.'.$type))

@php
    $opening = $type === \App\Models\StockCorrection::OPENING;
    $in = fn ($key, $default = '') => old($key, $doc?->{$key} ?? $default);
    $names = $products->pluck('name', 'id');
    $places = collect($places)->filter(fn ($l) => count($l))->all();
@endphp

@section('content')
    <div class="ph">
        <div>
            <h1>{{ __('correction.'.$type) }}@if ($doc) {{ $doc->code() }} <span class="badge b-amb">{{ __('receipt.draft') }}</span>@endif</h1>
            <div class="sub">{{ $opening ? __('The devices you already have: each line is placed at a warehouse or a branch.') : __('Devices that are missing or no longer usable: each with a reason.') }}</div>
        </div>
        <div class="acts"><a class="btn" href="{{ route('corrections.index') }}"><x-icon name="arrow-left" size="15" /> {{ __('Corrections') }}</a></div>
    </div>

    @if ($opening && ! $doc)
        <form method="POST" action="{{ route('corrections.import') }}" enctype="multipart/form-data" class="filters mb16">
            @csrf
            <span class="muted">{{ __('Fill from Excel or 1C:') }}</span>
            <input type="file" name="file" accept=".xlsx,.csv" required>
            <button type="submit" class="btn sm">{{ __('Load lines') }}</button>
            <a class="small" href="{{ route('corrections.template') }}">{{ __('Download the template') }}</a>
            @error('file')<span class="err-text">{{ $message }}</span>@enderror
        </form>
    @endif

    <form method="POST" action="{{ $doc ? route('corrections.update', $doc) : route('corrections.store') }}" id="corr">
        @csrf
        @if ($doc) @method('PUT') @else <input type="hidden" name="type" value="{{ $type }}"> @endif
        <div class="card mb16">
            <div class="grid g3">
                <div class="fld">
                    <label for="date">{{ __('Date') }}</label>
                    <input id="date" type="date" name="date" value="{{ old('date', $doc?->date?->toDateString() ?? today()->toDateString()) }}" max="{{ today()->toDateString() }}" required>
                    @error('date')<span class="err-text">{{ $message }}</span>@enderror
                </div>
                <div class="fld" style="grid-column:span 2"><label for="comment">{{ __('Comment') }}</label>
                    <input id="comment" name="comment" value="{{ $in('comment') }}" maxlength="1000" placeholder="{{ $opening ? __('e.g. Initial balance, stock count of 20.12') : __('e.g. Stock count of 20.12') }}"></div>
            </div>
        </div>

        <div class="card mb16">
            @if ($opening)
                <h3>{{ __('Add devices') }}</h3>
                <div class="add-lines">
                    <div class="fld">
                        <label for="add-product">{{ __('Model') }}</label>
                        <input id="add-product" list="add-product-list" autocomplete="off" placeholder="{{ __('Start typing a model') }}">
                        <datalist id="add-product-list">
                            @foreach ($products as $product)<option value="{{ $product->name }}" data-id="{{ $product->id }}">@if ($product->part_number){{ $product->part_number }}@endif</option>@endforeach
                        </datalist>
                        <span class="err-text" id="add-product-error" hidden>{{ __('Choose a model from the list.') }}</span>
                    </div>
                    <div class="fld"><label for="add-qty">{{ __('Quantity') }}</label><input id="add-qty" type="number" value="1" min="1" max="1000" step="1"></div>
                    <div class="fld"><label for="add-place">{{ __('Place') }}</label>
                        <select id="add-place"><option value=""></option>@foreach ($places as $group => $list)<optgroup label="{{ $group }}">@foreach ($list as $v => $n)<option value="{{ $v }}">{{ $n }}</option>@endforeach</optgroup>@endforeach</select></div>
                    <div class="fld"><label for="add-price">{{ __('Price per device') }}</label><input id="add-price" type="number" min="0" step="0.01" placeholder="{{ __('sum') }}"></div>
                    <button type="button" class="btn p" id="add-lines"><x-icon name="plus" size="15" /> {{ __('Add lines') }}</button>
                </div>
                <p class="small muted" style="margin:0 0 12px">{{ __('At a branch the device counts as installed; at a warehouse tick Faulty if it does not work. Press IDs on a line to type serial numbers or your ERP numbers.') }}</p>
                <h3>{{ __('Lines') }} <span class="small muted" id="line-count"></span></h3>
                @error('lines')<p class="err-text">{{ $message }}</p>@enderror
                @include('partials.device-lines', ['lines' => $lines, 'names' => $names, 'places' => $places, 'employees' => $employees])
            @else
                <h3>{{ __('Devices to write off') }}</h3>
                <div class="add-lines"><div class="fld"><label for="w-code">{{ __('Scan or type serial / inventory number') }}</label><input id="w-code" class="mono" style="width:280px" autocomplete="off"></div></div>
                @error('lines')<p class="err-text">{{ $message }}</p>@enderror
                <div class="tbl"><table>
                    <thead><tr><th>#</th><th>{{ __('Device') }}</th><th>{{ __('Place') }}</th><th>{{ __('Reason') }}</th><th></th></tr></thead>
                    <tbody id="wo-rows"></tbody>
                </table></div>
                <p class="empty" id="no-lines">{{ __('No lines yet: scan or type a device.') }}</p>
                @php
                    $init = collect($lines)->map(fn ($r) => ['reason' => $r['reason'] ?? '', 'device' => $known->get($r['asset_id'] ?? '')])->filter(fn ($r) => $r['device'])->values();
                @endphp
                <script>
                    (() => {
                        const T = @json(['remove' => __('Remove line'), 'none' => __('Not found'), 'reason' => __('Reason')]);
                        const url = @json(route('corrections.lookup'));
                        const tb = document.getElementById('wo-rows'), empty = document.getElementById('no-lines'), inp = document.getElementById('w-code');
                        const esc = v => String(v ?? '').replace(/[&<>"']/g, c => ({'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'}[c]));
                        const renumber = () => { [...tb.rows].forEach((tr, i) => { tr.cells[0].textContent = i + 1;
                            tr.querySelectorAll('[data-n]').forEach(el => el.name = `lines[${i}][${el.dataset.n}]`); }); empty.hidden = tb.rows.length > 0; };
                        const row = r => { const d = r.device, tr = tb.insertRow();
                            tr.innerHTML = `<td></td><td><input type="hidden" data-n="asset_id" value="${esc(d.id)}"><b>${esc(d.model)}</b> <span class="mono small">${esc(d.serial ?? '')}</span>`
                                + `<div class="small muted mono">${esc(d.inventory)} · ${esc(d.status)}</div></td><td>${esc(d.place ?? '—')}</td>`
                                + `<td><input data-n="reason" value="${esc(r.reason)}" maxlength="500" placeholder="${esc(T.reason)}"></td>`
                                + `<td><button type="button" class="btn sm" data-rm aria-label="${esc(T.remove)}"><x-icon name="x" size="15" /></button></td>`; };
                        @json($init).forEach(row); renumber();
                        tb.addEventListener('click', e => { if (e.target.closest('[data-rm]')) { e.target.closest('tr').remove(); renumber(); } });
                        inp.addEventListener('keydown', async e => {
                            if (e.key !== 'Enter') return; e.preventDefault();
                            const code = inp.value.trim(); if (!code) return;
                            const found = await (await fetch(url + '?code=' + encodeURIComponent(code), {headers: {Accept: 'application/json'}})).json();
                            if (!found.length) { inp.setCustomValidity(T.none); inp.reportValidity(); setTimeout(() => inp.setCustomValidity(''), 1500); return; }
                            const used = new Set([...tb.querySelectorAll('[data-n=asset_id]')].map(h => h.value));
                            found.filter(d => !used.has(d.id)).forEach(d => row({device: d, reason: ''})); renumber(); inp.value = '';
                        });
                    })();
                </script>
            @endif

            <div class="savebar">
                <button type="submit" name="save" value="draft" class="btn">{{ __('Save draft') }}</button>
                <button type="submit" name="save" value="post" class="btn p">{{ __('Post') }}</button>
            </div>
        </div>
    </form>
@endsection

@extends('layouts.app')

@section('title', auth()->user()->holding->keepsStock() ? __('Model catalog') : __('Products'))

@php
    $canManage = auth()->user()->can('catalog.manage');
    // A supplier's models are products it sells: no device counts, receiving or labels (serials go in its sales).
    $devices = auth()->user()->holding->keepsStock();
    $form = $editing;
@endphp

@section('content')
    <div class="ph">
        <div>
            <h1>{{ $devices ? __('Model catalog') : __('Products') }}</h1>
            <div class="sub">{{ $devices ? __('Equipment models your company uses, and how many units of each') : __('Products you sell. Serial numbers are entered in the sale document.') }}</div>
        </div>
        <div class="acts">
            @if ($canManage)<button type="button" class="btn" data-open-modal="model-modal"><x-icon name="plus" size="15" /> {{ __('Add model') }}</button>@endif
            @if ($devices)
            @can('stock.manage')<button type="submit" form="catalog-pick" formaction="{{ route('labels.index') }}" class="btn" data-needs-pick disabled title="{{ __('Tick at least one model') }}"><x-icon name="qr-code" size="15" /> {{ __('Print labels') }}</button>@endcan
            @can('purchasing.manage')<button type="submit" form="catalog-pick" formaction="{{ route('tenders.create') }}" class="btn" data-needs-pick disabled title="{{ __('Tick at least one model') }}"><x-icon name="scale" size="15" /> {{ __('Create tender') }}</button>@endcan
            @can('stock.manage')<button type="submit" form="catalog-pick" formaction="{{ route('stock.create') }}" class="btn p" data-needs-pick disabled title="{{ __('Tick at least one model') }}"><x-icon name="plus" size="15" /> {{ __('Receive devices') }} <span data-picked></span></button>@endcan
            @endif
        </div>
    </div>

    <div>
        <div>
            <form method="GET" class="filters">
                <input name="q" value="{{ $filters['q'] ?? '' }}" placeholder="{{ __('Model, part number or code') }}" style="width:220px">
                <select name="category" onchange="this.form.submit()" aria-label="{{ __('Category') }}">
                    <option value="">{{ __('All categories') }}</option>
                    @foreach ($categories as $cat)
                        <option value="{{ $cat->id }}" @selected(($filters['category'] ?? '') == $cat->id)>{{ $cat->label() }}</option>
                        @foreach ($cat->children as $sub)
                            <option value="{{ $sub->id }}" @selected(($filters['category'] ?? '') == $sub->id)>&nbsp;&nbsp;└ {{ $sub->label() }}</option>
                        @endforeach
                    @endforeach
                </select>
                <select name="type" onchange="this.form.submit()" aria-label="{{ __('Type') }}">
                    <option value="">{{ __('All types') }}</option>
                    <option value="equipment" @selected(($filters['type'] ?? '') === 'equipment')>{{ __('Equipment') }}</option>
                    <option value="part" @selected(($filters['type'] ?? '') === 'part')>{{ __('Spare parts') }}</option>
                </select>
                <select name="brand" onchange="this.form.submit()" aria-label="{{ __('Brand') }}">
                    <option value="">{{ __('All brands') }}</option>
                    @foreach ($brands as $brand)<option value="{{ $brand->id }}" @selected(($filters['brand'] ?? '') == $brand->id)>{{ $brand->name }}</option>@endforeach
                </select>
                <button type="submit" class="btn sm">{{ __('Search') }}</button>
                @if (array_filter($filters))<a class="btn sm" href="{{ route('catalog.index') }}">{{ __('Reset') }}</a>@endif
                <span class="muted small" style="margin-left:auto">{{ __(':count models', ['count' => $products->count()]) }}</span>
            </form>
            {{-- Ticked models go to the buttons on top (receive; labels later). --}}
            <form id="catalog-pick" method="GET"></form>
            <div class="tbl">
                <table>
                    <thead>
                        <tr>
                            @if ($devices)<th style="width:28px"><input type="checkbox" data-pick-all aria-label="{{ __('Select all') }}"></th>@endif
                            <th>{{ __('Model') }}</th><th>{{ __('Brand') }}</th><th>{{ __('Category') }}</th>
                            @if ($devices)<th>{{ __('status.in_wh') }}</th><th>{{ __('status.installed') }}</th><th>{{ __('status.faulty') }}</th><th>{{ __('Total') }}</th>@endif<th></th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($products as $product)
                            @php($c = $counts[$product->id] ?? collect())
                            <tr>
                                @if ($devices)<td><input type="checkbox" name="products[]" value="{{ $product->id }}" form="catalog-pick" aria-label="{{ $product->name }}"></td>@endif
                                <td><span class="b">{{ $product->name }}</span>@if ($product->isPart()) <span class="badge b-acc">{{ __('Spare part') }}</span>@endif @if ($product->on_market) <span class="badge b-blue">{{ __('On Marketplace') }}</span>@endif
                                    @if ($product->official_name)<div class="small muted">{{ __('Official name') }}: {{ $product->official_name }}</div>@endif
                                    @if ($product->description)<details class="small muted"><summary>{{ __('Technical parameters') }}</summary><div style="white-space:pre-line">{{ $product->description }}</div></details>@endif
                                    @if ($product->part_number)<div class="small muted mono">{{ $product->part_number }}</div>@endif
                                    @foreach ($product->codes() as $label => $code)<div class="small muted">{{ $label }}: <span class="mono">{{ $code }}</span></div>@endforeach
</td>
                                <td>{{ $product->brand?->name ?? '—' }}</td>
                                <td class="muted">{{ $product->category->parent ? $product->category->parent->label().' › ' : '' }}{{ $product->category->label() }}</td>
                                @php($total = 0)
                                @if ($devices)
                                @foreach (['in_wh', 'installed', 'faulty'] as $st)
                                    {{-- For a spare part, "installed" means fitted in devices. --}}
                                    @php($key = $st === 'installed' && $product->isPart() ? 'fitted' : $st)
                                    @php($low = $st === 'in_wh' && $product->min_stock !== null && ($c['in_wh'] ?? 0) < $product->min_stock)
                                    <td class="{{ $low ? 'red b' : '' }}" @if ($low) title="{{ __('Below the minimum: :min', ['min' => $product->min_stock]) }}" @endif>@if ($c[$key] ?? 0)<a href="{{ route('stock.index', ['product' => $product->id, 'status' => $key]) }}">{{ $c[$key] }}</a>@else 0 @endif</td>
                                @endforeach
                                @php($total = $c->except(['written_off', 'returned'])->sum())
                                <td class="b">@if ($total)<a href="{{ route('stock.index', ['product' => $product->id]) }}">{{ $total }}</a>@else 0 @endif</td>
                                @endif
                                <td style="text-align:right;white-space:nowrap">
                                    @if ($total)<a class="btn sm" href="{{ route('stock.index', ['product' => $product->id]) }}" data-devices="{{ route('catalog.devices', $product) }}" data-name="{{ $product->name }}">{{ __('Devices') }}</a>@endif
                                    @if ($canManage)<a class="btn sm" href="{{ route('catalog.index', ['edit' => $product->id]) }}">{{ __('Edit') }}</a>@endif
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="{{ $devices ? 9 : 4 }}" class="empty">{{ __('No models yet. Press Add model to add the first one.') }}</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>

    </div>
    {{-- Devices of one model: "Devices" on its line loads them (catalog/devices.blade.php). --}}
    @if ($devices)
    <div class="ov" id="devices-modal" hidden data-modal>
        <div class="modal" role="dialog" aria-modal="true" aria-labelledby="devices-title" style="width:900px">
            <div class="mh"><h3 id="devices-title"></h3><button type="button" class="btn sm" data-close-modal aria-label="{{ __('Close') }}"><x-icon name="x" size="15" /></button></div>
            <div class="mb" id="devices-body" aria-live="polite"></div>
            <div class="mf">
                <a class="btn" id="devices-all" style="margin-right:auto">{{ __('All devices') }} →</a>
                <button type="button" class="btn" data-close-modal>{{ __('Close') }}</button>
                @can('stock.manage')
                    <form id="devices-pick" method="GET" action="{{ route('labels.index') }}"></form>
                    <button type="submit" form="devices-pick" class="btn p" data-needs-pick disabled title="{{ __('Tick at least one device') }}"><x-icon name="qr-code" size="15" /> {{ __('Print labels') }} <span data-picked></span></button>
                @endcan
            </div>
        </div>
    </div>
    @endif
    @if ($canManage)
        {{-- Add / edit a model. Opens from "Add model" or "Edit"; open by itself while editing or after a validation error. --}}
        <div class="ov" id="model-modal" @unless ($form || $errors->any()) hidden @endunless data-modal @if ($form) data-close-href="{{ route('catalog.index') }}" @endif>
            <form method="POST" action="{{ $form ? route('catalog.update', $form) : route('catalog.store') }}" class="modal" role="dialog" aria-modal="true" aria-labelledby="model-modal-title">
                @csrf
                @if ($form) @method('PUT') @endif
                <div class="mh">
                    <h3 id="model-modal-title">{{ $form ? __('Edit model') : __('Add model') }}</h3>
                    @if ($form)
                        <a class="btn sm" href="{{ route('catalog.index') }}" aria-label="{{ __('Close') }}"><x-icon name="x" size="15" /></a>
                    @else
                        <button type="button" class="btn sm" data-close-modal aria-label="{{ __('Close') }}"><x-icon name="x" size="15" /></button>
                    @endif
                </div>
                <div class="mb">
                    @php($type = old('type', $form?->type ?? 'equipment'))
                    <div class="row2">
                        <div class="fld">
                            <label for="type">{{ __('Type') }}</label>
                            <select id="type" name="type">
                                <option value="equipment" @selected($type === 'equipment')>{{ __('Equipment') }}</option>
                                <option value="part" @selected($type === 'part')>{{ __('Spare part') }}</option>
                            </select>
                            @error('type')<span class="err-text">{{ $message }}</span>@enderror
                        </div>
                        @include('partials.field', ['name' => 'name', 'label' => __('Name'), 'value' => old('name', $form?->name)])
                    </div>
                    <div class="row2">
                        <div class="fld">
                            <label for="category_id"><span data-label="equipment" @if ($type === 'part') hidden @endif>{{ __('Category') }}</span><span data-label="part" @if ($type !== 'part') hidden @endif>{{ __('Fits category') }}</span></label>
                            <select id="category_id" name="category_id" required data-brand-category>
                                @foreach ($categories as $category)
                                    <optgroup label="{{ $category->label() }}">
                                        <option value="{{ $category->id }}" @selected((string) old('category_id', $form?->category_id) === (string) $category->id)>{{ $category->label() }}</option>
                                        @foreach ($category->children as $child)
                                            <option value="{{ $child->id }}" @selected((string) old('category_id', $form?->category_id) === (string) $child->id)>└ {{ $child->label() }}</option>
                                        @endforeach
                                    </optgroup>
                                @endforeach
                            </select>
                            @error('category_id')<span class="err-text">{{ $message }}</span>@enderror
                        </div>
                        <div class="fld">
                            <label for="brand_id">{{ __('Brand') }}</label>
                            <select id="brand_id" name="brand_id" data-brand-filter>
                                @include('partials.brand-options', ['brands' => $pickBrands, 'selected' => old('brand_id', $form?->brand_id), 'blank' => '—'])
                            </select>
                        </div>
                    </div>
                    <div class="row2">
                        @include('partials.field', ['name' => 'part_number', 'label' => __('Part number'), 'value' => old('part_number', $form?->part_number), 'optional' => true])
                        @include('partials.field', ['name' => 'gtin', 'label' => __('Barcode (GTIN)'), 'value' => old('gtin', $form?->gtin), 'optional' => true])
                    </div>
                    @if (\App\Models\Product::mayClassify(auth()->user()))
                        <div class="fld"><label for="description">{{ __('Technical parameters') }}</label>
                            <textarea id="description" name="description" rows="5" maxlength="5000" placeholder="{{ __('For example: print width 80 mm, speed 250 mm/s, USB and Ethernet') }}">{{ old('description', $form?->description) }}</textarea>
                            <span class="hint">{{ __('Your clients see it in sale documents.') }}</span>
                        </div>
                    @endif
                    <div class="fld equipment-fields" @if ($type === 'part') hidden @endif data-rates='@json(\App\Http\Controllers\CatalogController::rates())' data-rate-hint>
                        <label for="depreciation_rate">{{ __('Depreciation, % per year') }} <span class="muted">({{ __('optional') }})</span></label>
                        <input id="depreciation_rate" name="depreciation_rate" type="number" min="0" max="100" step="0.01" value="{{ old('depreciation_rate', $form?->depreciation_rate !== null ? (float) $form->depreciation_rate : '') }}" @class(['is-invalid' => $errors->has('depreciation_rate')])>
                        <span class="hint" data-rate-text data-set="{{ __('Leave empty to use the category’s rate: :rate% per year.') }}" data-none="{{ __('The category has no rate yet. Leave empty and devices of this model are not depreciated.') }}">{{ __('Leave empty to use the category’s rate.') }}</span>
                        @error('depreciation_rate')<span class="err-text">{{ $message }}</span>@enderror
                    </div>
                    @include('partials.item-codes')
                    <div class="fld">@include('partials.market-tick')</div>
                    <div class="part-fields" @if ($type !== 'part') hidden @endif>
                        <div class="grid g3">
                            @include('partials.field', ['name' => 'price', 'label' => __('Price'), 'type' => 'number', 'step' => 'any', 'value' => old('price', $form?->price), 'optional' => true])
                            @include('partials.field', ['name' => 'warranty_months', 'label' => __('Warranty, months'), 'type' => 'number', 'value' => old('warranty_months', $form?->warranty_months), 'optional' => true])
                            @include('partials.field', ['name' => 'min_stock', 'label' => __('Minimum'), 'type' => 'number', 'value' => old('min_stock', $form?->min_stock), 'optional' => true])
                        </div>
                        <label class="chk"><input type="checkbox" name="resets_counter" value="1" @checked(old('resets_counter', $form?->resets_counter))> {{ __('Replacing it resets the device counter (e.g. print head km)') }}</label>
                    </div>
                </div>
                <div class="mf">
                    @if ($form)
                        <button type="submit" form="model-delete" class="btn" style="margin-right:auto">{{ __('Delete') }}</button>
                        <a class="btn" href="{{ route('catalog.index') }}">{{ __('Cancel') }}</a>
                    @else
                        <button type="button" class="btn" data-close-modal>{{ __('Cancel') }}</button>
                    @endif
                    <button type="submit" class="btn p">{{ $form ? __('Save') : __('Add') }}</button>
                </div>
            </form>
            @if ($form)
                <form id="model-delete" method="POST" action="{{ route('catalog.destroy', $form) }}">@csrf @method('DELETE')</form>
            @endif
        </div>
    @endif
    <script>
        (() => {
            const modal = document.getElementById('devices-modal'), body = document.getElementById('devices-body');
            let asked = 0;
            document.addEventListener('click', async e => {
                const button = e.target.closest('[data-devices]');
                if (!button || e.metaKey || e.ctrlKey || e.shiftKey) return;
                e.preventDefault();
                const mine = ++asked;
                document.getElementById('devices-title').textContent = button.dataset.name;
                document.getElementById('devices-all').href = button.href;
                body.textContent = '…';
                document.dispatchEvent(new Event('picks-loaded'));
                modal.hidden = false;
                modal.querySelector('[data-close-modal]').focus();
                let html = null;
                try { const r = await fetch(button.dataset.devices); if (r.ok && !r.redirected) html = await r.text(); } catch { /* offline */ }
                if (mine !== asked) return; // another model was opened meanwhile
                if (html === null) body.textContent = @json(__('Could not load. Check the connection and try again.')); else body.innerHTML = html;
                document.dispatchEvent(new Event('picks-loaded'));
            });
        })();
        document.getElementById('type')?.addEventListener('change', e => {
            document.querySelector('#model-modal .part-fields').hidden = e.target.value !== 'part';
            document.querySelector('#model-modal .equipment-fields').hidden = e.target.value === 'part';
            document.querySelectorAll('#model-modal [data-label]').forEach(l => l.hidden = l.dataset.label !== e.target.value);
        });
    </script>
@endsection

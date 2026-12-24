@extends('layouts.app')

@section('title', __('Consumables'))

@php
    // A supplier keeps no stock: its consumables are products it sells (no warehouses, receiving or moves).
    $stock = auth()->user()->holding->keepsStock();
    $canMove = $stock && auth()->user()->can('stock.manage');
    $canEdit = auth()->user()->can('catalog.manage');
    $form = $editing;
    $Q = fn ($v) => \App\Models\Consumable::qty($v);
    // Which modal a validation error belongs to.
    $openItem = $form || (old('_form') === 'item' && $errors->any()) || request('edit') === 'new';
    $openMove = old('_form') === 'move' && $errors->any();
    $counted = $all;
@endphp

@section('content')
    <div class="ph">
        <div>
            <h1>{{ __('Consumables') }}</h1>
            <div class="sub">{{ $stock ? __('Labels, price tags, receipt paper and ribbons, counted in quantities') : __('Consumables you sell. Quantities are entered in the sale document.') }}</div>
        </div>
        <div class="acts">
            @if ($canEdit)<button type="button" class="btn" data-open-modal="item-modal"><x-icon name="plus" size="15" /> {{ __('Add item') }}</button>@endif
            @if ($stock && auth()->user()->can('purchasing.manage'))<a class="btn" id="tender-btn" href="{{ route('tenders.create') }}"><x-icon name="scale" size="15" /> {{ __('Create tender') }}</a>@endif
            @if ($canMove)<a class="btn p" id="receive-btn" href="{{ route('consumable-receipts.create') }}"><x-icon name="download" size="15" /> {{ __('Receive consumables') }} <span data-picked-any></span></a>@endif
            @if ($canMove && $counted->isNotEmpty() && $warehouses->isNotEmpty())
                <button type="button" class="btn" id="move-btn" data-needs-pick disabled title="{{ __('Tick one item') }}"><x-icon name="handover" size="15" /> {{ __('Move or issue') }} <span data-picked></span></button>
            @endif
        </div>
    </div>

    @if ($low && $stock)
        <div class="flash err">{{ __('Low stock: :count items are below the minimum.', ['count' => count($low)]) }}</div>
    @endif

    <form method="GET" class="filters">
        <input name="q" value="{{ $filters['q'] ?? '' }}" placeholder="{{ __('Name, SKU or code') }}" style="width:220px">
        <select name="type" onchange="this.form.submit()" aria-label="{{ __('Type') }}">
            <option value="">{{ __('All types') }}</option>
            @foreach (\App\Models\Consumable::TYPES as $t)<option value="{{ $t }}" @selected(($filters['type'] ?? '') === $t)>{{ __('ctype.'.$t) }}</option>@endforeach
        </select>
        <select name="category" onchange="this.form.submit()" aria-label="{{ __('Fits category') }}">
            <option value="">{{ __('All categories') }}</option>
                                @foreach ($categories as $cat)
                                    @if ($cat->uses_consumables)<option value="{{ $cat->id }}" @selected((string) ($filters['category'] ?? '') === (string) $cat->id)>{{ $cat->label() }}</option>@else<option disabled>{{ $cat->label() }}</option>@endif
                                    @foreach ($cat->children as $sub)<option value="{{ $sub->id }}" @selected((string) ($filters['category'] ?? '') === (string) $sub->id)>└ {{ $sub->label() }}</option>@endforeach
                                @endforeach
        </select>
        <button type="submit" class="btn sm">{{ __('Search') }}</button>
        @if (array_filter($filters))<a class="btn sm" href="{{ route('consumables.index') }}">{{ __('Reset') }}</a>@endif
        <span class="muted small" style="margin-left:auto">{{ __(':count items', ['count' => $items->count()]) }}</span>
    </form>

    <div class="tbl mb16">
        <table>
            <thead>
                <tr>
                    <th style="width:28px"><input type="checkbox" data-pick-all aria-label="{{ __('Select all') }}"></th>
                    <th>{{ __('Item') }}</th><th>{{ __('Fits category') }}</th>
                    @if ($stock)
                        @foreach ($warehouses as $wh)<th>{{ $wh->name }}</th>@endforeach
                        <th>{{ __('Total') }}</th><th>{{ __('Minimum') }}</th><th>{{ __('Per month') }}</th><th>{{ __('Status') }}</th>
                    @endif
                    @if ($canEdit)<th></th>@endif
                </tr>
            </thead>
            <tbody>
                @forelse ($items as $item)
                    @php
                        $total = array_sum($levels[$item->id] ?? []);
                    @endphp
                    <tr>
                        <td><input type="checkbox" name="items[]" value="{{ $item->id }}" aria-label="{{ $item->name }}"></td>
                        <td>@if ($item->hasLabelView())<x-label-view :width="$item->width_mm" :height="$item->height_mm" :columns="$item->columns" :type="$item->type" :mark="$item->mark" :mark-mm="$item->mark_mm" :length="$item->length_m" max="56" style="float:left;margin-right:10px" />@endif
                            <a class="b" href="{{ route('consumables.show', $item) }}">{{ $item->name }}</a>@if ($item->on_market) <span class="badge b-blue">{{ __('On Marketplace') }}</span>@endif
                            <div class="small muted">{{ $item->typeLabel() }}@if ($item->sizeLabel()) · {{ $item->sizeLabel() }}@endif @if ($item->sku) · <span class="mono">{{ $item->sku }}</span>@endif
                                @if ($item->official_name)<br>{{ __('Official name') }}: {{ $item->official_name }}@endif
                                @foreach ($item->codes() as $label => $code)<br>{{ $label }}: <span class="mono">{{ $code }}</span>@endforeach</div></td>
                        <td class="small muted">{{ $item->category?->label() ?? __('Any device') }}</td>
                        @if ($stock)
                        @foreach ($warehouses as $wh)
                            @php
                                $q = $levels[$item->id][$wh->id] ?? 0;
                            @endphp
                            <td class="{{ $q <= 0 ? 'red' : '' }}">{{ $Q($q) }}</td>
                        @endforeach
                        <td class="b">{{ $Q($total) }} {{ $item->unit->label() }}</td>
                        <td class="muted">{{ $Q($item->min_stock) }}</td>
                        <td class="muted">@isset($perMonth[$item->id])≈ {{ $Q($perMonth[$item->id]) }}@else — @endisset</td>
                        <td>@if (in_array($item->id, $low, true))<span class="badge b-red">{{ __('Low') }}</span>@else<span class="badge b-grn">{{ __('OK') }}</span>@endif</td>
                        @endif
                        @if ($canEdit)<td style="text-align:right"><a class="btn sm" href="{{ route('consumables.index', ['edit' => $item->id]) }}">{{ __('Edit') }}</a></td>@endif
                    </tr>
                @empty
                    <tr><td colspan="{{ $stock ? 8 + $warehouses->count() : 4 }}" class="empty">{{ __('No consumables yet.') }}</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>


    {{-- Receive, transfer, issue or write off one counted item. --}}
    @if ($canMove && $counted->isNotEmpty() && $warehouses->isNotEmpty())
        <div class="ov" id="move-modal" data-modal @unless ($openMove) hidden @endunless>
            <form method="POST" action="{{ route('consumables.move') }}" class="modal cmove-form" role="dialog" aria-modal="true" aria-labelledby="move-title">
                @csrf
                <input type="hidden" name="_form" value="move">
                <div class="mh"><h3 id="move-title">{{ __('Move or issue') }}</h3><button type="button" class="btn sm" data-close-modal aria-label="{{ __('Close') }}"><x-icon name="x" size="15" /></button></div>
                <div class="mb">
                    <div class="row2">
                        <div class="fld">
                            <label for="c-item">{{ __('Item') }}</label>
                            <select id="c-item" name="consumable_id">
                                @foreach ($counted as $it)<option value="{{ $it->id }}" @selected(old('consumable_id') === $it->id)>{{ $it->name }} ({{ $it->unit->label() }})</option>@endforeach
                            </select>
                            @error('consumable_id')<span class="err-text">{{ $message }}</span>@enderror
                        </div>
                        <div class="fld">
                            <label for="c-action">{{ __('Action') }}</label>
                            <select id="c-action" name="action">
                                @foreach ([\App\Models\ConsumableMovement::ISSUE, \App\Models\ConsumableMovement::TRANSFER, \App\Models\ConsumableMovement::WRITE_OFF] as $type)<option value="{{ $type }}" @selected(old('action', 'issue') === $type)>{{ __('cmove.'.$type) }}</option>@endforeach
                            </select>
                        </div>
                    </div>
                    <div class="row2">
                        <div class="fld">
                            <label for="c-wh">{{ __('Warehouse') }}</label>
                            <select id="c-wh" name="warehouse_id">@foreach ($warehouses as $wh)<option value="{{ $wh->id }}" @selected(old('warehouse_id') === $wh->id)>{{ $wh->name }}</option>@endforeach</select>
                        </div>
                        <div class="fld">
                            <label for="c-qty">{{ __('Quantity') }}</label>
                            <input id="c-qty" name="quantity" inputmode="decimal" required value="{{ old('quantity') }}">
                            @error('quantity')<span class="err-text">{{ $message }}</span>@enderror
                        </div>
                    </div>
                    <div class="fld c-to">
                        <label for="c-to">{{ __('To warehouse') }}</label>
                        <select id="c-to" name="to_warehouse_id"><option value="">—</option>@foreach ($warehouses as $wh)<option value="{{ $wh->id }}">{{ $wh->name }}</option>@endforeach</select>
                        @error('to_warehouse_id')<span class="err-text">{{ $message }}</span>@enderror
                    </div>
                    <div class="row2 c-br">
                        <div class="fld">
                            <label for="c-br">{{ __('Branch') }}</label>
                            <select id="c-br" name="branch_id"><option value="">—</option>@foreach ($branches as $b)<option value="{{ $b->id }}" @selected(old('branch_id') === $b->id)>{{ $b->name }}</option>@endforeach</select>
                        </div>
                        <div class="fld">
                            <label for="c-serial">{{ __('For device (serial number)') }}</label>
                            <input id="c-serial" name="serial" value="{{ old('serial') }}" class="mono" placeholder="{{ __('optional') }}">
                            @error('serial')<span class="err-text">{{ $message }}</span>@enderror
                        </div>
                    </div>
                    <div class="fld">
                        <label for="c-comment">{{ __('Comment') }}</label>
                        <input id="c-comment" name="comment" value="{{ old('comment') }}" maxlength="1000">
                        @error('comment')<span class="err-text">{{ $message }}</span>@enderror
                    </div>
                </div>
                <div class="mf">
                    <button type="button" class="btn" data-close-modal>{{ __('Cancel') }}</button>
                    <button type="submit" class="btn p">{{ __('Apply') }}</button>
                </div>
            </form>
        </div>
    @endif

    {{-- Add and edit share one modal; editing (?edit=) opens it filled in. --}}
    @if ($canEdit)
        <div class="ov" id="item-modal" data-modal @unless ($openItem) hidden @endunless @if ($form) data-close-href="{{ route('consumables.index') }}" @endif>
            <form id="item-form" method="POST" action="{{ $form ? route('consumables.update', $form) : route('consumables.store') }}" class="modal" role="dialog" aria-modal="true" aria-labelledby="item-title">
                @csrf
                @if ($form) @method('PUT') @endif
                <input type="hidden" name="_form" value="item">
                <div class="mh"><h3 id="item-title">{{ $form ? __('Edit item') : __('Add item') }}</h3><button type="button" class="btn sm" data-close-modal aria-label="{{ __('Close') }}"><x-icon name="x" size="15" /></button></div>
                <div class="mb">
                    @include('partials.field', ['name' => 'name', 'label' => __('Name'), 'value' => old('name', $form?->name)])
                    {{-- The category (master list) decides the type, and so the size fields; the hidden type follows it. --}}
                    @php
                        $catId = (string) old('consumable_category_id', $form?->consumable_category_id ?? $consumableCategories->first()?->id);
                        $catType = $consumableCategories->flatMap(fn ($c) => [$c, ...$c->children])->firstWhere('id', (int) $catId)?->consumable_type;
                    @endphp
                    <div class="fld">
                        <label for="consumable_category_id">{{ __('Category') }}</label>
                        <select id="consumable_category_id" name="consumable_category_id" required>
                            @foreach ($consumableCategories as $cat)
                                <option value="{{ $cat->id }}" data-type="{{ $cat->consumable_type }}" @selected($catId === (string) $cat->id)>{{ $cat->label() }}</option>
                                @foreach ($cat->children as $sub)<option value="{{ $sub->id }}" data-type="{{ $sub->consumable_type }}" @selected($catId === (string) $sub->id)>&nbsp;&nbsp;└ {{ $sub->label() }}</option>@endforeach
                            @endforeach
                        </select>
                        <input type="hidden" id="type" name="type" value="{{ $catType ?? $form?->type ?? 'label' }}">
                        @error('consumable_category_id')<span class="err-text">{{ $message }}</span>@enderror
                    </div>
                    @php
                        $pieces = in_array(($catType ?? $form?->type ?? 'label'), \App\Models\Consumable::PIECES, true);
                    @endphp
                    {{-- Label and price tag sizes (super admin directory) as drawings; a click fills the fields below. Other sizes are typed. --}}
                    @php
                        $itemType = ($catType ?? $form?->type ?? 'label');
                        $size = [$itemType, (float) old('width_mm', $form?->width_mm), (float) old('height_mm', $form?->height_mm), (int) old('columns', $form?->columns ?? 1),
                            (string) old('mark', $form?->mark), (int) old('mark_mm', $form?->mark_mm), (float) old('length_m', $form?->length_m)];
                    @endphp
                    <div class="fld">
                        <label>{{ __('Size') }}</label>
                        <input type="hidden" name="columns" value="{{ $size[3] }}">
                        <div class="size-pick">
                            @foreach ($labelSizes as $s)
                                <button type="button" data-for="{{ $s->type }}" data-w="{{ $s->width_mm }}" data-h="{{ $s->height_mm }}" data-c="{{ $s->columns }}" data-mark="{{ $s->mark }}" data-mm="{{ $s->mark_mm }}" data-l="{{ $s->length_m }}" title="{{ $s->name }}"
                                    @if ($s->type !== $itemType) hidden @endif aria-pressed="{{ $size === [$s->type, (float) $s->width_mm, (float) $s->height_mm, $s->columns, (string) $s->mark, (int) $s->mark_mm, (float) $s->length_m] ? 'true' : 'false' }}">
                                    <x-label-view :width="$s->width_mm" :height="$s->height_mm" :columns="$s->columns" :type="$s->type" :mark="$s->mark" :mark-mm="$s->mark_mm" :length="$s->length_m" scale="1.3" />
                                    <span class="small">{{ $s->sizeText() }}@if ($s->detail())<br>{{ $s->detail() }}@endif</span>
                                </button>
                            @endforeach
                        </div>
                        <span class="hint">{{ __('Choose a size. Need another size or type? Write to Ventory.') }}</span>
                        @error('size')<span class="err-text">{{ $message }}</span>@enderror
                    </div>
                    <div class="grid g3" data-size>
                        @include('partials.field', ['name' => 'width_mm', 'label' => __('Width, mm'), 'type' => 'number', 'step' => 'any', 'value' => old('width_mm', $form?->width_mm), 'optional' => true, 'readonly' => true])
                        <div data-for="label price_tag" @unless ($pieces) hidden @endunless>@include('partials.field', ['name' => 'height_mm', 'label' => __('Height, mm'), 'type' => 'number', 'step' => 'any', 'value' => old('height_mm', $form?->height_mm), 'optional' => true, 'readonly' => true])</div>
                        <div data-for="label price_tag" @unless ($pieces) hidden @endunless>@include('partials.field', ['name' => 'per_roll', 'label' => __('Pieces per roll'), 'type' => 'number', 'value' => old('per_roll', $form?->per_roll), 'optional' => true])</div>
                        <div data-for="receipt ribbon" @if ($pieces) hidden @endif>@include('partials.field', ['name' => 'length_m', 'label' => __('Length, m'), 'type' => 'number', 'step' => 'any', 'value' => old('length_m', $form?->length_m), 'optional' => true, 'readonly' => true])</div>
                    </div>
                    {{-- Price tags: the mark between tags comes with the chosen size. --}}
                    <input type="hidden" name="mark" value="{{ $size[4] }}"><input type="hidden" name="mark_mm" value="{{ old('mark_mm', $form?->mark_mm) }}">
                    <div class="row2">
                        <div class="fld">
                            <label for="unit_id">{{ __('Unit') }}</label>
                            <select id="unit_id" name="unit_id">
                                {{-- A new item is counted in rolls by default. --}}
                                @php
                                    $unitId = old('unit_id', $form?->unit_id ?? $units->firstWhere('en', 'roll')?->id);
                                @endphp
                                @foreach ($units as $unit)<option value="{{ $unit->id }}" @selected((string) $unitId === (string) $unit->id)>{{ $unit->label() }}</option>@endforeach
                            </select>
                        </div>
                        @include('partials.field', ['name' => 'min_stock', 'label' => __('Minimum'), 'type' => 'number', 'step' => 'any', 'value' => old('min_stock', $form?->min_stock), 'optional' => true])
                    </div>
                    @include('partials.field', ['name' => 'sku', 'label' => __('Article / SKU'), 'value' => old('sku', $form?->sku), 'optional' => true])
                    @include('partials.item-codes')
                    <div class="fld">@include('partials.market-tick')</div>
                    <div class="fld">
                        <label for="category_id">{{ __('Fits category') }}</label>
                        <select id="category_id" name="category_id">
                            <option value="">{{ __('Any device') }}</option>
                                @foreach ($categories as $cat)
                                    @if ($cat->uses_consumables)<option value="{{ $cat->id }}" @selected((string) old('category_id', $form?->category_id) === (string) $cat->id)>{{ $cat->label() }}</option>@else<option disabled>{{ $cat->label() }}</option>@endif
                                    @foreach ($cat->children as $sub)<option value="{{ $sub->id }}" @selected((string) old('category_id', $form?->category_id) === (string) $sub->id)>└ {{ $sub->label() }}</option>@endforeach
                                @endforeach
                        </select>
                        <span class="hint">{{ __('A main category includes its subcategories.') }}</span>
                        @error('category_id')<span class="err-text">{{ $message }}</span>@enderror
                    </div>
                </div>
                <div class="mf">
                    @if ($form)<button type="submit" form="item-delete" class="btn" style="margin-right:auto">{{ __('Delete') }}</button>@endif
                    <button type="button" class="btn" data-close-modal>{{ __('Cancel') }}</button>
                    <button type="submit" class="btn p">{{ $form ? __('Save') : __('Add') }}</button>
                </div>
            </form>
            @if ($form)<form id="item-delete" method="POST" action="{{ route('consumables.destroy', $form) }}">@csrf @method('DELETE')</form>@endif
        </div>
    @endif

    <script>
        (() => {
            // Size fields follow the type: labels and price tags are pieces, receipt paper and ribbons a strip.
            const item = document.getElementById('item-form'), sizes = [...(item?.querySelectorAll('.size-pick button') ?? [])];
            // The card with exactly the typed size is marked.
            const mark = () => { const f = item.elements; sizes.forEach(b => b.setAttribute('aria-pressed', b.dataset.for === f.type.value
                && +b.dataset.w === +f.width_mm.value
                && (['receipt', 'ribbon'].includes(f.type.value) ? +b.dataset.l === +f.length_m.value : +b.dataset.h === +f.height_mm.value && b.dataset.c === f.columns.value)
                && (f.type.value !== 'price_tag' || (b.dataset.mark === f.mark.value && +b.dataset.mm === +f.mark_mm.value)))); };
            if (item) {
                const f = item.elements;
                f.type.addEventListener('change', () => {
                    item.querySelectorAll('[data-for]').forEach(el => el.hidden = !el.dataset.for.split(' ').includes(f.type.value));
                    f.columns.value = 1; mark();
                });
                // A card fills size, columns and mark; a typed width or height is one column.
                sizes.forEach(b => b.addEventListener('click', () => {
                    f.width_mm.value = b.dataset.w; f.height_mm.value = b.dataset.h; f.columns.value = b.dataset.c; f.length_m.value = b.dataset.l;
                    f.mark.value = b.dataset.mark; f.mark_mm.value = b.dataset.mm; mark();
                }));
                ['width_mm', 'height_mm'].forEach(n => f[n].addEventListener('input', () => { f.columns.value = 1; mark(); }));
                // The category decides the type: the hidden type follows it, and a new type clears the size.
                f.consumable_category_id.addEventListener('change', () => {
                    const type = f.consumable_category_id.selectedOptions[0]?.dataset.type;
                    if (type && type !== f.type.value) {
                        f.type.value = type; ['width_mm', 'height_mm', 'length_m', 'mark', 'mark_mm'].forEach(n => f[n].value = '');
                        f.type.dispatchEvent(new Event('change'));
                    }
                });
                ['mark', 'mark_mm', 'length_m'].forEach(n => f[n].addEventListener('input', mark));
            }
            // Ticked items drive the button on top: one item opens the form for it.
            const boxes = () => [...document.querySelectorAll('input[name="items[]"]')];
            const picked = () => boxes().filter(b => b.checked);
            const show = () => { const n = picked().length;
                document.querySelectorAll('[data-picked]').forEach(s => s.textContent = n ? `(${n})` : '');
                document.querySelectorAll('[data-needs-pick]').forEach(b => b.disabled = n !== 1);
                // "Receive consumables" opens a receipt with one line per ticked item.
                const receive = document.getElementById('receive-btn');
                if (receive) { const url = new URL(receive.href); url.search = ''; picked().forEach(b => url.searchParams.append('items[]', b.value));
                    receive.href = url; receive.querySelector('[data-picked-any]').textContent = n ? `(${n})` : ''; }
                // "Create tender" asks suppliers for prices of the ticked items.
                const tender = document.getElementById('tender-btn');
                if (tender) { const url = new URL(tender.href); url.search = ''; picked().forEach(b => url.searchParams.append('consumables[]', b.value)); tender.href = url; } };
            document.querySelector('[data-pick-all]')?.addEventListener('change', e => { boxes().forEach(b => b.checked = e.target.checked); show(); });
            boxes().forEach(b => b.addEventListener('change', show));
            show();
            document.getElementById('move-btn')?.addEventListener('click', () => {
                const box = picked()[0]; if (!box) return;
                document.getElementById('c-item').value = box.value;
                document.getElementById('move-modal').hidden = false;
                document.getElementById('c-qty').focus();
            });
        })();
    </script>
@endsection

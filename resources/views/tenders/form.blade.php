@extends('layouts.app')

@section('title', __('Tender'))

@php
    $in = fn ($key, $default = '') => old($key, $pr?->{$key} instanceof \Carbon\CarbonInterface ? $pr->{$key}->toDateString() : ($pr?->{$key} ?? $default));
    $lines = array_values(old('lines', $pr?->lines ?? $picked['lines'] ?? []));
    $goodsRows = array_values(old('goods', $pr?->goods ?? $picked['goods'] ?? []));
    $asked = old('services', collect($pr?->services ?? [])->map(fn ($s) => $s['product_id'].'|'.($s['service'] === 'repair' ? 'repair' : $s['maintenance_template_id']))->all());
    $lines = array_pad($lines, max(3, count($lines) + 1), []);
    $goodsRows = array_pad($goodsRows, max(2, count($goodsRows) + 1), []);
    $picked = old('suppliers', $pr?->suppliers ?? []);
@endphp

@section('content')
    <div class="ph">
        <div>
            <h1>{{ $pr ? __('Tender').' '.$pr->code() : __('New tender') }}</h1>
            <div class="sub">{{ __('Each supplier offers its own models and prices. A different model than asked is marked as a substitute.') }}</div>
        </div>
        <div class="acts"><a class="btn" href="{{ route('tenders.index') }}">← {{ __('Tenders') }}</a></div>
    </div>

    @foreach ($errors->all() as $message)<div class="flash err">{{ $message }}</div>@endforeach

    <form method="POST" action="{{ $pr ? route('tenders.update', $pr) : route('tenders.store') }}">
        @csrf
        @if ($pr) @method('PUT') @endif
        <div class="card mb16">
            <h3>{{ __('Document') }}</h3>
            <div class="grid g3">
                <div class="fld"><label for="reply_by">{{ __('Reply by') }}</label><input id="reply_by" type="date" name="reply_by" value="{{ $in('reply_by') }}" min="{{ today()->toDateString() }}"></div>
            </div>
            <div class="fld"><label for="comment">{{ __('Terms of the tender') }}</label><textarea id="comment" name="comment" rows="4" maxlength="5000" placeholder="{{ __('For example: payment terms, delivery address and dates, warranty, documents you need') }}">{{ $in('comment') }}</textarea></div>
            <div class="fld">
                <label>{{ __('Suppliers') }}</label>
                @forelse ($suppliers as $id => $name)
                    <label class="chk"><input type="checkbox" name="suppliers[]" value="{{ $id }}" @checked(in_array($id, $picked, true))> {{ $name }}</label>
                @empty
                    <span class="hint">{{ __('No suppliers yet. Connect to suppliers on Suppliers first.') }} <a href="{{ route('centers.index') }}">{{ __('Suppliers') }}</a></span>
                @endforelse
            </div>
        </div>

        <div class="card mb16">
            <h3>{{ __('Models') }}</h3>
            <div class="tbl"><table id="pr-lines">
                <thead><tr><th>{{ __('What you need') }}</th><th>{{ __('Category') }}</th><th>{{ __('Brand') }}</th><th style="width:110px">{{ __('Quantity') }}</th></tr></thead>
                <tbody>
                    @foreach ($lines as $i => $l)
                        <tr>
                            <td><input name="lines[{{ $i }}][name]" value="{{ $l['name'] ?? '' }}" list="pr-models" maxlength="255" placeholder="{{ __('For example: Dell OptiPlex 7010') }}" data-model style="width:100%;min-width:280px"></td>
                            <td><select name="lines[{{ $i }}][category_id]" data-cat>
                                <option value="">—</option>
                                @foreach ($categories as $c)<option value="{{ $c->id }}" @selected((string) ($l['category_id'] ?? '') === (string) $c->id)>{{ $c->parent ? $c->parent->label().' › ' : '' }}{{ $c->label() }}</option>@endforeach
                            </select></td>
                            <td><select name="lines[{{ $i }}][brand_id]" data-brand>
                                <option value="">{{ __('Any brand') }}</option>
                                @foreach ($brands as $id => $name)<option value="{{ $id }}" @selected((string) ($l['brand_id'] ?? '') === (string) $id)>{{ $name }}</option>@endforeach
                            </select></td>
                            <td><input type="number" name="lines[{{ $i }}][quantity]" value="{{ $l['quantity'] ?? 1 }}" min="1" max="1000" step="1" style="width:90px"></td>
                        </tr>
                    @endforeach
                </tbody>
            </table></div>
            <datalist id="pr-models">@foreach ($models as $m)<option value="{{ $m->name }}" data-cat="{{ $m->category_id }}" data-brand="{{ $m->brand_id }}"></option>@endforeach</datalist>
            <button type="button" class="btn sm" data-add-row="pr-lines">＋ {{ __('Add row') }}</button>
        </div>

        <div class="card mb16">
            <h3>{{ __('Consumables') }}</h3>
            <div class="tbl"><table id="pr-goods">
                <thead><tr><th>{{ __('What you need') }}</th><th>{{ __('Category') }}</th><th style="width:110px">{{ __('Quantity') }}</th></tr></thead>
                <tbody>
                    @foreach ($goodsRows as $i => $g)
                        <tr>
                            <td><input name="goods[{{ $i }}][name]" value="{{ $g['name'] ?? '' }}" list="pr-items" maxlength="255" placeholder="{{ __('For example: Receipt paper 57 mm') }}" data-model style="width:100%;min-width:280px"></td>
                            <td><select name="goods[{{ $i }}][consumable_category_id]" data-cat>
                                <option value="">—</option>
                                @foreach ($consumableCategories as $c)
                                    <option value="{{ $c->id }}" @selected((string) ($g['consumable_category_id'] ?? '') === (string) $c->id)>{{ $c->label() }}</option>
                                    @foreach ($c->children as $sub)<option value="{{ $sub->id }}" @selected((string) ($g['consumable_category_id'] ?? '') === (string) $sub->id)>{{ $c->label() }} › {{ $sub->label() }}</option>@endforeach
                                @endforeach
                            </select></td>
                            <td><input type="number" name="goods[{{ $i }}][quantity]" value="{{ $g['quantity'] ?? '' }}" min="0" step="any" style="width:90px"></td>
                        </tr>
                    @endforeach
                </tbody>
            </table></div>
            <datalist id="pr-items">@foreach ($items as $it)<option value="{{ $it->name }}" data-cat="{{ $it->consumable_category_id }}"></option>@endforeach</datalist>
            <button type="button" class="btn sm" data-add-row="pr-goods">＋ {{ __('Add row') }}</button>
        </div>

        <div class="card mb16">
            <h3>{{ __('Services') }}</h3>
            @if ($options->isEmpty())
                <p class="small muted">{{ __('No installed devices yet: services are asked for the models installed at your branches.') }}</p>
            @else
                <p class="small muted">{{ __('Maintenance and repair of your installed devices. The services you choose become a service agreement with that supplier.') }}</p>
                <div class="grid g3">
                    <div class="fld"><label for="service_from">{{ __('From') }}</label><input id="service_from" type="date" name="service_from" value="{{ $in('service_from') }}"></div>
                    <div class="fld"><label for="service_to">{{ __('To') }}</label><input id="service_to" type="date" name="service_to" value="{{ $in('service_to') }}"></div>
                </div>
                <div class="tbl"><table>
                    <thead><tr><th>{{ __('Model') }}</th><th>{{ __('Installed') }}</th><th>{{ __('Services') }}</th></tr></thead>
                    <tbody>
                        @foreach ($options as $productId => $o)
                            <tr>
                                <td>{{ $o['product']->name }}</td>
                                <td>{{ $o['quantity'] }}</td>
                                <td>
                                    @foreach ($o['templates'] as $t)<label class="chk"><input type="checkbox" name="services[]" value="{{ $productId }}|{{ $t->id }}" @checked(in_array($productId.'|'.$t->id, $asked, true))> {{ $t->label() }}</label>@endforeach
                                    <label class="chk"><input type="checkbox" name="services[]" value="{{ $productId }}|repair" @checked(in_array($productId.'|repair', $asked, true))> {{ __('Repair') }}</label>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table></div>
            @endif
        </div>

        <div class="acts">
            <button type="submit" name="save" value="draft" class="btn">{{ __('Save draft') }}</button>
            <button type="submit" name="save" value="send" class="btn p">{{ __('Send to the suppliers') }}</button>
        </div>
    </form>

    <script>
        (() => {
            // Another empty row: a copy of the last one with the next index.
            document.querySelectorAll('[data-add-row]').forEach(btn => btn.addEventListener('click', () => {
                const body = document.querySelector('#' + btn.dataset.addRow + ' tbody');
                const row = body.lastElementChild.cloneNode(true);
                const n = body.children.length;
                row.querySelectorAll('[name]').forEach(el => {
                    el.name = el.name.replace(/\[\d+\]/, '[' + n + ']');
                    el.value = el.type === 'number' && el.min === '1' ? '1' : '';
                });
                body.appendChild(row);
            }));
            // A name picked from your own models or consumables fills in its category (and brand).
            document.addEventListener('change', e => {
                if (!e.target.matches('[data-model]')) return;
                const opt = [...document.getElementById(e.target.getAttribute('list')).options].find(o => o.value === e.target.value);
                if (!opt) return;
                const row = e.target.closest('tr');
                if (opt.dataset.cat) row.querySelector('[data-cat]').value = opt.dataset.cat;
                if (opt.dataset.brand && row.querySelector('[data-brand]')) row.querySelector('[data-brand]').value = opt.dataset.brand;
            });
        })();
    </script>
@endsection

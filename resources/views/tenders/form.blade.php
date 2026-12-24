@extends('layouts.app')

@section('title', __('Tender'))

{{-- A tender: suppliers chosen as tags; models, consumables and services in tabs; lines added like on a receipt. --}}
@php
    $in = fn ($key, $default = '') => old($key, $pr?->{$key} instanceof \Carbon\CarbonInterface ? $pr->{$key}->toDateString() : ($pr?->{$key} ?? $default));
    $lines = array_values(old('lines', $pr?->lines ?? $picked['lines'] ?? []));
    $goodsRows = array_values(old('goods', $pr?->goods ?? $picked['goods'] ?? []));
    $asked = old('services', collect($pr?->services ?? [])->map(fn ($s) => $s['product_id'].'|'.($s['service'] === 'repair' ? 'repair' : $s['maintenance_template_id']))->all());
    $chosen = old('suppliers', $pr?->suppliers ?? $picked['suppliers'] ?? []);
    $open = (bool) old('open', $pr?->open ?? false);
    // The tab to open: where an error is, else the first one with lines.
    $tab = $errors->has('goods') || $errors->has('goods.*') ? 'goods' : ($errors->has('services') || $errors->has('service_from') ? 'services'
        : ($lines ? 'lines' : ($goodsRows ? 'goods' : ($asked ? 'services' : 'lines'))));
@endphp

@section('content')
    <div class="ph">
        <div>
            <h1>{{ $pr ? __('Tender').' '.$pr->code() : __('New tender') }}</h1>
            <div class="sub">{{ __('Each supplier offers its own models and prices. A different model than asked is marked as a substitute.') }}</div>
        </div>
        <div class="acts"><a class="btn" href="{{ route('tenders.index') }}"><x-icon name="arrow-left" size="15" /> {{ __('Tenders') }}</a></div>
    </div>

    @foreach ($errors->all() as $message)<div class="flash err">{{ $message }}</div>@endforeach

    <form method="POST" action="{{ $pr ? route('tenders.update', $pr) : route('tenders.store') }}" id="tender">
        @csrf
        @if ($pr) @method('PUT') @endif
        <div class="card mb16">
            <h3>{{ __('Document') }}</h3>
            <div class="grid g3">
                <div class="fld" style="grid-column:span 2">
                    <label>{{ __('Who may answer') }}</label>
                    <div class="row" style="gap:16px;flex-wrap:wrap;margin-bottom:8px">
                        <label class="chk"><input type="radio" name="open" value="0" data-open @checked(! $open)> {{ __('Selected suppliers') }}</label>
                        <label class="chk"><input type="radio" name="open" value="1" data-open @checked($open)> {{ __('Any supplier (open tender)') }}</label>
                    </div>
                    <span class="hint" data-open-note @if (! $open) hidden @endif>{{ __('The tender is published on Open tenders on the site without your company name, only your region. Any approved supplier may answer; the one you choose is connected to you.') }}</span>
                    <div data-selected @if ($open) hidden @endif>
                    @if ($suppliers->isEmpty())
                        <span class="hint">{{ __('No suppliers yet. Connect to suppliers on Suppliers first.') }} <a href="{{ route('centers.index') }}">{{ __('Suppliers') }}</a></span>
                    @else
                        <div class="tag-pick" data-tags>
                            @foreach ($chosen as $id)
                                @continue(! $suppliers->has($id))
                                <span class="tag">{{ $suppliers[$id] }}<input type="hidden" name="suppliers[]" value="{{ $id }}"><button type="button" data-untag aria-label="{{ __('Remove') }}">✕</button></span>
                            @endforeach
                            <select id="supplier-pick" aria-label="{{ __('Add a supplier') }}">
                                <option value="">＋ {{ __('Add a supplier') }}</option>
                                @foreach ($suppliers as $id => $name)<option value="{{ $id }}" @disabled(in_array($id, $chosen, true))>{{ $name }}</option>@endforeach
                            </select>
                        </div>
                    @endif
                    </div>
                </div>
                <div class="fld"><label for="reply_by">{{ __('Reply by') }}</label><input id="reply_by" type="date" name="reply_by" value="{{ $pr ? $in('reply_by') : old('reply_by', today()->addDays(10)->toDateString()) }}" min="{{ today()->toDateString() }}"></div>
            </div>
            <div class="fld"><label for="comment">{{ __('Terms of the tender') }}</label><textarea id="comment" name="comment" rows="4" maxlength="5000" placeholder="{{ __('For example: payment terms, delivery address and dates, warranty, documents you need') }}">{{ $in('comment') }}</textarea></div>
        </div>

        <div class="card mb16">
            <nav class="tabs" role="tablist">
                <a role="tab" data-tab="lines">{{ __('Models') }} <span class="muted" data-count="lines"></span></a>
                <a role="tab" data-tab="goods">{{ __('Consumables') }} <span class="muted" data-count="goods"></span></a>
                <a role="tab" data-tab="services">{{ __('Services') }} <span class="muted" data-count="services"></span></a>
            </nav>

            {{-- Models: one line per model, added from the bar on top. --}}
            <div data-pane="lines">
                <div class="add-lines tender-add">
                    <div class="fld">
                        <label for="add-model-cat">{{ __('Category') }}</label>
                        <select id="add-model-cat" data-brand-category>
                            <option value="">—</option>
                            @foreach ($categories as $c)<option value="{{ $c->id }}">{{ $c->parent ? $c->parent->label().' › ' : '' }}{{ $c->label() }}</option>@endforeach
                        </select>
                    </div>
                    <div class="fld">
                        <label for="add-model-brand">{{ __('Brand') }}</label>
                        <select id="add-model-brand" data-brand-filter>@include('partials.brand-options', ['brands' => $brands, 'selected' => null, 'blank' => __('Any brand')])</select>
                    </div>
                    <div class="fld">
                        <label for="add-model-text">{{ __('Description') }} <span class="muted">({{ __('optional') }})</span></label>
                        <textarea id="add-model-text" rows="2" maxlength="2000" placeholder="{{ __('Model, technical parameters, what it is for: for example Dell OptiPlex 7010, i5, 16 GB, SSD 512') }}"></textarea>
                    </div>
                    <div class="fld"><label for="add-model-qty">{{ __('Quantity') }}</label><input id="add-model-qty" type="number" value="1" min="1" max="1000" step="1"></div>
                    <button type="button" class="btn p" data-add="lines"><x-icon name="plus" size="15" /> {{ __('Add line') }}</button>
                </div>
                <span class="err-text" data-add-error="lines" hidden>{{ __('Choose the category and enter the quantity.') }}</span>
                <div class="tbl"><table>
                    <thead><tr><th>{{ __('Category') }}</th><th>{{ __('Brand') }}</th><th>{{ __('Description') }}</th><th style="width:110px">{{ __('Quantity') }}</th><th style="width:40px"></th></tr></thead>
                    <tbody data-rows="lines"></tbody>
                </table></div>
                <p class="empty small" data-empty="lines">{{ __('No lines yet. Add them above, or tick models in Model catalog and press Create tender.') }}</p>
            </div>

            {{-- Consumables: the same, with consumable categories. --}}
            <div data-pane="goods" hidden>
                <div class="add-lines tender-add goods">
                    <div class="fld">
                        <label for="add-item-cat">{{ __('Category') }}</label>
                        <select id="add-item-cat">
                            <option value="">—</option>
                            @foreach ($consumableCategories as $c)
                                <option value="{{ $c->id }}">{{ $c->label() }}</option>
                                @foreach ($c->children as $sub)<option value="{{ $sub->id }}">{{ $c->label() }} › {{ $sub->label() }}</option>@endforeach
                            @endforeach
                        </select>
                    </div>
                    <div class="fld">
                        <label for="add-item-text">{{ __('Description') }} <span class="muted">({{ __('optional') }})</span></label>
                        <textarea id="add-item-text" rows="2" maxlength="2000" placeholder="{{ __('Size, material, what it is for: for example thermal paper 57 mm × 30 m') }}"></textarea>
                    </div>
                    <div class="fld"><label for="add-item-qty">{{ __('Quantity') }}</label><input id="add-item-qty" type="number" min="0" step="any"></div>
                    <button type="button" class="btn p" data-add="goods"><x-icon name="plus" size="15" /> {{ __('Add line') }}</button>
                </div>
                <span class="err-text" data-add-error="goods" hidden>{{ __('Choose the category and enter the quantity.') }}</span>
                <div class="tbl"><table>
                    <thead><tr><th>{{ __('Category') }}</th><th>{{ __('Description') }}</th><th style="width:110px">{{ __('Quantity') }}</th><th style="width:40px"></th></tr></thead>
                    <tbody data-rows="goods"></tbody>
                </table></div>
                <p class="empty small" data-empty="goods">{{ __('No lines yet.') }}</p>
            </div>

            {{-- Services: maintenance and repair of the installed models, for a period. --}}
            <div data-pane="services" hidden>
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
        </div>

        <div class="savebar">
            <button type="submit" name="save" value="draft" class="btn">{{ __('Save draft') }}</button>
            <button type="submit" name="save" value="send" class="btn p">{{ __('Send to the suppliers') }}</button>
        </div>
    </form>

    {{-- Row templates: a copy of the bar's selects, so a line can still be corrected. --}}
    <template id="row-lines"><tr>
        <td><select data-n="category_id" required data-brand-category aria-label="{{ __('Category') }}"></select></td>
        <td><select data-n="brand_id" data-brand-filter aria-label="{{ __('Brand') }}"></select></td>
        <td><textarea data-n="description" rows="2" maxlength="2000" style="width:100%" aria-label="{{ __('Description') }}"></textarea></td>
        <td><input type="number" data-n="quantity" min="1" max="1000" step="1" required style="width:90px" aria-label="{{ __('Quantity') }}"></td>
        <td><button type="button" class="btn sm" data-remove aria-label="{{ __('Remove line') }}"><x-icon name="x" size="15" /></button></td>
    </tr></template>
    <template id="row-goods"><tr>
        <td><select data-n="consumable_category_id" required aria-label="{{ __('Category') }}"></select></td>
        <td><textarea data-n="description" rows="2" maxlength="2000" style="width:100%" aria-label="{{ __('Description') }}"></textarea></td>
        <td><input type="number" data-n="quantity" min="0.001" step="any" required style="width:90px" aria-label="{{ __('Quantity') }}"></td>
        <td><button type="button" class="btn sm" data-remove aria-label="{{ __('Remove line') }}"><x-icon name="x" size="15" /></button></td>
    </tr></template>

    <script>
        (() => {
            const form = document.getElementById('tender');

            // Selected suppliers or an open tender.
            form.querySelectorAll('[data-open]').forEach(r => r.addEventListener('change', () => {
                const open = form.querySelector('[data-open]:checked').value === '1';
                form.querySelector('[data-selected]').hidden = open;
                form.querySelector('[data-open-note]').hidden = !open;
                form.querySelectorAll('[data-selected] input[name="suppliers[]"]').forEach(i => i.disabled = open);
            }));
            // Suppliers as tags: pick one from the list, ✕ takes it away.
            const tags = form.querySelector('[data-tags]');
            if (tags) {
                const pick = tags.querySelector('select');
                pick.addEventListener('change', () => {
                    const opt = pick.selectedOptions[0];
                    if (!opt.value) return;
                    const tag = document.createElement('span');
                    tag.className = 'tag';
                    tag.append(opt.textContent);
                    tag.insertAdjacentHTML('beforeend', `<input type="hidden" name="suppliers[]" value="${opt.value}"><button type="button" data-untag aria-label="{{ __('Remove') }}">✕</button>`);
                    tags.insertBefore(tag, pick);
                    opt.disabled = true;
                    pick.value = '';
                });
                tags.addEventListener('click', e => {
                    const tag = e.target.closest('[data-untag]')?.closest('.tag');
                    if (!tag) return;
                    const id = tag.querySelector('input').value;
                    [...pick.options].find(o => o.value === id).disabled = false;
                    tag.remove();
                });
            }

            // Tabs.
            const show = name => {
                form.querySelectorAll('[data-tab]').forEach(a => a.classList.toggle('on', a.dataset.tab === name));
                form.querySelectorAll('[data-pane]').forEach(p => (p.hidden = p.dataset.pane !== name));
            };
            form.querySelectorAll('[data-tab]').forEach(a => a.addEventListener('click', () => show(a.dataset.tab)));
            show(@json($tab));

            // Lines, as on a receipt: the bar on top adds one, ✕ removes it.
            const bars = {
                lines: { text: '#add-model-text', cat: '#add-model-cat', brand: '#add-model-brand', qty: '#add-model-qty', catField: 'category_id' },
                goods: { text: '#add-item-text', cat: '#add-item-cat', qty: '#add-item-qty', catField: 'consumable_category_id' },
            };
            let next = 0;
            const count = () => {
                for (const kind of ['lines', 'goods']) {
                    const n = form.querySelector(`[data-rows=${kind}]`).children.length;
                    form.querySelector(`[data-count=${kind}]`).textContent = n ? `(${n})` : '';
                    form.querySelector(`[data-empty=${kind}]`).hidden = n > 0;
                }
                const s = form.querySelectorAll('[name="services[]"]:checked').length;
                form.querySelector('[data-count=services]').textContent = s ? `(${s})` : '';
            };
            const add = (kind, data) => {
                const bar = bars[kind], row = document.getElementById('row-' + kind).content.firstElementChild.cloneNode(true), i = next++;
                row.querySelector(`[data-n=${bar.catField}]`).innerHTML = form.querySelector(bar.cat).innerHTML;
                if (bar.brand) row.querySelector('[data-n=brand_id]').innerHTML = form.querySelector(bar.brand).innerHTML;
                row.querySelectorAll('[data-n]').forEach(el => { el.name = `${kind}[${i}][${el.dataset.n}]`; el.value = data[el.dataset.n] ?? ''; });
                form.querySelector(`[data-rows=${kind}]`).append(row);
                window.fitBrands?.(row);
                count();
            };
            for (const [kind, bar] of Object.entries(bars)) {
                const text = form.querySelector(bar.text), cat = form.querySelector(bar.cat);
                const go = () => {
                    const data = { description: text.value.trim(), [bar.catField]: cat.value, quantity: form.querySelector(bar.qty).value };
                    if (bar.brand) data.brand_id = form.querySelector(bar.brand).value;
                    const bad = !data[bar.catField] || !(parseFloat(data.quantity) > 0);
                    form.querySelector(`[data-add-error=${kind}]`).hidden = !bad;
                    if (bad) return;
                    add(kind, data);
                    text.value = '';
                    if (kind === 'goods') form.querySelector(bar.qty).value = '';
                    cat.focus();
                };
                form.querySelector(`[data-add=${kind}]`).addEventListener('click', go);
                // Enter adds the line instead of sending the form; Shift+Enter is a new line in the description.
                cat.closest('.add-lines').addEventListener('keydown', e => { if (e.key === 'Enter' && !e.shiftKey) { e.preventDefault(); go(); } });
            }
            form.addEventListener('click', e => { if (e.target.closest('[data-remove]')) { e.target.closest('tr').remove(); count(); } });
            form.addEventListener('change', e => { if (e.target.name === 'services[]') count(); });

            @json($lines).forEach(l => add('lines', l));
            @json($goodsRows).forEach(g => add('goods', g));
            count();
        })();
    </script>
@endsection

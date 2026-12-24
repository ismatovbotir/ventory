{{-- Device lines of a document: one row per model (quantity, price), its devices in a modal (IDs button).
     Each device is posted as lines[i][product_id|id|inventory|serial|price] (+ place|faulty|employee_id when $places is given, with $employees).
     With $serialsOnly the inventory numbers are hidden (a sale: the client gives its own).
     The page provides #add-product (+ #add-product-list), #add-qty, #add-price, #add-lines and, with places, #add-place. --}}
@php
    $places ??= null;
    $serialsOnly ??= false;
@endphp
{{-- One row per model; its devices (inventory numbers and serials) are edited in a modal from the IDs button. --}}
<div class="tbl">
    <table id="items">
        <thead>
            <tr>
                <th style="width:36px">#</th><th>{{ __('Model') }}</th>
                @if ($places)<th>{{ __('Place') }}</th><th>{{ __('Faulty') }}</th><th>{{ __('Responsible') }}</th>@endif<th style="width:110px">{{ __('Quantity') }}</th>
                <th style="width:150px">{{ __('Price per device') }}</th><th style="width:140px">{{ __('Sum') }}</th><th>{{ $serialsOnly ? __('Serial numbers') : __('IDs') }}</th><th style="width:40px"></th>
            </tr>
        </thead>
        <tbody></tbody>
    </table>
</div>
<p class="empty" id="no-lines" @if ($lines) hidden @endif>{{ __('No lines yet: choose a model and quantity, then press Add lines.') }}</p>
<div id="unit-modals"></div>
@php
    $initial = collect($lines)->values()->map(fn ($l) => [
        'product_id' => $l['product_id'], 'name' => $names[$l['product_id']] ?? '—', 'id' => $l['id'] ?? '', 'inventory' => $l['inventory'] ?? '',
        'serial' => $l['serial'] ?? '', 'price' => $l['price'] ?? '',
        'place' => $l['place'] ?? '', 'faulty' => ! empty($l['faulty']) ? 1 : '', 'employee_id' => $l['employee_id'] ?? '',
        'problem' => collect([($l['inv_state'] ?? null) ? __('serial.'.$l['inv_state']) : null, (($l['state'] ?? 'ok') !== 'ok') ? __('serial.'.$l['state']) : null])->filter()->implode(' · '),
    ]);
    $people = collect($places ? $employees : [])->map(fn ($e) => ['v' => $e->id, 'n' => $e->label()])->values();
    $texts = [
        'ids' => $serialsOnly ? __('Serial numbers') : __('IDs'), 'serials' => __(':n of :count with a serial'), 'problems' => __(':count with problems'), 'done' => __('Done'),
        'title' => $serialsOnly ? __(':model: serial numbers') : __(':model: inventory numbers and serials'), 'inventory' => __('Inventory number'), 'serial' => __('Serial number'),
        'remove' => __('Remove line'), 'hint' => __('Scan or type a serial number and press Enter: it fills the next line from top to bottom. Click a line to fill it again. A column pasted from Excel or 1C fills lines in order.'),
        'scan' => __('Serial number: scan or type, then Enter'), 'clear' => __('Clear serial number'), 'full' => __('Every device has a serial number.'), 'twice' => __('This serial number is already in the list.'),
        'close' => __('Close'), 'count' => __(':count devices, :serials with a serial number'),
    ];
    $placeOptions = collect($places ?? [])->filter(fn ($l) => count($l))->map(fn ($l) => collect($l)->map(fn ($n, $v) => ['v' => $v, 'n' => $n])->values());
@endphp
<script>
    // Receipt: one row per model (quantity, price); its devices are edited in a modal (IDs button).
    // Each device is still posted as lines[i][product_id|id|inventory|serial|price], so saving is unchanged.
    (() => {
        const body = document.querySelector('#items tbody'), modals = document.getElementById('unit-modals'),
            out = document.getElementById('line-count'), empty = document.getElementById('no-lines');
        if (!body) return;
        const T = @json($texts), serialsOnly = @json($serialsOnly);
        // Opening balance: every model row also has a place (warehouse or branch), faulty and a responsible person.
        const places = @json($places ? $placeOptions : null), X = places ? ['place', 'faulty', 'employee_id'] : [], people = @json($people);
        const E = '0123456789ABCDEFGHJKMNPQRSTVWXYZ';
        const ulid = () => {
            let t = Date.now(), s = '';
            for (let i = 0; i < 10; i++) { s = E[t % 32] + s; t = Math.floor(t / 32); }
            crypto.getRandomValues(new Uint8Array(16)).forEach(b => s += E[b % 32]);
            return s;
        };
        const esc = v => String(v ?? '').replace(/[&<>"']/g, c => ({'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'}[c]));
        const money = n => new Intl.NumberFormat('ru-RU', { maximumFractionDigits: 2 }).format(n);
        let next = 0, gid = 0;

        // One device line inside a group's modal.
        const unitRow = (u) => {
            const i = next++;
            return `<tr data-unit style="cursor:pointer">
                <td class="muted small n"></td>
                <td class="mono"><input type="hidden" name="lines[${i}][product_id]" value="${esc(u.product_id)}"><input type="hidden" name="lines[${i}][id]" value="${esc(u.id)}">
                    <input type="hidden" name="lines[${i}][price]" value="${esc(u.price)}" data-price>
                    ${X.map(k => `<input type="hidden" name="lines[${i}][${k}]" value="${esc(u[k])}" data-x="${k}">`).join('')}
                    ${serialsOnly ? '' : `<input type="hidden" name="lines[${i}][inventory]" value="${esc(u.inventory)}">${esc(u.inventory)}`}</td>
                <td class="mono"><input type="hidden" name="lines[${i}][serial]" value="${esc(u.serial)}" data-serial><span data-serial-text>${esc(u.serial) || '—'}</span>
                    ${u.problem ? ` <span class="badge b-red" data-problem>${esc(u.problem)}</span>` : ''}</td>
                <td><button type="button" class="btn sm" data-clear-serial aria-label="${esc(T.clear)}" title="${esc(T.clear)}" ${u.serial ? '' : 'hidden'}><x-icon name="x" size="15" /></button></td>
            </tr>`;
        };
        const newUnit = (g) => { const id = ulid(); return { product_id: g.product_id, id: id.toLowerCase(), inventory: id, serial: '', price: g.price, problem: '',
            place: g.place ?? '', faulty: g.faulty ?? '', employee_id: g.employee_id ?? '' }; };
        const placeSelect = (sel) => `<option value=""></option>` + Object.entries(places).map(([group, list]) => `<optgroup label="${esc(group)}">`
            + list.map(o => `<option value="${esc(o.v)}" ${o.v === sel ? 'selected' : ''}>${esc(o.n)}</option>`).join('') + '</optgroup>').join('');
        const extraCells = (x, name) => places ? `<td><select data-gx="place" aria-label="${esc(name)}">${placeSelect(x.place)}</select></td>
            <td><input type="checkbox" value="1" data-gx="faulty" ${x.faulty ? 'checked' : ''} aria-label="${esc(name)}"></td>
            <td><select data-gx="employee_id" style="width:150px" aria-label="${esc(name)}"><option value=""></option>${people.map(p => `<option value="${esc(p.v)}" ${p.v === x.employee_id ? 'selected' : ''}>${esc(p.n)}</option>`).join('')}</select></td>` : '';

        // A group: summary row in the document + a modal with its devices.
        const addGroup = (product_id, name, price, units, x = {}) => {
            const id = 'units-' + (++gid), g = { id, product_id, price };
            body.insertAdjacentHTML('beforeend', `<tr data-group="${id}">
                <td class="muted small gn"></td>
                <td class="b">${esc(name)}</td>${extraCells(x, name)}
                <td><input type="number" min="1" max="1000" step="1" value="${units.length}" data-qty aria-label="${esc(name)}"></td>
                <td><input type="number" min="0" step="0.01" value="${esc(price)}" data-group-price aria-label="${esc(name)}"></td>
                <td class="mono" data-sum></td>
                <td><button type="button" class="btn sm" data-open-modal="${id}">${esc(T.ids)} <span data-ids></span></button> <span class="small" data-info></span></td>
                <td><button type="button" class="btn sm" data-remove-group aria-label="${esc(T.remove)}"><x-icon name="x" size="15" /></button></td>
            </tr>`);
            modals.insertAdjacentHTML('beforeend', `<div class="ov" id="${id}" data-modal hidden>
                <div class="modal" role="dialog" aria-modal="true" style="width:1000px">
                    <div class="mh"><h3>${esc(T.title.replace(':model', name))}</h3><button type="button" class="btn sm" data-close-modal aria-label="${esc(T.close)}"><x-icon name="x" size="15" /></button></div>
                    <div class="mb"><p class="small muted" style="margin-top:0">${esc(T.hint)}</p>
                        <div class="fld" style="margin-bottom:12px"><input type="text" class="mono" maxlength="100" autocomplete="off" placeholder="${esc(T.scan)}" aria-label="${esc(T.scan)}" data-scan>
                            <span class="small" data-scan-msg></span></div>
                        <div class="tbl"><table class="inv-table"><thead><tr><th style="width:36px">#</th><th>${serialsOnly ? '' : esc(T.inventory)}</th><th>${esc(T.serial)}</th><th style="width:40px"></th></tr></thead>
                        <tbody>${units.map(unitRow).join('')}</tbody></table></div></div>
                    <div class="mf"><button type="button" class="btn p" data-close-modal>${esc(T.done)}</button></div>
                </div></div>`);
            refresh();
            return g;
        };
        const groupParts = (row) => ({ row, modal: document.getElementById(row.dataset.group), tbody: document.getElementById(row.dataset.group).querySelector('tbody') });

        const refresh = () => {
            let devices = 0, serials = 0;
            [...body.rows].forEach((row, k) => {
                const { tbody } = groupParts(row);
                const rows = [...tbody.rows], n = rows.length;
                rows.forEach((r, j) => r.querySelector('.n').textContent = j + 1);
                const withSerial = rows.filter(r => r.querySelector('[data-serial]').value.trim() !== '').length;
                const problems = tbody.querySelectorAll('[data-problem]').length;
                const price = parseFloat(row.querySelector('[data-group-price]').value) || 0;
                row.querySelector('.gn').textContent = k + 1;
                row.querySelector('[data-qty]').value = n;
                row.querySelector('[data-sum]').textContent = price ? money(price * n) : '—';
                row.querySelector('[data-ids]').textContent = '(' + n + ')';
                row.querySelector('[data-info]').innerHTML = problems
                    ? `<span class="red">${esc(T.problems.replace(':count', problems))}</span>`
                    : `<span class="muted">${esc(T.serials.replace(':n', withSerial).replace(':count', n))}</span>`;
                devices += n; serials += withSerial;
            });
            out.textContent = '· ' + T.count.replace(':count', devices).replace(':serials', serials);
            empty.hidden = body.rows.length > 0;
        };

        // Typed model -> catalog model: exact name, else part number (case-insensitive).
        const models = [...document.querySelectorAll('#add-product-list option')].map(o => ({ id: o.dataset.id, name: o.value, part: o.textContent.trim() }));
        const findModel = text => {
            const t = text.trim().toLowerCase();
            return t === '' ? null : models.find(m => m.name.toLowerCase() === t) ?? models.find(m => m.part && m.part.toLowerCase() === t) ?? null;
        };
        const modelInput = document.getElementById('add-product'), modelError = document.getElementById('add-product-error');
        modelInput.addEventListener('input', () => { modelError.hidden = true; });
        modelInput.addEventListener('keydown', e => { if (e.key === 'Enter') { e.preventDefault(); document.getElementById('add-lines').click(); } });
        const add = (model, qty, price, x = {}) => {
            const g = { product_id: model.id, price, ...x };
            addGroup(model.id, model.name, price, Array.from({ length: qty }, () => newUnit(g)), x);
        };
        document.getElementById('add-lines').addEventListener('click', () => {
            const model = findModel(modelInput.value);
            if (!model) { modelError.hidden = false; modelInput.focus(); return; }
            const qty = Math.max(1, Math.min(1000, parseInt(document.getElementById('add-qty').value, 10) || 1));
            add(model, qty, document.getElementById('add-price').value, places ? { place: document.getElementById('add-place')?.value ?? '' } : {});
            modelInput.value = ''; document.getElementById('add-qty').value = 1; modelInput.focus();
        });

        // Lines coming back from "Check" or a validation error: same model and price in a row = one group.
        const initial = @json($initial);
        initial.reduce((groups, u) => {
            const last = groups[groups.length - 1];
            const same = last && last.product_id === u.product_id && String(last.price) === String(u.price) && X.every(k => String(last.x[k] ?? '') === String(u[k] ?? ''));
            if (same) last.units.push(u);
            else groups.push({ product_id: u.product_id, name: u.name, price: u.price, units: [u], x: Object.fromEntries(X.map(k => [k, u[k]])) });
            return groups;
        }, []).forEach(g => addGroup(g.product_id, g.name, g.price, g.units, g.x));
        // Models ticked on the catalog list: one device each to start with.
        @if (! $lines && request('products'))
            @php
                $ticked = array_values(array_filter((array) request('products'), 'is_string'));
            @endphp
            for (const id of @json($ticked)) { const m = models.find(x => x.id === id); if (m) add(m, 1, ''); }
        @endif

        // Summary row: quantity adds or removes devices at the end; price goes to every device; ✕ removes the model.
        body.addEventListener('change', e => {
            const row = e.target.closest('tr[data-group]');
            if (!row) return;
            const { tbody } = groupParts(row);
            if (e.target.matches('[data-qty]')) {
                const want = Math.max(1, Math.min(1000, parseInt(e.target.value, 10) || 1));
                const g = { product_id: tbody.querySelector('input[name$="[product_id]"]').value, price: row.querySelector('[data-group-price]').value,
                    ...Object.fromEntries(X.map(k => { const el = row.querySelector(`[data-gx="${k}"]`); return [k, el.type === 'checkbox' ? (el.checked ? 1 : '') : el.value]; })) };
                while (tbody.rows.length < want) tbody.insertAdjacentHTML('beforeend', unitRow(newUnit(g)));
                while (tbody.rows.length > want) tbody.lastElementChild.remove();
            }
            if (e.target.matches('[data-group-price]')) tbody.querySelectorAll('[data-price]').forEach(i => i.value = e.target.value);
            if (e.target.matches('[data-gx]')) { const k = e.target.dataset.gx, v = e.target.type === 'checkbox' ? (e.target.checked ? 1 : '') : e.target.value;
                tbody.querySelectorAll(`[data-x="${k}"]`).forEach(i => i.value = v); }
            refresh();
        });
        body.addEventListener('click', e => {
            const row = e.target.closest('tr[data-group]');
            if (row && e.target.closest('[data-remove-group]')) { groupParts(row).modal.remove(); row.remove(); refresh(); }
        });
        body.addEventListener('keydown', e => { if (e.key === 'Enter' && e.target.tagName === 'INPUT' && e.target.type !== 'checkbox') { e.preventDefault(); e.target.dispatchEvent(new Event('change', { bubbles: true })); } });

        // Inside a modal: remove a device (the last one removes the model), scanner Enter moves down, paste fills downward.
        // ✕ clears that device's serial only; the number of devices changes with Quantity.
        modals.addEventListener('click', e => {
            if (!e.target.closest('[data-clear-serial]')) return;
            const modal = e.target.closest('[data-modal]'), tr = e.target.closest('tr');
            tr.querySelector('[data-serial]').value = '';
            tr.querySelector('[data-serial-text]').textContent = '—';
            tr.querySelector('[data-problem]')?.remove();
            e.target.closest('[data-clear-serial]').hidden = true;
            mark(modal, tr);
            refresh();
        });
        // One input on top fills the serials in order, top to bottom; clicking a line makes it the next one.
        // When every line has a serial the input is disabled (click a line to change its serial).
        const target = (modal) => modal.querySelector('tr.is-next') ?? [...modal.querySelector('tbody').rows].find(r => !r.querySelector('[data-serial]').value);
        const mark = (modal, tr) => {
            modal.querySelectorAll('tr.is-next').forEach(r => { r.classList.remove('is-next'); r.style.background = ''; });
            const next = tr ?? target(modal), input = modal.querySelector('[data-scan]'), msg = modal.querySelector('[data-scan-msg]');
            input.disabled = !next;
            if (next) {
                next.classList.add('is-next'); next.style.background = '#eef4ff'; next.scrollIntoView({ block: 'nearest' });
                if (msg.classList.contains('grn')) msg.textContent = '';
                input.focus();
            } else { msg.className = 'small grn'; msg.textContent = T.full; }
        };
        const fill = (modal, value) => {
            const msg = modal.querySelector('[data-scan-msg]'), tr = target(modal);
            value = value.trim().toUpperCase();
            if (!value || !tr) return !!tr;
            if ([...modal.querySelectorAll('[data-serial]')].some(i => i !== tr.querySelector('[data-serial]') && i.value.toUpperCase() === value)) {
                msg.className = 'small red'; msg.textContent = T.twice + ' ' + value; return false;
            }
            msg.textContent = '';
            tr.querySelector('[data-serial]').value = value;
            tr.querySelector('[data-serial-text]').textContent = value;
            tr.querySelector('[data-problem]')?.remove();
            tr.querySelector('[data-clear-serial]').hidden = false;
            tr.classList.remove('is-next'); tr.style.background = '';
            mark(modal);
            return true;
        };
        modals.addEventListener('keydown', e => {
            if (e.key !== 'Enter' || !e.target.matches('[data-scan]')) return;
            e.preventDefault();
            if (fill(e.target.closest('[data-modal]'), e.target.value)) e.target.value = '';
            else e.target.select();
            refresh();
        });
        modals.addEventListener('paste', e => {
            if (!e.target.matches('[data-scan]')) return;
            const text = (e.clipboardData || window.clipboardData).getData('text');
            if (!/\r|\n/.test(text.trim())) return;
            e.preventDefault();
            const modal = e.target.closest('[data-modal]');
            text.replace(/\r/g, '').split('\n').map(l => l.split(/\t|;/)[0]).filter(l => l.trim() !== '').every(v => fill(modal, v));
            refresh();
        });
        modals.addEventListener('click', e => {
            const tr = e.target.closest('tr[data-unit]');
            if (!tr || e.target.closest('button')) return;
            mark(tr.closest('[data-modal]'), tr);
        });
        // Opening a modal: point at the first line without a serial.
        document.addEventListener('click', e => {
            const id = e.target.closest('#items [data-open-modal]')?.dataset.openModal;
            if (id) setTimeout(() => mark(document.getElementById(id)));
        });
        // Open the first model with problems after "Check".
        document.querySelector('#items [data-info] .red')?.closest('tr').querySelector('[data-open-modal]').click();
    })();
</script>

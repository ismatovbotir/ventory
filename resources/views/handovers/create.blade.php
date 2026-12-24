@extends('layouts.app')

@section('title', __('handover.'.$type))

@php
    $return = $type === 'return';
    $give = $type === 'give';
    $lookup = route('handovers.lookup', ['type' => $type]);
    $texts = [
        'remove' => __('Remove line'), 'twice' => __('Already in the list'), 'faulty' => __('Faulty'), 'failed' => __('Not found: check the connection and scan again'),
        'none' => $give ? __('Not found among working devices in warehouses') : __('Not found among devices at branches'),
    ];
@endphp

@section('content')
    <div class="ph">
        <div>
            <h1>{{ __('handover.'.$type) }}</h1>
            <div class="sub">{{ __('handover.hint.'.$type) }}</div>
        </div>
        <div class="acts"><a class="btn" href="{{ route('handovers.index') }}"><x-icon name="arrow-left" size="15" /> {{ __('Handover') }}</a></div>
    </div>

    <nav class="tabs">
        @foreach (\App\Models\Handover::TYPES as $t)<a href="{{ route('handovers.create', ['type' => $t]) }}" class="{{ $t === $type ? 'on' : '' }}">{{ __('handover.'.$t) }}</a>@endforeach
    </nav>

    <form method="POST" action="{{ route('handovers.store') }}" id="handover">
        @csrf
        <input type="hidden" name="type" value="{{ $type }}">
        <div class="card mb16">
            <div class="grid g3">
                <div class="fld">
                    <label for="employee_id">{{ $return ? __('Who gives back') : __('Who receives') }}</label>
                    <select id="employee_id" name="employee_id" required>@include('partials.employee-options', ['selected' => old('employee_id', $return ? $from : null)])</select>
                    @if ($badge)<span class="hint">{{ __('This person confirms by scanning their badge.') }}</span>@endif
                    @error('employee_id')<span class="err-text">{{ $message }}</span>@enderror
                </div>
                @if ($give)
                    <div class="fld">
                        <label for="branch_id">{{ __('Branch') }}</label>
                        <select id="branch_id" name="branch_id" required>
                            <option value="">—</option>
                            @foreach ($branches as $b)<option value="{{ $b->id }}" @selected(old('branch_id') === $b->id)>{{ $b->name }}</option>@endforeach
                        </select>
                        @error('branch_id')<span class="err-text">{{ $message }}</span>@enderror
                    </div>
                @endif
                @if ($return)
                    <div class="fld">
                        <label for="warehouse_id">{{ __('To warehouse') }}</label>
                        <select id="warehouse_id" name="warehouse_id" required>
                            @foreach ($warehouses as $w)<option value="{{ $w->id }}" @selected(old('warehouse_id') === $w->id)>{{ $w->name }}</option>@endforeach
                        </select>
                        @error('warehouse_id')<span class="err-text">{{ $message }}</span>@enderror
                    </div>
                @else
                    <div class="fld">
                        <label for="place">{{ __('Area or spot') }}</label>
                        <select id="place" name="place" @if ($give) data-inside="branch_id" @endif>@include('partials.area-options', ['selected' => old('place')])</select>
                        <span class="hint">{{ $give ? __('Empty: the main area.') : __('Empty: the devices stay where they are.') }}</span>
                        @error('area_id')<span class="err-text">{{ $message }}</span>@enderror
                        @error('spot_id')<span class="err-text">{{ $message }}</span>@enderror
                    </div>
                @endif
                <div class="fld" style="grid-column:1/-1"><label for="comment">{{ __('Comment') }}</label><textarea id="comment" name="comment" rows="3" maxlength="1000">{{ old('comment') }}</textarea></div>
            </div>
        </div>

        <div class="card mb16">
            <h3>{{ __('Devices') }} <span class="small muted" id="count"></span></h3>
            <div class="fld" style="max-width:420px">
                <label for="scan">{{ __('Scan a device') }}</label>
                <input id="scan" class="mono" autocomplete="off" autofocus maxlength="500">
                <span class="hint">{{ __('Serial, inventory or ERP number, or the QR label.') }}@unless ($return) {{ __('The QR code of an area or spot chooses the place.') }}@endunless</span>
                <span class="err-text" id="scan-error" role="alert"></span>
            </div>
            @error('items')<p class="err-text">{{ $message }}</p>@enderror
            <div class="tbl"><table>
                <thead><tr><th>#</th><th>{{ __('Device') }}</th><th>{{ __('Now at') }}</th><th>{{ __('Responsible person') }}</th>@if ($return)<th>{{ __('Faulty') }}</th>@endif<th></th></tr></thead>
                <tbody id="rows"></tbody>
            </table></div>
            <p class="empty" id="none">{{ __('No lines yet: scan or type a device.') }}</p>
            <button type="submit" class="btn p" style="margin-top:12px">{{ $badge ? __('Save and wait for the badge') : __('Save') }}</button>
            @unless ($badge)<span class="small muted" style="margin-left:8px">{{ __('The devices move as soon as you save.') }}</span>@endunless
        </div>
    </form>
    <script>
        (() => {
            const T = @json($texts), url = @json($lookup), isReturn = @json($return);
            const rows = document.getElementById('rows'), none = document.getElementById('none'), scan = document.getElementById('scan'), error = document.getElementById('scan-error'), count = document.getElementById('count');
            const esc = v => String(v ?? '').replace(/[&<>"']/g, c => ({'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'}[c]));
            const renumber = () => {
                [...rows.rows].forEach((tr, i) => { tr.cells[0].textContent = i + 1; tr.querySelectorAll('[data-n]').forEach(el => { el.name = `items[${i}][${el.dataset.n}]`; }); });
                none.hidden = rows.rows.length > 0; count.textContent = rows.rows.length ? '· ' + rows.rows.length : '';
            };
            const has = id => [...rows.querySelectorAll('[data-n=asset_id]')].some(i => i.value === id);
            const add = d => {
                const tr = rows.insertRow();
                tr.innerHTML = `<td></td><td><input type="hidden" data-n="asset_id" value="${esc(d.id)}"><b>${esc(d.model)}</b> <span class="mono small">${esc(d.serial ?? '')}</span><div class="small muted mono">${esc(d.inventory)}</div></td>`
                    + `<td>${esc(d.place)}</td><td>${esc(d.person ?? '—')}</td>`
                    + (isReturn ? `<td><input type="checkbox" data-n="faulty" value="1" ${d.faulty ? 'checked' : ''} aria-label="${esc(T.faulty)}: ${esc(d.serial ?? d.inventory)}"></td>` : '')
                    + `<td><button type="button" class="btn sm" data-rm aria-label="${esc(T.remove)}"><x-icon name="x" size="15" /></button></td>`;
            };
            @json($lines).forEach(add); renumber();
            rows.addEventListener('click', e => { if (e.target.closest('[data-rm]')) { e.target.closest('tr').remove(); renumber(); } });
            // One after another, so a fast scanner loses nothing.
            let queue = Promise.resolve();
            scan.addEventListener('keydown', e => {
                if (e.key !== 'Enter') return;
                e.preventDefault();
                const code = scan.value.trim(); scan.value = '';
                if (!code) return;
                queue = queue.then(async () => {
                    try {
                        const r = await fetch(url + '&code=' + encodeURIComponent(code), { headers: { Accept: 'application/json' } });
                        if (!r.ok) throw new Error();
                        const { place, devices: found } = await r.json();
                        if (place) {
                            const branch = document.getElementById('branch_id'), inside = document.getElementById('place');
                            if (branch) { branch.value = place.branch; branch.dispatchEvent(new Event('change', { bubbles: true })); }
                            inside.value = place.value; error.textContent = '';
                            return;
                        }
                        const fresh = found.filter(d => !has(d.id));
                        fresh.forEach(add); renumber();
                        error.textContent = fresh.length ? '' : code + ': ' + (found.length ? T.twice : T.none);
                    } catch { error.textContent = code + ': ' + T.failed; }
                });
            });
        })();
    </script>
@endsection

@extends('layouts.app')

@section('title', $doc->code())

@section('content')
    <div class="ph">
        <div>
            <h1><x-place-link :location="$doc->location" /> <span class="mono">{{ $doc->code() }}</span> <span class="badge {{ \App\Models\Stocktake::BADGES[$doc->status] }}">{{ __('stocktake.'.$doc->status) }}</span></h1>
            <div class="sub">{{ __('Inventory count') }} · {{ $doc->date->format('d.m.Y') }} · {{ $doc->user?->name }}@if ($doc->comment) · {{ $doc->comment }}@endif
                @if ($doc->isFinished()) · {{ __('Finished by') }}: {{ $doc->finisher?->name }}, {{ $doc->finished_at->format('d.m.Y H:i') }}@endif</div>
        </div>
        <div class="acts no-print">
            @if (! $doc->isFinished() && (auth()->user()->can('stocktake.finish') || ($doc->isCounting() && $doc->user_id === auth()->id())))
                <form method="POST" action="{{ route('stocktakes.destroy', $doc) }}">@csrf @method('DELETE')<button type="submit" class="btn">{{ __('Delete') }}</button></form>
            @endif
            @if ($doc->status === 'counting')
                @can('stocktake.count')<form method="POST" action="{{ route('stocktakes.submit', $doc) }}">@csrf<button type="submit" class="btn">{{ __('Send for review') }}</button></form>@endcan
            @endif
            @if ($doc->status === 'review')
                @can('stocktake.finish')<form method="POST" action="{{ route('stocktakes.reopen', $doc) }}">@csrf<button type="submit" class="btn"><x-icon name="undo" size="15" /> {{ __('Return to counting') }}</button></form>@endcan
            @endif
            @if (! $doc->isFinished())
                @can('stocktake.finish')<form method="POST" action="{{ route('stocktakes.finish', $doc) }}" id="finish-form">@csrf<input type="hidden" name="reviewed" value="1"><button type="submit" class="btn p">{{ __('Finish count') }}</button></form>@endcan
            @endif
            <button type="button" class="btn" onclick="window.print()"><x-icon name="printer" size="15" /> {{ __('Print') }}</button>
            <a class="btn" href="{{ route('stocktakes.index') }}"><x-icon name="arrow-left" size="15" /> {{ __('Inventory count') }}</a>
        </div>
    </div>
    <x-doc-steps :steps="['counting' => __('stocktake.counting'), 'review' => __('stocktake.review'), 'finished' => __('stocktake.finished')]" :current="$doc->status" />
    @foreach (['finish', 'assets'] as $field)@error($field)<div class="flash err">{{ $message }}</div>@enderror @endforeach

    @if ($doc->correction)
        <div class="card mb16">{{ __('Missing devices') }}: <a class="b" href="{{ route('corrections.show', $doc->correction) }}">{{ __('correction.writeoff') }} {{ $doc->correction->code() }}</a> <span class="badge {{ $doc->correction->isDraft() ? 'b-amb' : 'b-grn' }}">{{ __('receipt.'.$doc->correction->status) }}</span></div>
    @endif

    @if ($doc->isCounting())
        @can('stocktake.count')
            <form method="POST" action="{{ route('stocktakes.scan', $doc) }}" class="card mb16 no-print" data-scan>
                @csrf
                @if ($branch)
                    <div class="fld">
                        <label for="place">{{ __('Area or spot') }}</label>
                        <select id="place" name="place">@include('partials.area-options', ['branches' => [$branch], 'selected' => $place])</select>
                        <span class="hint">{{ __('Optional: scan the QR code of an area or spot, or choose it here. The next devices are counted there.') }}</span>
                    </div>
                @endif
                <div class="fld" style="margin:0">
                    <label for="code">{{ __('Scan a device') }}</label>
                    <div style="display:flex;gap:8px"><input id="code" name="code" autocomplete="off" autofocus required maxlength="500" class="mono" style="flex:1"><button type="submit" class="btn p">OK</button></div>
                    <span class="hint">{{ __('Serial, inventory or ERP number, or the QR label.') }}</span>
                    <div id="scan-message" class="flash" role="status" aria-live="polite" style="margin:10px 0 0" hidden></div>
                    @error('code')<span class="err-text">{{ $message }}</span>@enderror
                </div>
            </form>
        @endcan
    @elseif ($doc->status === 'review')
        <div class="card mb16 no-print">{{ __('Counting is done. An administrator checks the differences and finishes the count.') }}</div>
    @endif

    <div id="count-lists">@include('stocktakes.lists')</div>

    <div class="sign-lines">
        <div>{{ __('Compiled by') }}: ____________________</div>
        <div>{{ __('Approved') }}: ____________________</div>
    </div>

    <script>
        // Scans are sent one after another without reloading, so a fast scanner loses nothing.
        (() => {
            const lists = document.getElementById('count-lists'), message = document.getElementById('scan-message'), code = document.getElementById('code'), place = document.getElementById('place');
            if (!message) return;
            let queue = Promise.resolve();
            const say = (text, state) => { message.hidden = false; message.textContent = text; message.className = 'flash' + (['found', 'again', 'place'].includes(state) ? '' : ' err'); };
            // The place stays in the address, so reloading the page keeps it.
            const keep = () => { const u = new URL(location); place.value ? u.searchParams.set('place', place.value) : u.searchParams.delete('place'); history.replaceState(null, '', u); };
            place?.addEventListener('change', () => { keep(); code?.focus(); });
            document.addEventListener('submit', (e) => {
                const form = e.target.closest('[data-scan]');
                if (!form) return;
                e.preventDefault();
                const body = new FormData(form), url = form.action;
                if (code && form.contains(code)) code.value = '';
                queue = queue.then(async () => {
                    // Read here, not when scanned: a place scanned just before may still be on its way.
                    if (place) body.set('place', place.value);
                    try {
                        const r = await fetch(url, { method: 'POST', headers: { Accept: 'application/json' }, body });
                        const data = await r.json();
                        say((r.ok || !body.get('code') ? '' : body.get('code') + ': ') + data.message, r.ok ? data.state : 'error');
                        if (r.ok) {
                            const boxes = () => [...lists.querySelectorAll('[form="finish-form"]')];
                            const ticks = new Map(boxes().map(c => [c.name + c.value, c.checked]));
                            lists.innerHTML = data.html;
                            boxes().forEach(c => { c.checked = ticks.get(c.name + c.value) ?? c.checked; });
                            if (data.place && place) {
                                if (![...place.options].some(o => o.value === data.place.value)) place.add(new Option(data.place.name, data.place.value));
                                place.value = data.place.value;
                                keep();
                            }
                        }
                    } catch { say(@json(__('Not saved, check the connection and scan again')) + (body.get('code') ? ': ' + body.get('code') : ''), 'error'); }
                    code?.focus();
                });
            });
        })();
    </script>
@endsection

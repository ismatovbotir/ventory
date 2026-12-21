@extends('layouts.app')

@section('title', $doc->code())

@section('content')
    <div class="ph">
        <div>
            <h1>{{ $doc->location->name }} <span class="mono">{{ $doc->code() }}</span> <span class="badge {{ \App\Models\Stocktake::BADGES[$doc->status] }}">{{ __('stocktake.'.$doc->status) }}</span></h1>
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
                @can('stocktake.finish')<form method="POST" action="{{ route('stocktakes.reopen', $doc) }}">@csrf<button type="submit" class="btn">↺ {{ __('Return to counting') }}</button></form>@endcan
            @endif
            @if (! $doc->isFinished())
                @can('stocktake.finish')<form method="POST" action="{{ route('stocktakes.finish', $doc) }}" id="finish-form">@csrf<button type="submit" class="btn p">{{ __('Finish count') }}</button></form>@endcan
            @endif
            <button type="button" class="btn" onclick="window.print()">⎙ {{ __('Print') }}</button>
            <a class="btn" href="{{ route('stocktakes.index') }}">← {{ __('Inventory count') }}</a>
        </div>
    </div>
    @error('finish')<div class="flash err">{{ $message }}</div>@enderror

    @if ($doc->correction)
        <div class="card mb16">{{ __('Missing devices') }}: <a class="b" href="{{ route('corrections.show', $doc->correction) }}">{{ __('correction.writeoff') }} {{ $doc->correction->code() }}</a> <span class="badge {{ $doc->correction->isDraft() ? 'b-amb' : 'b-grn' }}">{{ __('receipt.'.$doc->correction->status) }}</span></div>
    @endif

    @if ($doc->isCounting())
        @can('stocktake.count')
            <form method="POST" action="{{ route('stocktakes.scan', $doc) }}" class="card mb16 no-print" data-scan>
                @csrf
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
            const lists = document.getElementById('count-lists'), message = document.getElementById('scan-message'), code = document.getElementById('code');
            if (!message) return;
            let queue = Promise.resolve();
            const say = (text, state) => { message.hidden = false; message.textContent = text; message.className = 'flash' + (['found', 'again'].includes(state) ? '' : ' err'); };
            document.addEventListener('submit', (e) => {
                const form = e.target.closest('[data-scan]');
                if (!form) return;
                e.preventDefault();
                const body = new FormData(form), url = form.action;
                if (code && form.contains(code)) code.value = '';
                queue = queue.then(async () => {
                    try {
                        const r = await fetch(url, { method: 'POST', headers: { Accept: 'application/json' }, body });
                        const data = await r.json();
                        say((r.ok || !body.get('code') ? '' : body.get('code') + ': ') + data.message, r.ok ? data.state : 'error');
                        if (r.ok) {
                            const ticked = [...lists.querySelectorAll('[name="move[]"]:checked')].map(c => c.value);
                            lists.innerHTML = data.html;
                            lists.querySelectorAll('[name="move[]"]').forEach(c => { c.checked = ticked.includes(c.value); });
                        }
                    } catch { say(@json(__('Not saved, check the connection and scan again')) + (body.get('code') ? ': ' + body.get('code') : ''), 'error'); }
                    code?.focus();
                });
            });
        })();
    </script>
@endsection

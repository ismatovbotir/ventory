@extends('layouts.app')

@section('title', $doc->code())

@php
    $return = $doc->type === 'return';
@endphp

@section('content')
    <div class="ph">
        <div>
            <h1>{{ __('handover.'.$doc->type) }} <span class="mono">{{ $doc->code() }}</span> <span class="badge {{ \App\Models\Handover::BADGES[$doc->status] }}">{{ __('handover.'.$doc->status) }}</span></h1>
            <div class="sub">{{ $doc->created_at->format('d.m.Y H:i') }} · {{ $doc->user?->name }}</div>
        </div>
        <div class="acts no-print">
            @if ($doc->isWaiting())
                @can('handovers.manage')<form method="POST" action="{{ route('handovers.cancel', $doc) }}">@csrf<button type="submit" class="btn">{{ __('Cancel handover') }}</button></form>@endcan
            @endif
            <button type="button" class="btn" onclick="window.print()"><x-icon name="printer" size="15" /> {{ __('Print') }}</button>
            <a class="btn" href="{{ route('handovers.index') }}"><x-icon name="arrow-left" size="15" /> {{ __('Handover') }}</a>
        </div>
    </div>
    <x-doc-steps :steps="['waiting' => __('handover.waiting'), 'confirmed' => __('handover.confirmed')]" :current="$doc->status" :end="__('handover.'.$doc->status)" />

    @if ($doc->isWaiting())
        <div class="card mb16 no-print">
            @can('handovers.confirm')
                <form method="POST" action="{{ route('handovers.confirm', $doc) }}" autocomplete="off">
                    @csrf
                    <div class="fld" style="margin:0;max-width:460px">
                        <label for="code">{{ __('Scan the badge of :name', ['name' => $doc->employee->name]) }}</label>
                        {{-- Shown as dots, so the code can't be read from the screen; not a password field, or browsers offer to save it. --}}
                        <div style="display:flex;gap:8px"><input id="code" name="code" autocomplete="off" autofocus required maxlength="100" class="mono" style="flex:1;-webkit-text-security:disc"><button type="submit" class="btn p">OK</button></div>
                        <span class="hint">{{ __('Until then the devices stay where they are and are reserved for this document.') }}</span>
                        @error('code')<span class="err-text">{{ $message }}</span>@enderror
                    </div>
                </form>
            @else
                {{ __('Waits for the badge of :name', ['name' => $doc->employee->name]) }}
            @endcan
        </div>
    @endif

    <div class="card mb16">
        <div class="kv" style="margin:0">
            <div>{{ $return ? __('Who gives back') : __('Who receives') }}</div><div><b>{{ $doc->employee->label() }}</b></div>
            <div>{{ __('From') }}</div><div>{{ $doc->fromName() }}</div>
            <div>{{ __('To') }}</div><div>{{ $doc->toName() }}</div>
            @if ($doc->comment)<div>{{ __('Comment') }}</div><div style="white-space:pre-line">{{ $doc->comment }}</div>@endif
            @if ($doc->confirmed_at)<div>{{ $doc->badge ? __('Confirmed with the badge') : __('handover.confirmed') }}</div><div>{{ $doc->confirmed_at->format('d.m.Y H:i') }} <span class="small muted">({{ $doc->confirmer?->name }})</span></div>@endif
            @if ($doc->cancelled_at)<div>{{ __('handover.cancelled') }}</div><div>{{ $doc->cancelled_at->format('d.m.Y H:i') }} <span class="small muted">({{ $doc->canceller?->name }})</span></div>@endif
        </div>
    </div>

    <div class="tbl mb16">
        <table>
            <thead><tr><th>#</th><th>{{ __('Device') }}</th><th>{{ __('Inventory number') }}</th><th>{{ __('Was responsible') }}</th>@if ($return)<th>{{ __('Condition') }}</th>@endif</tr></thead>
            <tbody>
                @foreach ($doc->items as $i => $item)
                    <tr>
                        <td>{{ $i + 1 }}</td>
                        <td><a href="{{ route('stock.show', $item->asset_id) }}">{{ $item->asset?->product?->name }}</a> <span class="mono small">{{ $item->asset?->serial }}</span></td>
                        <td class="mono small">{{ $item->asset?->inventory_number }}</td>
                        <td>{{ $item->fromEmployee?->name ?? '—' }}</td>
                        @if ($return)<td>{{ __('return.'.($item->faulty ? 'faulty' : 'working')) }}</td>@endif
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>

    <div class="sign-lines">
        <div>{{ __('Handed over by') }}: ____________________</div>
        <div>{{ __('Received by') }}: ____________________</div>
    </div>
@endsection

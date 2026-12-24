{{-- One request or agreement, for both companies. Params: $agreement, $mine (the client), $answering (may enter the offer), $revising (the center corrects its offer). --}}
@extends('layouts.app')

@section('title', __('Service agreement'))

@php
    $a = $agreement;
    $status = $a->status();
    $form = $answering || $revising;
    $money = fn ($n) => rtrim(rtrim(number_format((float) $n, 2, '.', ' '), '0'), '.');
    $outside = $a->center_holding_id === null;
@endphp

@section('content')
    <div class="ph">
        <div>
            <h1>{{ $a->number ? __('Service agreement').' № '.$a->number : __('Request for service') }} @include('service.agreement-status')</h1>
            <div class="sub">{{ $mine ? __('Supplier').': '.$a->centerName() : __('Client').': '.$a->holding?->name }}</div>
        </div>
        <div class="acts">
            <a class="btn" href="{{ route('agreements.index') }}"><x-icon name="arrow-left" size="15" /> {{ __('Service agreements') }}</a>
            @if ($mine && $a->canEditRequest())<a class="btn" href="{{ route('agreements.edit', $a) }}">{{ __('Change the request') }}</a>@endif
            @if ($mine && $a->state === 'accepted' && $status !== 'disconnected')<a class="btn" href="{{ route('agreements.create', ['replaces' => $a->id]) }}">{{ __('Renew or change') }}</a>@endif
            @if ($a->state === 'offered' && ! $mine && ! $revising)<a class="btn" href="{{ route('agreements.show', [$a, 'revise' => 1]) }}">{{ __('Correct the offer') }}</a>@endif
        </div>
    </div>
    @foreach ($errors->all() as $message)<div class="flash err" role="alert">{{ $message }}</div>@endforeach
    @if ($a->reason)<div class="flash err">{{ $a->state === 'declined' ? __('The supplier declined') : __('The client rejected the offer') }}: {{ $a->reason }}</div>@endif

    <div class="card mb16">
        <div class="grid g3">
            <div><div class="small muted">{{ $a->number ? __('Period') : __('Wished period') }}</div><b>{{ $a->starts_on->format('d.m.Y') }} – {{ $a->ends_on->format('d.m.Y') }}</b></div>
            <div><div class="small muted">{{ __('Branches') }}</div><b>{{ $a->all_branches ? __('All branches') : $a->branches->pluck('name')->implode(', ') }}</b></div>
            @if ($a->replaces)<div><div class="small muted">{{ __('Replaces') }}</div><a href="{{ route('agreements.show', $a->replaces) }}">№ {{ $a->replaces->number }}</a></div>@endif
            @if ($a->comment)<div><div class="small muted">{{ __('Client’s comment') }}</div>{{ $a->comment }}</div>@endif
            @if ($a->note)<div><div class="small muted">{{ __('Supplier’s note') }}</div>{{ $a->note }}</div>@endif
        </div>
    </div>

    @if ($form)
        <form method="POST" action="{{ route('agreements.offer', $a) }}">
            @csrf @method('PUT')
            <input type="hidden" name="version" value="{{ $a->version }}">
    @endif
    <div class="tbl mb16">
        <table>
            <thead><tr>
                @if ($form)<th>{{ $outside ? __('Included') : __('We can do it') }}</th>@endif
                <th>{{ __('Model') }}</th><th class="num">{{ __('Devices') }}</th><th>{{ __('Services') }}</th><th class="num">{{ __('Price per device, each time, sum') }}</th>
            </tr></thead>
            <tbody>
                @foreach ($a->lines as $l)
                    @php($on = (bool) old("lines.{$l->id}.offered", $l->offered))
                    <tr>
                        @if ($form)
                            <td><input type="hidden" name="lines[{{ $l->id }}][offered]" value="0"><input type="checkbox" name="lines[{{ $l->id }}][offered]" value="1" data-can @checked($on) aria-label="{{ $l->model }}: {{ $l->serviceLabel() }}"></td>
                        @endif
                        <td class="b">{{ $l->model }}</td>
                        <td class="num">{{ $l->quantity }}</td>
                        <td>{{ $l->serviceLabel() }}@if ($l->template) <span class="muted small">{{ $l->template->intervalLabel() }}</span>@endif</td>
                        <td class="num">
                            @if ($form)
                                <input type="number" name="lines[{{ $l->id }}][price]" min="0" step="0.01" value="{{ old("lines.{$l->id}.price", $l->price) }}" data-price @disabled(! $on) required style="width:150px" aria-label="{{ __('Price') }}: {{ $l->model }}, {{ $l->serviceLabel() }}">
                            @elseif ($l->offered)
                                {{ $money($l->price) }}
                            @elseif ($l->offered === false)
                                <span class="badge b-gry">{{ __('Not included') }}</span>
                            @else
                                —
                            @endif
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>

    @if ($form)
            <div class="card mb16">
                <h3>{{ __('Agreement') }}</h3>
                @if ($outside)<p class="small muted">{{ __('This supplier is not on Ventory: enter the agreement it gave you. It works at once.') }}</p>@endif
                <div class="fields">
                    @include('partials.field', ['name' => 'number', 'label' => __('Agreement number'), 'value' => old('number', $a->number)])
                    @include('partials.field', ['name' => 'starts_on', 'label' => __('Valid from'), 'type' => 'date', 'value' => old('starts_on', $a->starts_on->toDateString())])
                    @include('partials.field', ['name' => 'ends_on', 'label' => __('Until (last day)'), 'type' => 'date', 'value' => old('ends_on', $a->ends_on->toDateString())])
                    @include('partials.field', ['name' => 'note', 'label' => __('Note'), 'optional' => true, 'value' => old('note', $a->note)])
                </div>
                <button type="submit" class="btn p">{{ $outside ? __('Save agreement') : __('Send the agreement to the client') }}</button>
            </div>
        </form>
        <script>
            document.querySelectorAll('[data-can]').forEach(c => c.addEventListener('change', () => { const p = c.closest('tr').querySelector('[data-price]'); p.disabled = !c.checked; if (c.checked) p.focus(); }));
        </script>
    @endif

    @if ($a->state === 'offered' && $mine)
        <div class="card mb16">
            <h3>{{ __('Accept this agreement?') }}</h3>
            <p class="small muted">{{ __('From the start date its maintenance types are outsourced to this supplier. After the last day they are in-house again.') }}</p>
            <form method="POST" action="{{ route('agreements.answer', $a) }}" style="margin-bottom:10px">@csrf<input type="hidden" name="version" value="{{ $a->version }}"><button name="answer" value="accept" class="btn p">{{ __('Accept') }}</button></form>
            @include('service.agreement-refuse', ['answer' => 'reject', 'label' => __('Reject')])
        </div>
    @elseif ($form && ! $outside)
        <div class="card mb16">
            <h3>{{ __('Can’t do any of it?') }}</h3>
            @include('service.agreement-refuse', ['answer' => 'decline', 'label' => __('Decline')])
        </div>
    @endif

    @if ($mine && in_array($status, ['active', 'soon'], true))
        <details class="mb16"><summary>{{ __('End early') }}</summary>
            <form method="POST" action="{{ route('agreements.end', $a) }}" style="display:flex;gap:8px;margin-top:8px">@csrf
                <input type="date" name="last_day" required value="{{ today()->toDateString() }}" min="{{ today()->toDateString() }}" max="{{ $a->ends_on->toDateString() }}" aria-label="{{ __('Until (last day)') }}">
                <button type="submit" class="btn">{{ __('End') }}</button>
            </form>
        </details>
    @elseif ($mine && $a->state !== 'accepted')
        <form method="POST" action="{{ route('agreements.destroy', $a) }}">@csrf @method('DELETE')<button type="submit" class="btn">{{ __('Delete the request') }}</button></form>
    @endif
@endsection

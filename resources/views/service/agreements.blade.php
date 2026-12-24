{{-- Requests to service centers and the agreements they became. Params: $me, $agreements. --}}
@extends('layouts.app')

@section('title', __('Service agreements'))

@section('content')
    <div class="ph">
        <div>
            <h1>{{ __('Service agreements') }}</h1>
            <div class="sub">{{ __('The client asks for services, the supplier answers with an agreement and prices, the client accepts.') }}</div>
        </div>
        @if (auth()->user()->holding->hasType('retail'))
            <div class="acts"><a class="btn p" href="{{ route('agreements.create') }}"><x-icon name="plus" size="15" /> {{ __('Request to a supplier') }}</a></div>
        @endif
    </div>

    <div class="tbl">
        <table>
            <thead><tr><th>№</th><th>{{ __('Supplier') }} / {{ __('Client') }}</th><th>{{ __('Status') }}</th><th>{{ __('Period') }}</th><th>{{ __('Services') }}</th><th></th></tr></thead>
            <tbody>
                @forelse ($agreements as $a)
                    @php($mine = $a->holding_id === $me)
                    @php($todo = $a->waitsFor($me))
                    <tr>
                        <td class="b">{{ $a->number ?? '—' }}</td>
                        <td>{{ $mine ? $a->centerName() : $a->holding?->name }}<div class="small muted">{{ $mine ? ($a->link?->isOutside() ? __('Outside Ventory') : __('Supplier')) : __('Client') }}</div></td>
                        <td>@include('service.agreement-status', ['agreement' => $a])</td>
                        <td style="white-space:nowrap">{{ $a->starts_on->format('d.m.Y') }} – {{ $a->ends_on->format('d.m.Y') }}</td>
                        <td class="small">{{ $a->lines->filter(fn ($l) => $l->offered !== false)->map->serviceLabel()->unique()->implode(', ') ?: '—' }}</td>
                        <td style="text-align:right"><a class="btn sm {{ $todo ? 'p' : '' }}" href="{{ route('agreements.show', $a) }}">{{ $todo ? __('Answer') : __('Open') }}</a></td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="empty">{{ __('No agreements yet.') }}</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
@endsection

{{-- A connection's agreements that have not ended. Params: $link. --}}
@forelse ($link->agreements->filter(fn ($a) => ! in_array($a->status(), ['ended', 'declined'], true)) as $a)
    <div><a href="{{ route('agreements.show', $a) }}">{{ $a->number ? '№ '.$a->number : __('Request') }}</a> · {{ __('until :date', ['date' => $a->ends_on->format('d.m.Y')]) }} @include('service.agreement-status', ['agreement' => $a])</div>
@empty
    <span class="muted">—</span>
@endforelse

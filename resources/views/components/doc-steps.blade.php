{{--
    Where a document stands: its steps in order, the current one marked.
    Props: steps (status => label, in order), current (status), end (label shown in red in place of the last step
    when the document ended another way: rejected, declined, cancelled).
--}}
@props(['steps', 'current', 'end' => null])
@php
    $keys = array_keys($steps);
    $at = array_search($current, $keys, true);
    $bad = $at === false;
    $at = $bad ? count($keys) - 1 : $at;
@endphp
<div class="doc-steps no-print" aria-label="{{ __('Status') }}">
    @foreach ($keys as $i => $key)
        @if ($i)<i class="{{ $i <= $at ? 'done' : '' }}"></i>@endif
        <span class="{{ $i < $at ? 'done' : ($i === $at ? ($bad ? 'bad' : ($i === count($keys) - 1 ? 'done now' : 'now')) : '') }}" @if ($i === $at) aria-current="step" @endif>{{ $bad && $i === $at ? ($end ?? $steps[$key]) : $steps[$key] }}</span>
    @endforeach
</div>

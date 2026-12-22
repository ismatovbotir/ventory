{{-- Stars for a rating of 1–5 (halves are rounded). --}}
@props(['value' => 0])
@php
    $n = (int) round((float) $value);
@endphp
<span title="{{ $value }}" style="color:#e0a100;letter-spacing:1px">{{ str_repeat('★', $n) }}<span style="color:#ccc">{{ str_repeat('★', 5 - $n) }}</span></span>

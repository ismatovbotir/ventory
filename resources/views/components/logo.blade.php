{{-- A company logo (App\Support\Logo), or nothing. Params: path (public disk), size in px. --}}
@props(['path' => null, 'size' => 32])
@if ($path)
    <img src="{{ \App\Support\Logo::url($path) }}" alt="" {{ $attributes->merge(['style' => "max-width:{$size}px;max-height:{$size}px;object-fit:contain;vertical-align:middle"]) }}>
@endif

{{-- Inventory icon from App\Support\Icons. Use: <x-icon name="scale" size="20" /> --}}
@props(['name', 'size' => 20, 'title' => null])
@php($attrs = $attributes->merge(['class' => 'ico'])->toHtml().($title ? '' : ' aria-hidden="true"'))
{!! \App\Support\Icons::svg($name, (int) $size, $attrs) !!}

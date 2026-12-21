{{-- One menu link: [route, label, icon, permission, params, counter]; dimmed until its route exists. --}}
@if (Route::has($item[0]))
    <a href="{{ route($item[0], $item[4] ?? []) }}" class="{{ $isActive($item) ? 'on' : '' }} {{ $sub ? 'sub' : '' }}">
@else
    <a class="soon {{ $sub ? 'sub' : '' }}" title="{{ __('Coming soon') }}">
@endif
    <span class="ic">@if (isset($icons[$item[2]]))<x-icon :name="$item[2]" size="16" />@else{{ $item[2] }}@endif</span>{{ __($item[1]) }}@if (! empty($item[5]))<span class="cnt">{{ $item[5] }}</span>@endif
</a>

{{-- A warehouse's or branch's name, linked to its page when the user may open it. Props: location (nullable). --}}
@props(['location' => null])
@if (! $location)—@elseif (\App\Support\Visibility::reaches(auth()->user(), $location->id))<a href="{{ route('locations.show', $location) }}">{{ $location->name }}</a>@else{{ $location->name }}@endif

{{-- Filter "Performed by": in-house or a service center. Params: $links, $by. --}}
@if ($links->isNotEmpty())
    <select name="by" onchange="this.form.submit()" aria-label="{{ __('Performed by') }}">
        <option value="">{{ __('Performed by') }}: {{ __('All') }}</option>
        <option value="own" @selected($by === 'own')>{{ __('In-house') }}</option>
        @foreach ($links as $l)<option value="{{ $l->id }}" @selected($by === $l->id)>{{ $l->centerName() }}</option>@endforeach
    </select>
@endif

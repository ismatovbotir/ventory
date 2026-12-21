{{-- Language switcher. Signed-in users pick any of the 5 languages (saved to users.locale);
     guest pages show only the visible ones (SetLocale::VISIBLE). --}}
@auth
    <select class="lang-pick" aria-label="{{ __('Language') }}" onchange="location.href=this.value">
        @foreach (\App\Http\Middleware\SetLocale::NAMES as $code => $langName)
            <option value="{{ route('locale', $code) }}" @selected(app()->getLocale() === $code)>{{ $langName }}</option>
        @endforeach
    </select>
@else
    <div class="seg">
        @foreach (\App\Http\Middleware\SetLocale::VISIBLE as $loc)
            <a href="{{ route('locale', $loc) }}" class="{{ app()->getLocale() === $loc ? 'on' : '' }}">{{ strtoupper($loc) }}</a>
        @endforeach
    </div>
@endauth

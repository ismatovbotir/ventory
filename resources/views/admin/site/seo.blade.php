@extends('layouts.app')

@section('title', __('SEO settings'))

{{-- How search engines and AI assistants see the public site (App\Support\Seo). Params: $seo (SiteSettings::seo()). --}}
@php($names = \App\Http\Middleware\SetLocale::NAMES)
@section('content')
    <div class="ph">
        <div>
            <h1>{{ __('SEO settings') }}</h1>
            <div class="sub">{{ __('How search engines and AI assistants see the public site.') }}</div>
        </div>
        <div class="acts">
            <a href="{{ route('seo.robots') }}" class="btn" target="_blank" rel="noopener">robots.txt</a>
            <a href="{{ route('seo.sitemap') }}" class="btn" target="_blank" rel="noopener">sitemap.xml</a>
            <a href="{{ route('seo.llms') }}" class="btn" target="_blank" rel="noopener">llms.txt</a>
        </div>
    </div>

    <form method="POST" action="{{ route('admin.seo.update') }}" enctype="multipart/form-data">
        @csrf @method('PUT')
        <div class="card mb16">
            <h3>{{ __('Home page in search results') }}</h3>
            <div class="grid g3">
                @foreach (\App\Support\Seo::LOCALES as $code)
                    <div>
                        @include('partials.field', ['name' => "seo_title_$code", 'label' => __('Title').' · '.$names[$code], 'value' => old("seo_title_$code", $seo["seo_title_$code"]), 'optional' => true, 'maxlength' => 70])
                        <div class="fld">
                            <label for="seo_description_{{ $code }}">{{ __('Description') }} · {{ $names[$code] }} <span class="muted">({{ __('optional') }})</span></label>
                            <textarea id="seo_description_{{ $code }}" name="seo_description_{{ $code }}" rows="4" maxlength="200" @class(['is-invalid' => $errors->has("seo_description_$code")])>{{ old("seo_description_$code", $seo["seo_description_$code"]) }}</textarea>
                            @error("seo_description_$code")<span class="err-text">{{ $message }}</span>@enderror
                        </div>
                    </div>
                @endforeach
            </div>
            <span class="hint">{{ __('Title up to 70 characters, description up to 200. Empty ones use the standard text. Other pages take their title from their heading; a news item takes its summary.') }}</span>
        </div>

        <div class="grid g2 mb16">
            <div class="card">
                <h3>{{ __('Robots') }}</h3>
                <label class="chk"><input type="hidden" name="seo_index" value="0"><input type="checkbox" name="seo_index" value="1" @checked(old('seo_index', $seo['seo_index'] ?? '1') !== '0')> {{ __('Search engines may show the site (Google, Yandex)') }}</label>
                <div class="hint mb16">{{ __('Switch it off while the site is not ready: every page asks not to be indexed.') }}</div>
                <label class="chk"><input type="hidden" name="seo_ai" value="0"><input type="checkbox" name="seo_ai" value="1" @checked(old('seo_ai', $seo['seo_ai'] ?? '1') !== '0')> {{ __('AI assistants may read the site (ChatGPT, Claude, Perplexity and others)') }}</label>
                <div class="hint">{{ __('They get a short summary of Ventory at /llms.txt and may quote the public pages in their answers.') }}</div>
            </div>
            <div class="card">
                <h3>{{ __('Proof of ownership') }}</h3>
                @include('partials.field', ['name' => 'seo_google', 'label' => 'Google Search Console', 'value' => old('seo_google', $seo['seo_google']), 'optional' => true, 'hint' => __('Only the code from the meta tag, not the whole tag.')])
                @include('partials.field', ['name' => 'seo_yandex', 'label' => 'Yandex Webmaster', 'value' => old('seo_yandex', $seo['seo_yandex']), 'optional' => true])
            </div>
        </div>

        <div class="card mb16">
            <h3>{{ __('Picture for shared links') }}</h3>
            @if ($seo['seo_image'])
                <img src="{{ Storage::disk('public')->url($seo['seo_image']) }}" alt="" class="share-img">
                <label class="chk"><input type="checkbox" name="remove_image" value="1"> {{ __('Remove the picture') }}</label>
            @endif
            <div class="fld">
                <label for="image">{{ $seo['seo_image'] ? __('Replace the picture') : __('Upload a picture') }} <span class="muted">({{ __('optional') }})</span></label>
                <input id="image" type="file" name="image" accept="image/png,image/jpeg,image/webp" @class(['is-invalid' => $errors->has('image')])>
                <span class="hint">{{ __('Shown when a page is sent in Telegram or social networks. JPG, PNG or WebP, best 1200 × 630, up to 2 MB.') }}</span>
                @error('image')<span class="err-text">{{ $message }}</span>@enderror
            </div>
        </div>

        <div class="savebar"><button class="btn p"><x-icon name="check" size="15" /> {{ __('Save SEO settings') }}</button></div>
    </form>
@endsection

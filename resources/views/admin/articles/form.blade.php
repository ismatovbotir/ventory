@extends('layouts.app')

@section('title', $article->exists ? __('Edit article') : __('Add article'))

{{-- Write or change an article of the public site. Param: $article. --}}
@section('content')
    <div class="ph">
        <div>
            <h1>{{ $article->exists ? __('Edit article') : __('Add article') }}
                @if ($article->exists)<span class="badge {{ $article->isPublished() ? 'b-grn' : 'b-amb' }}">{{ $article->isPublished() ? __('Published') : __('receipt.draft') }}</span>@endif</h1>
            <div class="sub">{{ __('An article is written in one language and shown to readers of that language.') }}</div>
        </div>
        <div class="acts">
            <a href="{{ route('admin.articles.index') }}" class="btn"><x-icon name="arrow-left" size="15" /> {{ __('Articles') }}</a>
            @if ($article->exists && $article->isPublished())<a href="{{ route('site.article', $article->slug) }}" class="btn" target="_blank" rel="noopener">{{ __('View on the site') }}</a>@endif
        </div>
    </div>

    <form method="POST" action="{{ $article->exists ? route('admin.articles.update', $article) : route('admin.articles.store') }}" enctype="multipart/form-data" id="article-form">
        @csrf
        @if ($article->exists) @method('PUT') @endif

        <div class="card mb16">
            <div class="fields">
                <div class="fld">
                    <label for="locale">{{ __('Language') }}</label>
                    <select id="locale" name="locale" required>
                        @foreach (\App\Models\Article::LOCALES as $code)
                            <option value="{{ $code }}" @selected(old('locale', $article->locale) === $code)>{{ \App\Http\Middleware\SetLocale::NAMES[$code] ?? strtoupper($code) }}</option>
                        @endforeach
                    </select>
                    @error('locale')<span class="err-text">{{ $message }}</span>@enderror
                </div>
                <div class="fld wide">
                    <label for="title">{{ __('Title') }}</label>
                    <input id="title" name="title" value="{{ old('title', $article->title) }}" maxlength="200" required @class(['is-invalid' => $errors->has('title')])>
                    @error('title')<span class="err-text">{{ $message }}</span>@enderror
                </div>
            </div>
            <div class="fld">
                <label for="summary">{{ __('Summary') }} <span class="muted">({{ __('optional') }})</span></label>
                <textarea id="summary" name="summary" rows="2" maxlength="500">{{ old('summary', $article->summary) }}</textarea>
                <span class="hint">{{ __('One or two sentences shown in the list of articles.') }}</span>
                @error('summary')<span class="err-text">{{ $message }}</span>@enderror
            </div>
            <div class="fld">
                <label for="body">{{ __('Text') }}</label>
                <textarea id="body" name="body" rows="18" required @class(['is-invalid' => $errors->has('body')])>{{ old('body', $article->body) }}</textarea>
                <span class="hint">{{ __('A blank line starts a new paragraph. A line that starts with ## is a heading. Lines that start with - make a list.') }}</span>
                @error('body')<span class="err-text">{{ $message }}</span>@enderror
            </div>
        </div>

        <div class="card mb16">
            <h3>{{ __('Cover image') }} <span class="muted">({{ __('optional') }})</span></h3>
            @if ($article->coverUrl())<img src="{{ $article->coverUrl() }}" alt="" class="article-cover-thumb">@endif
            <div class="fld">
                <input type="file" name="cover" accept="image/png,image/jpeg,image/webp" aria-label="{{ __('Cover image') }}">
                <span class="hint">{{ __('PNG, JPG or WebP, up to 4 MB. A wide picture looks best.') }}</span>
                @error('cover')<span class="err-text">{{ $message }}</span>@enderror
            </div>
            @if ($article->cover)<label class="chk"><input type="checkbox" name="remove_cover" value="1"> {{ __('Remove') }}</label>@endif
        </div>

        <div class="savebar">
            <input type="hidden" name="published" value="0">
            <label class="chk"><input type="checkbox" name="published" value="1" @checked(old('published', $article->published_at !== null))> {{ __('Show on the public site') }}</label>
            <button class="btn p"><x-icon name="check" size="15" /> {{ __('Save article') }}</button>
        </div>
    </form>

    @if ($article->exists)
        <form method="POST" action="{{ route('admin.articles.destroy', $article) }}" class="mt16">
            @csrf @method('DELETE')
            <button class="btn">{{ __('Delete article') }}</button>
        </form>
    @endif
@endsection

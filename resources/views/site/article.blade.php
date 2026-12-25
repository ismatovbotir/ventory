@extends('layouts.site')

@section('title', $article->title)
@section('description', $article->summary ?? $article->title)

{{-- One article. The text is plain text turned into paragraphs, headings and lists (App\Support\ArticleText). --}}
@section('content')
    <article class="prose" lang="{{ $article->locale }}">
        <a href="{{ route('site.articles') }}" class="btn sm"><x-icon name="arrow-left" size="15" /> {{ __('Articles') }}</a>
        <h1>{{ $article->title }}</h1>
        <div class="small muted">{{ $article->published_at->format('d.m.Y') }}</div>
        @if ($article->summary)<p class="prose-lead">{{ $article->summary }}</p>@endif
        @if ($article->coverUrl())<img class="prose-cover" src="{{ $article->coverUrl() }}" alt="">@endif
        {{ \App\Support\ArticleText::html($article->body) }}
    </article>

    @if ($more->isNotEmpty())
        <h2 class="site-h2">{{ __('More articles') }}</h2>
        <div class="arts">
            @foreach ($more as $article)
                @include('site.article-card')
            @endforeach
        </div>
    @endif
@endsection

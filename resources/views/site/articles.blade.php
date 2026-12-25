@extends('layouts.site')

@section('title', __('Articles'))

@section('content')
    <div class="ph">
        <div>
            <h1>{{ __('Articles') }}</h1>
            <div class="sub">{{ __('Guides and news about keeping equipment in order.') }}</div>
        </div>
    </div>

    @if ($articles->isEmpty())
        <div class="card empty">{{ __('No articles in this language yet.') }}</div>
    @else
        <div class="arts">
            @foreach ($articles as $article)
                @include('site.article-card')
            @endforeach
        </div>
        <div class="site-pages">{{ $articles->links() }}</div>
    @endif
@endsection

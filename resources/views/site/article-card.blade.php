{{-- An article in a list of the public site. Param: $article. --}}
<a class="art" href="{{ route('site.article', $article->slug) }}">
    @if ($article->coverUrl())<img src="{{ $article->coverUrl() }}" alt="" loading="lazy">@else<span class="art-blank"><x-icon name="file-text" size="28" /></span>@endif
    <span class="art-body">
        <span class="small muted">{{ $article->published_at->format('d.m.Y') }}</span>
        <span class="art-title">{{ $article->title }}</span>
        @if ($article->summary)<span class="art-sum">{{ $article->summary }}</span>@endif
    </span>
</a>

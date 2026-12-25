@extends('layouts.app')

@section('title', __('Articles'))

{{-- Articles of the public site (/articles). Param: $articles (paginated). --}}
@section('content')
    <div class="ph">
        <div>
            <h1>{{ __('Articles') }}</h1>
            <div class="sub">{{ __('Guides and news shown on the public site. A draft is seen only here.') }}</div>
        </div>
        <div class="acts">
            <a href="{{ route('site.articles') }}" class="btn" target="_blank" rel="noopener">{{ __('View on the site') }}</a>
            <a href="{{ route('admin.articles.create') }}" class="btn p"><x-icon name="plus" size="15" /> {{ __('Add article') }}</a>
        </div>
    </div>

    <div class="tbl">
        <table>
            <thead><tr><th>{{ __('Title') }}</th><th>{{ __('Language') }}</th><th>{{ __('Status') }}</th><th>{{ __('Published') }}</th><th></th></tr></thead>
            <tbody>
                @forelse ($articles as $a)
                    <tr>
                        <td><a class="b" href="{{ route('admin.articles.edit', $a) }}">{{ $a->title }}</a>@if ($a->summary)<div class="small muted">{{ \Illuminate\Support\Str::limit($a->summary, 110) }}</div>@endif</td>
                        <td>{{ strtoupper($a->locale) }}</td>
                        <td><span class="badge {{ $a->isPublished() ? 'b-grn' : 'b-amb' }}">{{ $a->isPublished() ? __('Published') : __('receipt.draft') }}</span></td>
                        <td>{{ $a->published_at?->format('d.m.Y') ?? '—' }}</td>
                        <td class="row-acts">@if ($a->isPublished())<a class="btn sm" href="{{ route('site.article', $a->slug) }}" target="_blank" rel="noopener">{{ __('View on the site') }}</a>@endif</td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="empty">{{ __('No articles yet. Press Add article to write the first one.') }}</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    {{ $articles->links() }}
@endsection

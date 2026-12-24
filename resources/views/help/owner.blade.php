@extends('layouts.app')

@section('title', __('guide.title'))

@php($sections = trans('guide.sections'))
{{-- The Marketplace terms come from config/ventory.php. --}}
@php(array_walk_recursive($sections, fn (&$text) => $text = is_string($text) ? strtr($text, [':months' => \App\Services\Marketplace::freeMonths(), ':fee' => number_format(\App\Services\Marketplace::fee(), 0, '.', ' ')]) : $text))

@section('content')
    <div class="ph">
        <div>
            <h1>{{ __('guide.title') }}</h1>
            <div class="sub">{{ __('guide.intro') }}</div>
        </div>
    </div>

    <div class="guide">
        <nav class="card guide-toc" aria-label="{{ __('Contents') }}">
            <div class="b mb8">{{ __('Contents') }}</div>
            @foreach ($sections as $id => $section)
                <a href="#{{ $id }}">{{ $section['title'] }}</a>
            @endforeach
        </nav>

        <div>
            @foreach ($sections as $id => $section)
                <section id="{{ $id }}" class="card mb16">
                    <h2>{{ $section['title'] }}</h2>
                    <ol>
                        @foreach ($section['steps'] as $step)
                            {{-- Guide texts come from lang/*/guide.php (our own files); <b> marks screen labels. --}}
                            <li>{!! strip_tags($step, '<b>') !!}</li>
                        @endforeach
                    </ol>
                    @if (! empty($section['tip']))
                        <div class="guide-tip">{{ $section['tip'] }}</div>
                    @endif
                </section>
            @endforeach
        </div>
    </div>
@endsection

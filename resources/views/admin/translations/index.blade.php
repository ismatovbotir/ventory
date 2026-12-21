@extends('layouts.app')

@section('title', __('Translations'))

@php
    $names = ['uz' => 'Oʻzbekcha', 'en' => 'English', 'ru' => 'Русский', 'kk' => 'Қазақша', 'tg' => 'Тоҷикӣ'];
    $back = route('admin.translations.index', request()->only('q', 'show', 'page'));
@endphp

@section('content')
    <div class="ph">
        <div>
            <h1>{{ __('Translations') }}</h1>
            <div class="sub">{{ __('Every interface text in all languages. Your changes are used instead of the built-in texts.') }}</div>
        </div>
        <div class="acts"><span class="badge b-acc">{{ __('Edited: :count', ['count' => $editedCount]) }}</span></div>
    </div>

    <form method="GET" class="filters">
        <input name="q" value="{{ $filters['q'] ?? '' }}" placeholder="{{ __('Text in any language') }}" style="width:260px">
        <select name="show" onchange="this.form.submit()" aria-label="{{ __('Show') }}">
            <option value="">{{ __('All texts') }}</option>
            <option value="edited" @selected(($filters['show'] ?? '') === 'edited')>{{ __('Edited') }}</option>
            <option value="untranslated" @selected(($filters['show'] ?? '') === 'untranslated')>{{ __('Kazakh or Tajik not translated') }}</option>
        </select>
        <button type="submit" class="btn sm">{{ __('Search') }}</button>
        @if (array_filter($filters))<a class="btn sm" href="{{ route('admin.translations.index') }}">{{ __('Reset') }}</a>@endif
        <span class="muted small" style="margin-left:auto">{{ __(':count texts', ['count' => $rows->total()]) }}</span>
    </form>

    <div class="tbl">
        <table>
            <thead><tr>@foreach ($locales as $l)<th>{{ strtoupper($l) }}</th>@endforeach<th></th></tr></thead>
            <tbody>
                @forelse ($rows as $row)
                    <tr>
                        @foreach ($locales as $l)
                            <td class="small" style="max-width:220px">
                                {{ \Illuminate\Support\Str::limit($row['values'][$l], 90) }}
                                @if (in_array($l, $row['edited'], true))<span class="badge b-acc" title="{{ __('Edited') }}">✎</span>@endif
                            </td>
                        @endforeach
                        <td style="text-align:right;white-space:nowrap"><a class="btn sm" href="{{ route('admin.translations.index', ['edit' => $row['key']] + request()->only('q', 'show', 'page')) }}">{{ __('Edit') }}</a></td>
                    </tr>
                @empty
                    <tr><td colspan="{{ count($locales) + 1 }}" class="empty">{{ __('Nothing found.') }}</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    {{ $rows->links() }}

    @if ($editing)
        <x-form-modal id="text-modal" :title="__('Edit text')" :editing="true" :action="route('admin.translations.update')" :back="$back"
            :delete="$editing['edited'] ? route('admin.translations.reset', ['key' => $editing['key']] + request()->only('q', 'show', 'page')) : null" :deleteLabel="__('Back to the original')">
            <input type="hidden" name="key" value="{{ $editing['key'] }}">
            @foreach (request()->only('q', 'show', 'page') as $k => $v)<input type="hidden" name="{{ $k }}" value="{{ $v }}">@endforeach
            <p class="small muted" style="margin-top:0">{{ __('Key') }}: <span class="mono">{{ $editing['key'] }}</span>
                @if ($ph = \App\Support\TranslationOverrides::placeholders($editing['key']))<br>{{ __('Keep the placeholders') }}: <span class="mono">:{{ implode(', :', $ph) }}</span>@endif</p>
            @foreach ($locales as $l)
                <div class="fld">
                    <label for="v-{{ $l }}">{{ $names[$l] ?? strtoupper($l) }}</label>
                    <textarea id="v-{{ $l }}" name="values[{{ $l }}]" rows="2">{{ old('values.'.$l, $editing['values'][$l]) }}</textarea>
                    @if (in_array($l, $editing['edited'], true))<span class="hint">{{ __('Original') }}: {{ $files[$l][$editing['key']] ?? '—' }}</span>@endif
                    @error('values.'.$l)<span class="err-text">{{ $message }}</span>@enderror
                </div>
            @endforeach
        </x-form-modal>
    @endif
@endsection

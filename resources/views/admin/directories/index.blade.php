@extends('layouts.app')

@section('title', __($dir['title']))

@php
    $parent = $dir['parent'];
    $names = $dir['names'];
    $translated = $names !== ['name'];
    $withIcon = ! empty($dir['icon']);
    $form = $editing;
    $action = $form
        ? route('admin.directories.update', ['type' => $dir['key'], 'id' => $form->id])
        : route('admin.directories.store', ['type' => $dir['key']]);
@endphp

@section('content')
    <div class="ph">
        <div>
            <h1>{{ __($dir['title']) }}</h1>
            <div class="sub">{{ __('System directory, shared by all companies') }}</div>
        </div>
        <div class="acts"><button type="button" class="btn p" data-open-modal="dir-modal"><x-icon name="plus" size="15" /> {{ __('Add') }}</button></div>
    </div>

    <div>
        <div>
            <form method="GET" class="filters">
                <input name="q" value="{{ request('q') }}" placeholder="{{ __('Search') }}" style="width:220px">
                @if ($parent)
                    <select name="parent" onchange="this.form.submit()" aria-label="{{ __($parent['label']) }}">
                        <option value="">{{ __('All') }}</option>
                        @foreach ($parents as $p)
                            <option value="{{ $p->id }}" @selected(request('parent') == $p->id)>{{ $p->label() }}</option>
                        @endforeach
                    </select>
                @endif
                <button type="submit" class="btn sm">{{ __('Search') }}</button>
            </form>

            <div class="tbl">
                <table>
                    <thead>
                        <tr>
                            @if ($dir['image'] || $withIcon)
                                <th style="width:48px"></th>
                            @endif
                            <th>{{ __('Name') }}</th>
                            @if ($parent)
                                <th>{{ __($parent['label']) }}</th>
                            @endif
                            @foreach ($dir['extra'] as $label)
                                <th>{{ __($label) }}</th>
                            @endforeach
                            @foreach ($dir['options'] ?? [] as $option)
                                <th>{{ __($option['label']) }}</th>
                            @endforeach
                            @foreach ($dir['flags'] ?? [] as $label)
                                <th>{{ __($label) }}</th>
                            @endforeach
                            @if ($categoryTree)
                                <th>{{ __('Categories') }}</th>
                            @endif
                            <th></th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($items as $item)
                            <tr>
                                @if ($dir['image'] || $withIcon)
                                    <td>
                                        @if ($item->imageUrl())
                                            <img src="{{ $item->imageUrl() }}" alt="" class="thumb">
                                        @elseif ($withIcon && $item->icon)
                                            <span class="thumb"><x-icon :name="$item->icon" size="22" /></span>
                                        @else
                                            <span class="thumb" style="color:var(--gry)"><x-icon :name="$dir['key'] === 'brands' ? 'tag' : 'box'" size="18" /></span>
                                        @endif
                                    </td>
                                @endif
                                @php($isChild = $parent && $parent['topLevel'] && $item->{$parent['column']})
                                <td @if ($isChild) style="padding-left:28px" @endif>
                                    @if ($dir['key'] === 'labels')<x-label-view :width="$item->width_mm" :height="$item->height_mm" :columns="$item->columns" :type="$item->type" :mark="$item->mark" :mark-mm="$item->mark_mm" :length="$item->length_m" scale="0.9" />@endif
                                    <div class="{{ $isChild ? '' : 'b' }}">@if ($isChild)<span class="muted">└ </span>@endif{{ $item->label() }}</div>
                                    @if ($translated)
                                        {{-- The other languages, so missing translations are easy to spot. --}}
                                        <div class="small muted">{{ collect($names)->reject(fn ($c) => $c === app()->getLocale())->map(fn ($c) => strtoupper($c).': '.$item->{$c})->implode(' · ') }}</div>
                                    @endif
                                </td>
                                @if ($parent)
                                    <td class="muted">{{ $item->{$parent['relation']}?->label() }}</td>
                                @endif
                                @foreach ($dir['extra'] as $column => $label)
                                    <td>{{ $item->{$column} ?? '—' }}</td>
                                @endforeach
                                @foreach ($dir['options'] ?? [] as $column => $option)
                                    <td>{{ $item->{$column} ? __($option['values'][$item->{$column}] ?? $item->{$column}) : '—' }}</td>
                                @endforeach
                                @foreach ($dir['flags'] ?? [] as $column => $label)
                                    <td>@if ($item->{$column})<span class="badge b-grn">✓</span>@else<span class="muted">—</span>@endif</td>
                                @endforeach
                                @if ($categoryTree)
                                    <td class="small">
                                        @if ($item->categories->isEmpty())
                                            <span class="badge b-amb">{{ __('not offered') }}</span>
                                        @else
                                            {{ $item->categories->map->label()->join(', ') }}
                                        @endif
                                    </td>
                                @endif
                                <td style="white-space:nowrap;text-align:right">
                                    <a href="{{ route('admin.directories.index', ['type' => $dir['key'], 'edit' => $item->id] + request()->only('q', 'parent', 'page')) }}" class="btn sm">{{ __('Edit') }}</a>
                                    <form method="POST" action="{{ route('admin.directories.destroy', ['type' => $dir['key'], 'id' => $item->id]) }}" style="display:inline">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="btn sm">{{ __('Remove') }}</button>
                                    </form>
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="8" class="empty">{{ __('Nothing here yet.') }}</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            {{ $items->links('partials.pagination') }}
        </div>

    </div>

    {{-- Add / edit in one modal; editing (?edit=) or a validation error opens it by itself. --}}
    <div class="ov" id="dir-modal" data-modal @unless ($form || $errors->any()) hidden @endunless
         @if ($form) data-close-href="{{ route('admin.directories.index', ['type' => $dir['key']] + request()->only('q', 'parent', 'page')) }}" @endif>
        <form method="POST" action="{{ $action }}" class="modal" enctype="multipart/form-data" role="dialog" aria-modal="true" aria-labelledby="dir-modal-title">
            @csrf
            @if ($form)
                @method('PUT')
            @endif
            <div class="mh">
                <h3 id="dir-modal-title">{{ $form ? __('Edit') : __('Add') }} · {{ __($dir['title']) }}</h3>
                <button type="button" class="btn sm" data-close-modal aria-label="{{ __('Close') }}"><x-icon name="x" size="15" /></button>
            </div>
            <div class="mb">

            @if ($parent)
                @php($col = $parent['column'])
                <div class="fld">
                    <label for="{{ $col }}">{{ __($parent['label']) }}</label>
                    <select id="{{ $col }}" name="{{ $col }}" @required($parent['required']) class="@error($col) is-invalid @enderror">
                        <option value="">{{ $parent['required'] ? '' : '— '.__('None').' —' }}</option>
                        @foreach ($parents as $p)
                            @continue($form && $p->id === $form->id)
                            <option value="{{ $p->id }}" @selected(old($col, $form?->{$col} ?? request('parent')) == $p->id)>{{ $p->label() }}</option>
                        @endforeach
                    </select>
                    @error($col)
                        <span class="err-text">{{ $message }}</span>
                    @enderror
                </div>
            @endif

            @foreach ($names as $column)
                @include('partials.field', ['name' => $column, 'label' => $translated ? __('Name').' ('.strtoupper($column).')' : __('Name'), 'value' => old($column, $form?->{$column})])
            @endforeach

            @foreach ($dir['extra'] as $column => $label)
                @include('partials.field', ['name' => $column, 'label' => __($label), 'type' => 'number', 'value' => old($column, $form?->{$column}), 'optional' => ! in_array('required', $dir['rules'][$column] ?? [], true)])
            @endforeach

            @foreach ($dir['options'] ?? [] as $column => $option)
                <div class="fld">
                    <label for="{{ $column }}">{{ __($option['label']) }}</label>
                    <select id="{{ $column }}" name="{{ $column }}">
                        @unless ($option['required'])<option value="">—</option>@endunless
                        @foreach ($option['values'] as $value => $text)<option value="{{ $value }}" @selected(old($column, $form?->{$column}) === $value)>{{ __($text) }}</option>@endforeach
                    </select>
                    @error($column)<span class="err-text">{{ $message }}</span>@enderror
                </div>
            @endforeach

            @if ($categoryTree)
                <div class="fld">
                    <label>{{ __('Categories') }}</label>
                    <span class="hint">{{ __('The brand is offered only in the ticked categories. A main category covers all its subcategories.') }}</span>
                    <div class="brand-cats">
                        @foreach ($categoryTree as $main)
                            <div>
                                <label class="chk b"><input type="checkbox" name="categories[]" value="{{ $main->id }}" @checked(in_array($main->id, $ticked, true))> {{ $main->label() }}</label>
                                @foreach ($main->children as $sub)
                                    <label class="chk" style="padding-left:20px"><input type="checkbox" name="categories[]" value="{{ $sub->id }}" @checked(in_array($sub->id, $ticked, true))> {{ $sub->label() }}</label>
                                @endforeach
                            </div>
                        @endforeach
                    </div>
                    @error('categories.*')<span class="err-text">{{ $message }}</span>@enderror
                </div>
            @endif

            @foreach ($dir['flags'] ?? [] as $column => $label)
                <label class="check" style="margin-bottom:12px"><input type="checkbox" name="{{ $column }}" value="1" @checked(old($column, $form?->{$column}))> {{ __($label) }}</label>
            @endforeach

            @if ($withIcon)
                <div class="fld">
                    <label>{{ __('Icon') }}</label>
                    <div class="icon-pick">
                        <label title="{{ __('None') }}"><input type="radio" name="icon" value="" @checked(! old('icon', $form?->icon))><span>—</span></label>
                        @foreach (array_keys(\App\Support\Icons::all()) as $icon)
                            <label title="{{ $icon }}">
                                <input type="radio" name="icon" value="{{ $icon }}" @checked(old('icon', $form?->icon) === $icon)>
                                <span><x-icon :name="$icon" size="22" /></span>
                            </label>
                        @endforeach
                    </div>
                    @error('icon')
                        <span class="err-text">{{ $message }}</span>
                    @enderror
                </div>
            @endif

            @if ($dir['image'])
                <div class="fld">
                    <label for="image">{{ $dir['key'] === 'brands' ? __('Logo') : __('Image') }}</label>
                    @if ($form?->imageUrl())
                        <img src="{{ $form->imageUrl() }}" alt="" class="thumb lg">
                        <label class="check"><input type="checkbox" name="remove_image" value="1"> {{ __('Remove image') }}</label>
                    @endif
                    <input id="image" name="image" type="file" accept="image/png,image/jpeg,image/webp" class="@error('image') is-invalid @enderror">
                    <span class="hint">{{ __('PNG, JPG or WebP, up to 2 MB') }}</span>
                    @error('image')
                        <span class="err-text">{{ $message }}</span>
                    @enderror
                </div>
            @endif

            </div>
            <div class="mf">
                <button type="button" class="btn" data-close-modal>{{ __('Cancel') }}</button>
                <button type="submit" class="btn p">{{ $form ? __('Save') : __('Add') }}</button>
            </div>
        </form>
    </div>
@endsection

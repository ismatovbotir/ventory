{{--
    Add / edit modal in the Model catalog style. Opens from a button with data-open-modal="{{ $id }}";
    open by itself while editing (?edit=) or after a validation error.
    Props: id, title, action, editing (bool), back (list URL, closes an edit), delete (URL or null), deleteLabel, submit (label), open.
--}}
@props(['id', 'title', 'action', 'editing' => false, 'back', 'delete' => null, 'submit' => null, 'open' => null, 'deleteLabel' => null])
@php($open ??= $editing || $errors->any())
<div class="ov" id="{{ $id }}" @unless ($open) hidden @endunless data-modal @if ($editing) data-close-href="{{ $back }}" @endif>
    <form method="POST" action="{{ $action }}" role="dialog" aria-modal="true" aria-labelledby="{{ $id }}-title" {{ $attributes->merge(['class' => 'modal']) }}>
        @csrf
        @if ($editing) @method('PUT') @endif
        <div class="mh">
            <h3 id="{{ $id }}-title">{{ $title }}</h3>
            @if ($editing)
                <a class="btn sm" href="{{ $back }}" aria-label="{{ __('Close') }}"><x-icon name="x" size="15" /></a>
            @else
                <button type="button" class="btn sm" data-close-modal aria-label="{{ __('Close') }}"><x-icon name="x" size="15" /></button>
            @endif
        </div>
        <div class="mb">{{ $slot }}</div>
        <div class="mf">
            @if ($editing && $delete)
                <button type="submit" form="{{ $id }}-delete" class="btn" style="margin-right:auto">{{ $deleteLabel ?? __('Delete') }}</button>
            @endif
            @if ($editing)
                <a class="btn" href="{{ $back }}">{{ __('Cancel') }}</a>
            @else
                <button type="button" class="btn" data-close-modal>{{ __('Cancel') }}</button>
            @endif
            <button type="submit" class="btn p">{{ $submit ?? ($editing ? __('Save') : __('Add')) }}</button>
        </div>
    </form>
    @if ($editing && $delete)
        <form id="{{ $id }}-delete" method="POST" action="{{ $delete }}">@csrf @method('DELETE')</form>
    @endif
</div>

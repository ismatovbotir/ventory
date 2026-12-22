{{-- Form field in the Ventory style. Params: name, label, type, value, autocomplete, autofocus, hint, optional, step, readonly --}}
<div class="fld">
    <label for="{{ $name }}">{{ $label }}</label>
    <input id="{{ $name }}" name="{{ $name }}" type="{{ $type ?? 'text' }}"
           value="{{ ($type ?? 'text') === 'password' ? '' : ($value ?? old($name)) }}"
           class="@error($name) is-invalid @enderror"
           @if (!empty($autocomplete)) autocomplete="{{ $autocomplete }}" @endif
           @if (!empty($autofocus)) autofocus @endif
           @if (!empty($step)) step="{{ $step }}" @endif
           @if (!empty($readonly)) readonly @endif
           @if (empty($optional)) required @endif>
    @error($name)
        <span class="err-text">{{ $message }}</span>
    @enderror
    @if (!empty($hint))
        <span class="hint">{{ $hint }}</span>
    @endif
</div>

{{-- "Write to Ventory": on every page of a company's panel (layouts/app). --}}
<x-form-modal id="support-modal" :title="__('Write to Ventory')" :action="route('support.store')" :back="route('support.index')" :submit="__('Send')" :open="$errors->getBag('support')->any()">
    <input type="hidden" name="page" value="{{ mb_substr('/'.ltrim(request()->path(), '/'), 0, 500) }}">
    <div class="fld">
        <label for="support-message">{{ __('Message') }}</label>
        <textarea id="support-message" name="support_message" rows="5" required maxlength="5000" placeholder="{{ __('A question, a problem or an idea') }}">{{ old('support_message') }}</textarea>
        @error('support_message', 'support')<span class="err-text">{{ $message }}</span>@enderror
        <span class="hint">{{ __('The Ventory administrator gets it together with the page you are on.') }} <a href="{{ route('support.index') }}">{{ __('Messages to Ventory') }}</a></span>
    </div>
</x-form-modal>

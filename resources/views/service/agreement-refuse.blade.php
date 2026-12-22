{{-- Refuse with a reason. Params: $a, $answer, $label. --}}
<form method="POST" action="{{ route('agreements.answer', $a) }}" style="display:flex;gap:8px;flex-wrap:wrap">@csrf
    <input type="hidden" name="version" value="{{ $a->version }}">
    <input name="reason" required maxlength="1000" placeholder="{{ __('Reason') }}" aria-label="{{ __('Reason') }}" style="width:320px">
    <button name="answer" value="{{ $answer }}" class="btn">{{ $label }}</button>
</form>

{{-- The signed-in user's own Telegram. --}}
@if (auth()->user()->telegram_chat_id)
    <span>✓ {{ __('Your Telegram is connected.') }}</span>
    <form method="POST" action="{{ route('telegram.disconnect') }}">@csrf<button type="submit" class="btn sm">{{ __('Disconnect') }}</button></form>
@else
    <span>{{ __('Connect your Telegram to get messages: press the button, then Start in the chat that opens.') }}</span>
    <form method="POST" action="{{ route('telegram.connect') }}" target="_blank">@csrf<button type="submit" class="btn sm p">{{ __('Connect Telegram') }}</button></form>
@endif

{{-- Telegram messages: my own connection, the team group, and who gets which message. Params: $holding, $canEdit. --}}
@php
    $alerts = \App\Services\CompanyAlerts::class;
    $ready = \App\Services\TelegramBot::configured();
@endphp
<div class="card" id="telegram" style="margin-top:16px">
    <h3>{{ __('Telegram messages') }}</h3>
    @if ($ready)
        <div class="mb16" style="display:flex;gap:12px;align-items:center;flex-wrap:wrap">@include('partials.telegram-connect')</div>
    @else
        <div class="flash err">{{ __('The Telegram bot is not set up on this server yet. You can already choose who gets which message.') }}</div>
    @endif

    @if ($canEdit)
        <form id="telegram-group" method="POST" action="{{ route('company.telegram.group') }}" target="_blank">@csrf</form>
        <form method="POST" action="{{ route('company.telegram') }}">
            @csrf @method('PUT')
            <div class="fld">
                <label for="telegram_group_id">{{ __('Team group ID') }}</label>
                <div style="display:flex;gap:8px;flex-wrap:wrap">
                    <input id="telegram_group_id" name="telegram_group_id" value="{{ old('telegram_group_id', $holding->telegram_group_id) }}" placeholder="-1001234567890" style="width:240px" class="mono">
                    <button type="submit" form="telegram-group" class="btn" @disabled(! $ready)>{{ __('Choose a group in Telegram') }}</button>
                </div>
                <span class="hint">{{ __('Press the button and choose the group: the ID is filled in by itself (refresh this page). Or add the bot to the group and type the ID. Clear the field to stop messages to the group.') }}</span>
                @error('telegram_group_id')<span class="err">{{ $message }}</span>@enderror
            </div>
            <div class="tbl mb16">
                <table>
                    <thead><tr><th>{{ __('Message') }}</th><th>{{ __('Owner') }}</th><th>{{ __('Team group') }}</th><th>{{ __('Responsible staff') }}</th></tr></thead>
                    <tbody>
                        @foreach ($alerts::typesFor($holding) as $type)
                            <tr>
                                <td><b>{{ __('alert.'.$type) }}</b><div class="small muted">{{ __('alert.'.$type.'.help') }}</div></td>
                                @foreach (['owner' => __('Owner'), 'group' => __('Team group'), 'staff' => __('Responsible staff')] as $to => $label)
                                    <td><input type="checkbox" name="alerts[{{ $type }}][]" value="{{ $to }}" aria-label="{{ __('alert.'.$type) }}: {{ $label }}" @checked(in_array($to, $alerts::chosen($holding, $type), true))></td>
                                @endforeach
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <p class="small muted">{{ __('The owner and staff get messages after connecting their own Telegram on this page. Messages have no prices or serial numbers, only a link.') }}</p>
            <button type="submit" class="btn p">{{ __('Save') }}</button>
        </form>
    @endif
</div>

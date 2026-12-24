{{-- Company profile → What we do (App\Services\Capabilities). Shown once the company is approved. --}}
@php
    $kinds = [
        'sells' => [__('We sell'), __('List items on the Marketplace, answer tenders and send sale documents to clients.')],
        'services' => [__('We provide service'), __('Repair and maintain other companies\' equipment, under repair requests and service agreements.')],
    ];
    $state = fn ($s) => match ($s) {
        'pending' => ['b-amb', __('Waiting for approval')],
        'active' => ['b-grn', __('Approved')],
        'rejected' => ['b-red', __('Rejected')],
        default => null,
    };
@endphp
<form method="POST" action="{{ route('company.capabilities') }}" class="card" style="margin-top:16px">
    @csrf
    @method('PUT')
    <h3>{{ __('What we do for other companies') }}</h3>
    <p class="muted small">{{ __('Every company manages its equipment and buys. To sell or to give service to other companies, tick it here: Ventory checks your company and approves it.') }}</p>
    @foreach ($kinds as $kind => [$label, $hint])
        @php($s = $state($holding->$kind))
        <div class="fld wide">
            <input type="hidden" name="{{ $kind }}" value="0">
            <label class="chk"><input type="checkbox" name="{{ $kind }}" value="1" @checked($holding->$kind !== null && $holding->$kind !== 'rejected') @disabled(! $canEdit)> {{ $label }}
                @if ($s)<span class="badge {{ $s[0] }}">{{ $s[1] }}</span>@endif
            </label>
            <span class="hint">{{ $hint }}</span>
            @if ($holding->$kind === 'rejected' && $holding->{$kind.'_note'})
                <span class="err-text">{{ __('Reason') }}: {{ $holding->{$kind.'_note'} }}. {{ __('Fix it and tick again to ask once more.') }}</span>
            @endif
        </div>
    @endforeach
    @if ($canEdit)
        <button type="submit" class="btn p">{{ __('Save') }}</button>
    @endif
</form>

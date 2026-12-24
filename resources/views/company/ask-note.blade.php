{{-- What an unapproved company does to sell or give service. Params: $kind (sells|services). --}}
@php($state = auth()->user()->holding->$kind)
<div class="flash mb16">
    @if ($state === 'pending')
        {{ __('Your request is waiting for Ventory\'s approval.') }}
    @elseif ($kind === 'sells')
        {{ __('Only companies approved to sell list items on the Marketplace, answer tenders and send sale documents.') }}
    @else
        {{ __('Only companies approved to give service take repairs and maintenance from other companies.') }}
    @endif
    @if ($state !== 'pending')
        <a href="{{ route('company.edit') }}">{{ __('Ask on Company profile') }} →</a>
    @endif
</div>

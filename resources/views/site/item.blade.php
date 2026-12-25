{{-- One Marketplace item on the public site: what it is and who sells it. Never a price, stock, phone or email.
     Params: $item (Product|Consumable), $goods (bool), $seller (Company|null), $rating (['avg','count']|null). --}}
<div class="card market-item">
    <div class="small muted">{{ $goods ? $item->consumableCategory?->label() : $item->category?->label() }}@if (! $goods && $item->brand) · {{ $item->brand->name }}@endif</div>
    <div class="b item-name">{{ $item->name }}</div>
    @if ($goods)
        <div class="small">{{ $item->typeLabel() }}@if ($item->sizeLabel()) · {{ $item->sizeLabel() }}@endif @if ($item->unit) · {{ $item->unit->label() }}@endif</div>
    @elseif ($item->description)
        <details class="small"><summary>{{ __('Technical parameters') }}</summary><div style="white-space:pre-line">{{ $item->description }}</div></details>
    @endif
    @if ($seller)
        <div class="seller">
            <x-logo :path="$seller->logo" size="28" />
            <div>
                <a class="b" href="{{ route('site.seller', $item->holding_id) }}">{{ $seller->name }}</a>
                <div class="small muted">{{ collect([$seller->region?->label(), $seller->city?->label()])->filter()->implode(', ') ?: '—' }}
                    @isset($rating) · <x-stars :value="$rating['avg']" /> {{ $rating['avg'] }} ({{ $rating['count'] }})@endisset</div>
            </div>
        </div>
    @endif
    <div class="acts">
        @auth
            @can('purchasing.manage')
                <a class="btn p sm" href="{{ route('tenders.create', ['market' => ($goods ? 'g:' : 'p:').$item->id]) }}">{{ __('Ask for a quote') }}</a>
            @endcan
        @else
            <a class="btn p sm" href="{{ route('register') }}">{{ __('Register to ask for a quote') }}</a>
        @endauth
    </div>
</div>

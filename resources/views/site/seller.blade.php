@extends('layouts.site')

@section('title', $company->name)

{{-- One seller for guests. Params: $holding, $company, $rating, $products, $goods. --}}
@section('content')
    <div class="ph">
        <div class="seller-head">
            <span class="seller-logo lg">@if ($company->logo)<x-logo :path="$company->logo" size="64" />@else<x-icon name="building" size="28" />@endif</span>
            <div>
                <h1>{{ $company->name }} <span class="badge b-grn">{{ __('Approved seller') }}</span>@if ($holding->services()) <span class="badge b-blue">{{ __('Also provides service') }}</span>@endif</h1>
                <div class="sub">{{ collect([$company->brand, $company->region?->label(), $company->city?->label()])->filter()->implode(' · ') ?: '—' }}
                    · @isset($rating)<x-stars :value="$rating['avg']" /> {{ $rating['avg'] }} ({{ $rating['count'] }})@else{{ __('No ratings yet.') }}@endisset</div>
            </div>
        </div>
        <div class="acts">
            <a href="{{ route('site.sellers') }}" class="btn"><x-icon name="arrow-left" size="15" /> {{ __('Sellers') }}</a>
            @guest<a href="{{ route('register') }}" class="btn p">{{ __('Register to contact this seller') }}</a>@endguest
        </div>
    </div>

    @if ($products->isEmpty() && $goods->isEmpty())
        <div class="card empty">{{ __('This seller has no items on the Marketplace now.') }}</div>
    @endif
    @foreach ([[__('Equipment'), $products, false], [__('Consumables'), $goods, true]] as [$title, $list, $isGoods])
        @continue($list->isEmpty())
        <h2 class="site-h2">{{ $title }} <span class="muted">{{ $list->count() }}</span></h2>
        <div class="grid g3">
            @foreach ($list as $item)
                @include('site.item', ['goods' => $isGoods, 'seller' => null, 'rating' => null])
            @endforeach
        </div>
    @endforeach
@endsection

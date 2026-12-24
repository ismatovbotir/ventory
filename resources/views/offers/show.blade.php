{{-- The supplier's offer: the client's request on the left, its own product and two prices per line. --}}
@extends('layouts.app')

@section('title', $offer->code())

@php
    $req = $offer->request;
    $open = $offer->isOpen();
    $N = fn ($v) => number_format((float) $v, 0, '.', ' ');
    $val = fn ($kind, $key, $field) => old("$kind.$key.$field", $offer->{$kind}[$key][$field] ?? '');
    $fits = fn ($cat, $wanted) => $cat && ($cat->id === $wanted || $cat->parent_id === $wanted);
@endphp

@section('content')
    <div class="ph">
        <div>
            <h1>{{ __('Offer') }} <span class="mono">{{ $offer->code() }}</span> <span class="badge {{ \App\Models\Offer::BADGES[$offer->status] }}">{{ __('offer.'.$offer->status) }}</span></h1>
            <div class="sub"><x-logo :path="$req['buyer']['logo'] ?? null" size="24" /> {{ $offer->buyerName() }} · {{ __('Tender') }} <span class="mono">{{ $req['code'] }}</span>@if (filled($req['reply_by'])) · {{ __('Reply by') }} {{ \Illuminate\Support\Carbon::parse($req['reply_by'])->format('d.m.Y') }}@endif</div>
        </div>
        <div class="acts">
            @if ($open)<form method="POST" action="{{ route('offers.decline', $offer) }}">@csrf<button type="submit" class="btn">{{ __('Decline') }}</button></form>@endif
            @if ($offer->service_agreement_id)<a class="btn" href="{{ route('agreements.show', $offer->service_agreement_id) }}">{{ __('Service agreement') }}</a>@endif
            @if ($offer->status === 'accepted' && collect($offer->chosen)->keys()->contains(fn ($k) => ! str_starts_with($k, 's:')))
                @if ($offer->sale)
                    <a class="btn p" href="{{ route('sales.show', $offer->sale) }}">{{ __('Sale') }} {{ $offer->sale->code() }}</a>
                @else
                    @can('sales.manage')<form method="POST" action="{{ route('offers.sale', $offer) }}">@csrf<button type="submit" class="btn p"><x-icon name="upload" size="15" /> {{ __('Make a sale') }}</button></form>@endcan
                @endif
            @endif
            <a class="btn" href="{{ route('offers.index') }}"><x-icon name="arrow-left" size="15" /> {{ __('Offers') }}</a>
        </div>
    </div>
    <x-doc-steps :steps="['requested' => __('offer.requested'), 'offered' => __('offer.offered'), 'accepted' => __('offer.accepted')]" :current="$offer->status" :end="__('offer.'.$offer->status)" />

    @foreach ($errors->all() as $message)<div class="flash err">{{ $message }}</div>@endforeach
    @if (filled($req['comment']))<div class="card mb16"><h3>{{ __('Terms of the tender') }}</h3><div style="white-space:pre-line">{{ $req['comment'] }}</div></div>@endif
    @if ($offer->status === 'accepted')
        <div class="flash ok">{{ collect($offer->chosen)->keys()->contains(fn ($k) => ! str_starts_with($k, 's:')) ? __('The client accepted :count lines for :sum. Make a sale and enter the serial numbers.', ['count' => count($offer->chosen), 'sum' => $N($offer->chosenTotal())]) : __('The client accepted :count lines for :sum.', ['count' => count($offer->chosen), 'sum' => $N($offer->chosenTotal())]) }}@if ($offer->service_agreement_id) {{ __('The chosen services are a service agreement now.') }}@endif</div>
    @elseif ($offer->status === 'offered')
        <p class="small muted">{{ __('Sent. You can change the prices until the client chooses; send again after a change.') }}</p>
    @endif

    <form method="POST" action="{{ route('offers.update', $offer) }}">
        @csrf @method('PUT')
        @foreach (['lines' => [__('Models'), $products, 'product_id', 'category_id'], 'goods' => [__('Consumables'), $goods, 'consumable_id', 'consumable_category_id']] as $kind => [$heading, $own, $field, $catField])
            @continue(empty($req[$kind]))
            <div class="card mb16">
                <h3>{{ $heading }}</h3>
                <div class="tbl"><table>
                    <thead><tr><th>{{ __('Requested') }}</th><th>{{ __('Your offer') }}</th><th>{{ __('Price with VAT, all lines') }}</th><th>{{ __('Price with VAT, some lines') }}</th>@if ($kind === 'lines')<th>{{ __('substitute') }}</th>@endif @if ($offer->status === 'accepted')<th>{{ __('Accepted') }}</th>@endif</tr></thead>
                    <tbody>
                        @foreach ($req[$kind] as $line)
                            @php
                                $k = $line['key'];
                                $wanted = $line[$catField];
                                $choices = $own->filter(fn ($i) => $fits($kind === 'lines' ? $i->category : $i->consumableCategory, $wanted));
                            @endphp
                            <tr>
                                <td>@include('tenders.line', ['line' => $line, 'kind' => $kind])</td>
                                <td>
                                    <select name="{{ $kind }}[{{ $k }}][{{ $field }}]" @disabled(! $open) aria-label="{{ $categories[$wanted]?->label() }}">
                                        <option value="">{{ __('Not offered') }}</option>
                                        @foreach ($choices as $i)<option value="{{ $i->id }}" @selected($val($kind, $k, $field) === $i->id)>{{ $i->name }}@if ($kind === 'lines' && $i->brand) · {{ $i->brand->name }}@endif</option>@endforeach
                                    </select>
                                    @if ($choices->isEmpty())<div class="small muted">{{ __('None of yours in this category.') }}</div>@endif
                                </td>
                                <td><input type="number" name="{{ $kind }}[{{ $k }}][price_all]" value="{{ $val($kind, $k, 'price_all') }}" min="0" step="any" style="width:130px" @disabled(! $open)></td>
                                <td><input type="number" name="{{ $kind }}[{{ $k }}][price_part]" value="{{ $val($kind, $k, 'price_part') }}" min="0" step="any" style="width:130px" placeholder="{{ __('same') }}" @disabled(! $open)></td>
                                @if ($kind === 'lines')<td><input type="checkbox" name="lines[{{ $k }}][substitute]" value="1" @checked($val('lines', $k, 'substitute')) @disabled(! $open) aria-label="{{ __('substitute') }}"></td>@endif
                                @if ($offer->status === 'accepted')<td>{{ isset($offer->chosen[($kind === 'lines' ? 'p:' : 'g:').$k]) ? '✓ '.$N($offer->chosen[($kind === 'lines' ? 'p:' : 'g:').$k]) : '—' }}</td>@endif
                            </tr>
                        @endforeach
                    </tbody>
                </table></div>
            </div>
        @endforeach

        @if (! empty($req['services']))
            <div class="card mb16">
                <h3>{{ __('Services') }}</h3>
                <p class="small muted">{{ __('Price per device, each time the service is done. Leave it empty for a service you don’t offer.') }} {{ \Illuminate\Support\Carbon::parse($req['service_from'])->format('d.m.Y') }} – {{ \Illuminate\Support\Carbon::parse($req['service_to'])->format('d.m.Y') }}</p>
                <div class="tbl"><table>
                    <thead><tr><th>{{ __('Model') }}</th><th>{{ __('Service') }}</th><th>{{ __('Devices') }}</th><th>{{ __('Price with VAT, all lines') }}</th><th>{{ __('Price with VAT, some lines') }}</th>@if ($offer->status === 'accepted')<th>{{ __('Accepted') }}</th>@endif</tr></thead>
                    <tbody>
                        @foreach ($req['services'] as $line)
                            @php($k = $line['key'])
                            <tr>
                                <td>{{ $line['model'] }}</td>
                                <td>{{ $line['label'] }}</td>
                                <td>{{ $line['quantity'] }}</td>
                                <td><input type="number" name="services[{{ $k }}][price_all]" value="{{ $val('services', $k, 'price_all') }}" min="0" step="any" style="width:130px" @disabled(! $open) aria-label="{{ $line['model'] }} · {{ $line['label'] }}"></td>
                                <td><input type="number" name="services[{{ $k }}][price_part]" value="{{ $val('services', $k, 'price_part') }}" min="0" step="any" style="width:130px" placeholder="{{ __('same') }}" @disabled(! $open)></td>
                                @if ($offer->status === 'accepted')<td>{{ isset($offer->chosen['s:'.$k]) ? '✓ '.$N($offer->chosen['s:'.$k]) : '—' }}</td>@endif
                            </tr>
                        @endforeach
                    </tbody>
                </table></div>
            </div>
        @endif

        <div class="card mb16">
            <div class="grid g3">
                <div class="fld"><label for="delivery_days">{{ __('Delivery, days') }}</label><input id="delivery_days" type="number" name="delivery_days" value="{{ old('delivery_days', $offer->delivery_days) }}" min="0" max="365" @disabled(! $open)></div>
                <div class="fld"><label for="valid_until">{{ __('Valid until') }}</label><input id="valid_until" type="date" name="valid_until" value="{{ old('valid_until', $offer->valid_until?->toDateString()) }}" min="{{ today()->toDateString() }}" @disabled(! $open)></div>
                <div class="fld"><label for="comment">{{ __('Comment') }}</label><input id="comment" name="comment" value="{{ old('comment', $offer->comment) }}" maxlength="1000" @disabled(! $open)></div>
            </div>
            <p class="small muted">{{ __('A different model than asked is a substitute: tick it, or it is marked by itself when the brand differs. Empty “some lines” price = the same price.') }}</p>
        </div>

        @if ($open)
            <div class="savebar">
                @if ($offer->status === 'requested')<button type="submit" name="save" value="draft" class="btn">{{ __('Save draft') }}</button>@endif
                <button type="submit" name="save" value="send" class="btn p">{{ __('Send the offer') }}</button>
            </div>
        @endif
    </form>
@endsection

@extends('layouts.site')

{{-- Home of the public site. Params: $items (latest Marketplace models), $companies, $articles, $numbers. --}}
@php
    $fee = ['months' => \App\Services\Marketplace::freeMonths(), 'fee' => number_format(\App\Services\Marketplace::fee(), 0, '.', ' ')];
    // Features by the kind of client: [tab, [[icon, title, text], …]].
    $audiences = [
        'owners' => [__('Companies with equipment'), [
            ['devices', __('One record per device'), __('Serial number, inventory number, model, place and status. The history of every device can’t be changed.')],
            ['building', __('Warehouses, branches and people'), __('Areas and spots inside a branch, and a responsible employee for every device, confirmed by a handover document.')],
            ['qr-code', __('Inventory count by scanner'), __('QR labels on devices and places. Several people count one branch at once; stock changes only after review.')],
            ['ticket', __('Requests from branches'), __('Staff scan the QR code on a device and report a problem or order consumables. No login needed.')],
            ['maintenance', __('Maintenance and repairs'), __('Scheduled checks by days or by counter, repairs at service providers, spare parts with cost and warranty.')],
            ['tender', __('Purchasing'), __('Run a tender, compare offers side by side and accept the delivery straight into stock.')],
        ]],
        'sellers' => [__('Sellers'), [
            ['cart', __('Marketplace listing'), __('Show your models and consumables to every company on Ventory. :months months free, then :fee UZS per month.', $fee)],
            ['tender', __('Tenders come to you'), __('Answer open tenders and invitations with a price per line. No calls, no spreadsheets.')],
            ['file-text', __('Sale documents with serial numbers'), __('The client accepts your document and the devices appear in its stock at once.')],
            ['check-circle', __('Ratings from real clients'), __('Only a company that accepted a sale from you can rate you.')],
        ]],
        'service' => [__('Service providers'), [
            ['map-pin', __('Found by region and model'), __('Clients look for a service provider by where they are and what they use.')],
            ['wrench', __('Repair requests'), __('Receive the device, send a quote, repair after approval, return it. Every step is on record.')],
            ['contract', __('Service agreements'), __('Agree the services and a price per device inside the system.')],
            ['checklist', __('Outsourced maintenance'), __('Run the client’s scheduled checks under an agreement and report the results.')],
        ]],
    ];
    $industries = [
        ['cash-register', __('Retail chains')], ['oven', __('Bakeries and food production')], ['building', __('Banks')], ['spare-part', __('Factories')],
        ['laptop', __('Offices and IT')], ['coffee-machine', __('Restaurants and cafés')], ['warehouse', __('Warehouses and logistics')], ['refrigerator', __('Pharmacies and clinics')],
    ];
    $steps = [
        [__('Register your company'), __('Fill in the company profile. We check it and approve it.')],
        [__('Set up the structure'), __('Warehouses, branches, employees and their roles.')],
        [__('Load your equipment'), __('Import what you already have from Excel, or receive new deliveries.')],
        [__('Print labels and count'), __('Stick QR labels and confirm the data with a first inventory count.')],
    ];
    $sample = [
        ['cash-register', 'KM-204817', __('Cash register'), 'installed', 'b-grn'],
        ['barcode-scanner', 'SC-118092', __('Barcode scanner'), 'installed', 'b-grn'],
        ['scale', 'SL-550371', __('Scale'), 'in_service', 'b-amb'],
        ['label-printer', 'LP-771204', __('Label printer'), 'in_wh', 'b-blue'],
        ['laptop', 'NB-300915', __('Laptop'), 'installed', 'b-grn'],
    ];
@endphp

@section('wide')
    <section class="hero">
        <div class="sw">
            <div>
                <div class="eyebrow">{{ __('Equipment inventory for any business') }}</div>
                <h1>{{ __('Every device accounted for. Every action on record.') }}</h1>
                <p class="lead">{{ __('Ventory tracks equipment by serial number across warehouses and branches: who is responsible, where it is, what was repaired and what needs buying.') }}</p>
                <div class="acts">
                    @auth
                        <a href="{{ url('/home') }}" class="btn p lg">{{ __('Go to dashboard') }}</a>
                    @else
                        <a href="{{ route('register') }}" class="btn p lg">{{ __('Register your company') }}</a>
                    @endauth
                    <a href="#features" class="btn lg">{{ __('See the features') }}</a>
                </div>
                <p class="note">{{ __('Works in the browser. Interface in Uzbek, Russian, English, Kazakh and Tajik.') }}</p>
            </div>

            {{-- A drawing of the Devices list with sample rows: not real data. --}}
            <div class="shot" aria-hidden="true">
                <div class="shot-bar"><i></i><i></i><i></i></div>
                <table>
                    <thead><tr><th>{{ __('Serial number') }}</th><th>{{ __('Model') }}</th><th>{{ __('Status') }}</th></tr></thead>
                    <tbody>
                        @foreach ($sample as [$icon, $serial, $name, $status, $badge])
                            <tr><td class="mono b">{{ $serial }}</td><td><x-icon :name="$icon" size="16" /> {{ $name }}</td><td><span class="badge {{ $badge }}">{{ __('status.'.$status) }}</span></td></tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    </section>

    <section class="sec">
        <div class="sw">
            <h2>{{ __('For any business that runs on equipment') }}</h2>
            <p class="sec-sub">{{ __('Cash registers and scales in a shop, ovens in a bakery, ATMs and terminals in a bank, machines in a factory: one record for each unit.') }}</p>
            <ul class="chips">
                @foreach ($industries as [$icon, $label])
                    <li class="chip"><x-icon :name="$icon" size="18" /> {{ $label }}</li>
                @endforeach
            </ul>
        </div>
    </section>

    <section class="sec alt" id="features">
        <div class="sw">
            <h2>{{ __('What you get') }}</h2>
            <p class="sec-sub">{{ __('One company can do all three: keep its own equipment, sell and give service.') }}</p>
            <div class="aud-tabs" role="tablist" aria-label="{{ __('Features') }}" data-site-tabs>
                @foreach ($audiences as $key => [$label])
                    <button type="button" role="tab" id="tab-{{ $key }}" aria-controls="aud-{{ $key }}" aria-selected="{{ $loop->first ? 'true' : 'false' }}">{{ $label }}</button>
                @endforeach
            </div>
            @foreach ($audiences as $key => [$label, $features])
                <div class="aud" id="aud-{{ $key }}" role="tabpanel" aria-labelledby="tab-{{ $key }}">
                    <h3 class="aud-h">{{ $label }}</h3>
                    <div class="feats">
                        @foreach ($features as [$icon, $title, $text])
                            <div class="feat"><div class="ic"><x-icon :name="$icon" size="20" /></div><h3>{{ $title }}</h3><p>{{ $text }}</p></div>
                        @endforeach
                    </div>
                </div>
            @endforeach
        </div>
    </section>

    <section class="sec">
        <div class="sw">
            <h2>{{ __('Start in four steps') }}</h2>
            <ol class="steps4">
                @foreach ($steps as [$title, $text])
                    <li><span class="n">{{ $loop->iteration }}</span><h3>{{ $title }}</h3><p>{{ $text }}</p></li>
                @endforeach
            </ol>
        </div>
    </section>

    @if ($items->isNotEmpty())
        <section class="sec alt">
            <div class="sw">
                <div class="sec-head">
                    <div>
                        <h2>{{ __('On the Marketplace now') }}</h2>
                        <p class="sec-sub">{{ __('Sellers') }}: {{ $numbers['sellers'] }} · {{ __('Items on the Marketplace') }}: {{ $numbers['items'] }}@if ($numbers['tenders']) · {{ __('Open tenders') }}: {{ $numbers['tenders'] }}@endif</p>
                    </div>
                    <a href="{{ route('site.market') }}" class="btn">{{ __('Open the Marketplace') }} <x-icon name="chevron-right" size="15" /></a>
                </div>
                <div class="grid g3">
                    @foreach ($items as $item)
                        @include('site.item', ['goods' => false, 'seller' => $companies[$item->holding_id] ?? null, 'rating' => null])
                    @endforeach
                </div>
            </div>
        </section>
    @endif

    @if ($articles->isNotEmpty())
        <section class="sec">
            <div class="sw">
                <div class="sec-head">
                    <h2>{{ __('Articles') }}</h2>
                    <a href="{{ route('site.articles') }}" class="btn">{{ __('All articles') }} <x-icon name="chevron-right" size="15" /></a>
                </div>
                <div class="arts">
                    @foreach ($articles as $article)
                        @include('site.article-card')
                    @endforeach
                </div>
            </div>
        </section>
    @endif

    <section class="sec">
        <div class="sw">
            <div class="cta">
                <div>
                    <h2>{{ __('Put your equipment in order') }}</h2>
                    <p>{{ __('Register your company and start with one warehouse and a few branches.') }}</p>
                </div>
                <div class="acts">
                    @guest<a href="{{ route('register') }}" class="btn lg light">{{ __('Register your company') }}</a>@endguest
                    <a href="{{ route('site.contacts') }}" class="btn lg ghost">{{ __('Write to us') }}</a>
                </div>
            </div>
        </div>
    </section>
@endsection

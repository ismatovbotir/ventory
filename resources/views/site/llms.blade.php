@php
    $en = fn (string $text) => __($text, [], 'en');
@endphp
# Ventory

> {!! $en('Ventory tracks equipment by serial number across warehouses and branches: who is responsible, where it is, what was repaired and what needs buying.') !!}

Ventory is a web service for companies in Uzbekistan, Kazakhstan and Tajikistan. Any business that runs on equipment can use it: retail chains, bakeries, banks, factories, offices, restaurants, warehouses, pharmacies. The interface is in Uzbek, Russian, English, Kazakh and Tajik.

## What a company can do

- Keep one record per device: serial number, inventory number, model, place, status and a history that cannot be edited.
- Organise warehouses, branches, areas and spots, and make a person responsible for each device with a handover document.
- Count inventory with a scanner and QR labels; stock changes only after review.
- Take requests from branch staff, who scan the QR code on a device to report a problem or order consumables.
- Plan maintenance by days or by counter, send devices to service companies, and track spare parts with cost and warranty.
- Buy with tenders: compare offers side by side and receive the delivery straight into a warehouse.
- Sell equipment and consumables to other companies on the Marketplace, and take repairs and service agreements.

## Pages

- [Home]({{ route('site.home') }}): features by kind of company
- [Marketplace]({{ route('site.market') }}): equipment and consumables that companies sell; prices are given on request
- [Sellers]({{ route('site.sellers') }}): approved selling companies with their region and rating
- [Open tenders]({{ route('open-tenders.index') }}): what companies are looking to buy now
- [Articles]({{ route('site.articles') }}): guides and news
- [Contacts]({{ route('site.contacts') }}): how to reach the Ventory team

The same pages in Russian and English: add `?lang=ru` or `?lang=en` to the address.

## Good to know

- Prices, stock levels, phone numbers and emails of companies are not public: they are shown after signing up.
- Signing up is free of charge; a company is checked and approved before it can work.
@if ($articles->isNotEmpty())

## Articles

@foreach ($articles as $a)
- [{!! $a->title !!}]({{ route('site.article', $a->slug) }}) ({{ $a->locale }})@if ($a->summary): {!! str($a->summary)->squish() !!}@endif

@endforeach
@endif

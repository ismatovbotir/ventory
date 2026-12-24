@extends('layouts.app')

@section('title', __('Marketplace'))

{{-- Super admin: companies on the Marketplace. Params: $holdings, $products, $consumables (counts by holding), $payments. --}}
@section('content')
    @php($fee = number_format(\App\Services\Marketplace::fee(), 0, '.', ' '))
    <div class="ph">
        <div>
            <h1>{{ __('Marketplace') }}</h1>
            <div class="sub">{{ __(':months months free from your first item, then :fee UZS per month.', ['months' => \App\Services\Marketplace::freeMonths(), 'fee' => $fee]) }} {{ __('Record a payment when the company has paid.') }}</div>
        </div>
    </div>

    <div class="card tbl mb16">
        <table>
            <thead><tr><th>{{ __('Company') }}</th><th>{{ __('Items') }}</th><th>{{ __('Free until') }}</th><th>{{ __('Paid until') }}</th><th>{{ __('Status') }}</th><th>{{ __('Payment received') }}</th></tr></thead>
            <tbody>
                @forelse ($holdings as $h)
                    @php($until = \App\Services\Marketplace::until($h))
                    <tr>
                        <td class="b">{{ $h->name }}</td>
                        <td>{{ __('Equipment') }}: {{ $products[$h->id] ?? 0 }} · {{ __('Consumables') }}: {{ $consumables[$h->id] ?? 0 }}</td>
                        <td>{{ \App\Services\Marketplace::freeUntil($h)?->format('d.m.Y') ?? '—' }}</td>
                        <td>{{ $h->market_paid_until?->format('d.m.Y') ?? '—' }}</td>
                        <td>
                            @if (\App\Services\Marketplace::active($h))<span class="badge b-grn">{{ __('Shown until :date', ['date' => $until->format('d.m.Y')]) }}</span>
                            @else<span class="badge b-red">{{ __('Ended on :date', ['date' => $until?->format('d.m.Y') ?? '—']) }}</span>@endif
                        </td>
                        <td>
                            <form method="POST" action="{{ route('admin.market.pay', $h) }}" style="display:flex;gap:6px;flex-wrap:wrap">
                                @csrf
                                <select name="months" aria-label="{{ __('Months') }}">
                                    @foreach ([1, 3, 6, 12] as $m)<option value="{{ $m }}">{{ __('Months') }}: {{ $m }} · {{ number_format($m * \App\Services\Marketplace::fee(), 0, '.', ' ') }} UZS</option>@endforeach
                                </select>
                                <input name="comment" maxlength="255" placeholder="{{ __('Comment') }}" aria-label="{{ __('Comment') }}" style="width:140px">
                                <button class="btn sm p">{{ __('Record payment') }}</button>
                            </form>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="empty">{{ __('No company has listed items yet.') }}</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <h2 style="font-size:15px;margin:0 0 8px">{{ __('Payments') }}</h2>
    <div class="card tbl">
        <table>
            <thead><tr><th>{{ __('Date') }}</th><th>{{ __('Company') }}</th><th>{{ __('Months') }}</th><th>{{ __('Amount, UZS') }}</th><th>{{ __('Paid until') }}</th><th>{{ __('Comment') }}</th><th>{{ __('Recorded by') }}</th></tr></thead>
            <tbody>
                @forelse ($payments as $p)
                    <tr>
                        <td>{{ $p->created_at->format('d.m.Y') }}</td>
                        <td>{{ $p->holding?->name }}</td>
                        <td>{{ $p->months }}</td>
                        <td>{{ number_format((float) $p->amount, 0, '.', ' ') }}</td>
                        <td>{{ $p->paid_until->format('d.m.Y') }}</td>
                        <td>{{ $p->comment }}</td>
                        <td class="muted">{{ $p->user?->name }}</td>
                    </tr>
                @empty
                    <tr><td colspan="7" class="empty">{{ __('No payments yet.') }}</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
@endsection

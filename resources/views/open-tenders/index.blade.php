@extends('layouts.public')

@section('title', __('Open tenders'))

@section('content')
    <div class="ph">
        <div>
            <h1>{{ __('Open tenders') }}</h1>
            <div class="sub">{{ __('Retail chains on Ventory looking for equipment, consumables and service. To answer a tender, register your company as a supplier.') }}</div>
        </div>
    </div>

    <div class="tbl">
        <table>
            <thead><tr><th>№</th><th>{{ __('Region') }}</th><th>{{ __('Models') }}</th><th>{{ __('Consumables') }}</th><th>{{ __('Services') }}</th><th>{{ __('Published') }}</th><th>{{ __('Reply by') }}</th></tr></thead>
            <tbody>
                @forelse ($tenders as $t)
                    <tr>
                        <td><a class="b mono" href="{{ route('open-tenders.show', $t) }}">{{ $t->code() }}</a></td>
                        <td>{{ $regions[$t->holding_id] ?? '—' }}</td>
                        <td>{{ count($t->lines ?? []) ?: '—' }}</td>
                        <td>{{ count($t->goods ?? []) ?: '—' }}</td>
                        <td>{{ count($t->services ?? []) ?: '—' }}</td>
                        <td>{{ $t->sent_at?->format('d.m.Y') }}</td>
                        <td>{{ $t->reply_by?->format('d.m.Y') ?? '—' }}</td>
                    </tr>
                @empty
                    <tr><td colspan="7" class="empty">{{ __('No open tenders right now.') }}</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    {{ $tenders->links() }}
@endsection

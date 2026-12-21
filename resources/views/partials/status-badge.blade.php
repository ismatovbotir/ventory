{{-- Company (tenant) status badge. Param: status --}}
@php($badge = ['draft' => 'b-gry', 'pending' => 'b-amb', 'active' => 'b-grn', 'rejected' => 'b-red'][$status] ?? 'b-gry')
<span class="badge {{ $badge }}">{{ __('company.'.$status) }}</span>

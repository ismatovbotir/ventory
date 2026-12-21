{{-- Support level badge. Params: coverage (ServiceCoverage). --}}
<span class="badge {{ \App\Models\ServiceCoverage::BADGES[$coverage->level] ?? 'b-gry' }}" title="{{ $coverage->note }}">{{ $coverage->levelLabel() }}</span>

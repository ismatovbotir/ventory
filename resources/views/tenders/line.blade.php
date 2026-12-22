{{-- One requested line: category (and brand) × quantity, then the buyer's description. Params: $line, $kind, $categories, $brands. --}}
@if ($kind === 'services')
    <span class="b">{{ $line['title'] ?? $line['model'].' · '.$line['label'] }}</span> × {{ $line['quantity'] }}
@else
    <span class="b">{{ $categories[$line[$kind === 'lines' ? 'category_id' : 'consumable_category_id']]?->label() ?? '—' }}@if (! empty($line['brand_id'])) · {{ $brands[$line['brand_id']] ?? '' }}@endif</span>
    × {{ $kind === 'goods' ? rtrim(rtrim(number_format((float) $line['quantity'], 3, '.', ''), '0'), '.') : $line['quantity'] }}
    @if ($kind === 'lines' && empty($line['brand_id']))<span class="small muted">({{ __('Any brand') }})</span>@endif
    @php $text = $line['description'] ?? $line['name'] ?? null; @endphp
    @if (filled($text))<div class="small" style="white-space:pre-line;max-width:420px">{{ $text }}</div>@endif
@endif

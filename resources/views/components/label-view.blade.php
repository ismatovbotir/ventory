{{--
    Drawing of one label or price tag in true proportions, with the size written on it.
    - type "label": white label on a light yellow liner; columns = labels side by side without a gap;
    - type "price_tag": cardboard tags in a row, no liner; mark (LabelTemplate::MARKS) between them,
      mark-mm = width of the notch (each side, or in the center).
    - type "receipt": a paper roll, width in mm and length in metres; the roll stands on its end, a longer one is thicker.
    - type "ribbon": the same roll on a paper core for every size; only the caption changes.
    Width and height in mm (the whole row). Size: scale (px per mm) or max (px: fit into such a box).
--}}
@props(['width', 'height' => null, 'length' => null, 'type' => 'label', 'columns' => 1, 'mark' => null, 'markMm' => null, 'scale' => 1.6, 'max' => null])
@php
    $w = (float) $width;
    $h = (float) $height;
    $tag = $type === 'price_tag';
    $columns = $tag ? 1 : max(1, (int) $columns);
    $side = 3;            // around the label: liner, or background of a tag
    $edge = $tag ? 7 : 3; // above and below: the next tags are visible there
    $W = $w + 2 * $side;
    $H = $h + 2 * $edge;
    $px = $max ? $max / max($W, $H) : $scale;
    $cw = $w / $columns;
    $n = fn ($v) => \App\Models\Consumable::qty((float) $v);
    $text = $n($cw).'×'.$n($h);
    $font = min(0.8 * $cw / (0.58 * mb_strlen($text)), $h * 0.4, 14);
    if ($type === 'receipt' && $w > 0 && $length > 0) {
        // Outer diameter from the length: 12 mm core, paper about 0.055 mm thick.
        $d = sqrt(144 + 4 * (float) $length * 1000 * 0.055 / M_PI);
        $e = $d * 0.17;   // half height of the round top
        $flap = 8;        // the loose paper end on the right
        $RW = $d + $flap + 2;
        $RH = $w + 2 * $e + 2;
        $rpx = $max ? $max / max($RW, $RH) : $scale;
        $lines = [$n($w).' '.__('mm'), $n($length).' '.__('m')];
        $rfont = min(0.8 * $d / (0.6 * max(array_map('mb_strlen', $lines))), $w * 0.25, 13);
        $f = fn ($v) => round($v, 2);
        $teeth = implode(' ', array_map(fn ($i) => ($i % 2 ? '1.6 ' : '-1.6 ').$f($w / 12), range(0, 11)));
    }
    $captions = [$w > 0 ? $n($w).' '.__('mm') : '', $length > 0 ? $n($length).' '.__('m') : '']; // ribbon
    $notch = min((float) ($markMm ?: 8), $w / 2);
    $cut = 3.5; // height of a notch
@endphp
@if ($type === 'ribbon')
    <svg {{ $attributes->merge(['class' => 'label-view']) }} viewBox="0 0 56 92" width="{{ round(56 * ($max ? $max / 92 : $scale), 1) }}" height="{{ round(92 * ($max ? $max / 92 : $scale), 1) }}" role="img"
        aria-label="{{ implode(' × ', array_filter($captions)) }}">
        <path d="M6 15 V54 A22 7 0 0 0 50 54 V15 Z" fill="#1f2937" />
        <ellipse cx="28" cy="15" rx="22" ry="7" fill="#374151" />
        <ellipse cx="28" cy="15" rx="16" ry="5" fill="none" stroke="#6b7280" stroke-width=".4" />
        {{-- Paper core, sticking out of the roll. --}}
        <path d="M18 6 V15 A10 3.2 0 0 0 38 15 V6 Z" fill="#c8a06a" stroke="#8a6a3d" stroke-width=".4" />
        <ellipse cx="28" cy="6" rx="10" ry="3.2" fill="#dcbb8a" stroke="#8a6a3d" stroke-width=".4" />
        <ellipse cx="28" cy="6" rx="7.4" ry="2.2" fill="#6b4f2a" />
        @foreach ($captions as $i => $caption)
            <text data-caption x="28" y="{{ 71 + $i * 13 }}" font-size="12" font-weight="600" fill="#374151" text-anchor="middle" dominant-baseline="central">{{ $caption }}</text>
        @endforeach
    </svg>
@elseif (isset($lines))
    <svg {{ $attributes->merge(['class' => 'label-view']) }} viewBox="0 0 {{ round($RW, 2) }} {{ round($RH, 2) }}" width="{{ round($RW * $rpx, 1) }}" height="{{ round($RH * $rpx, 1) }}" role="img"
        aria-label="{{ $n($w).' '.__('mm').' × '.$n($length).' '.__('m') }}">
        {{-- Standing on its end: paper end, body, top with windings and the core. --}}
        <g stroke="#9ca3af" stroke-width=".4" transform="translate(1 1)">
            <path d="M{{ $f($d / 2) }} {{ $f($e) }} H{{ $f($d + $flap) }} l{{ $teeth }} H{{ $f($d / 2) }} Z" fill="#f3f4f6" />
            <path d="M0 {{ $f($e) }} V{{ $f($e + $w) }} A{{ $f($d / 2) }} {{ $f($e) }} 0 0 0 {{ $f($d) }} {{ $f($e + $w) }} V{{ $f($e) }} Z" fill="#fff" />
            <ellipse cx="{{ $f($d / 2) }}" cy="{{ $f($e) }}" rx="{{ $f($d / 2) }}" ry="{{ $f($e) }}" fill="#f9fafb" />
            @foreach ([0.8, 0.6] as $k)<ellipse cx="{{ $f($d / 2) }}" cy="{{ $f($e) }}" rx="{{ $f(6 + ($d / 2 - 6) * $k) }}" ry="{{ $f((6 + ($d / 2 - 6) * $k) * 0.34) }}" fill="none" stroke="#d1d5db" stroke-width=".3" />@endforeach
            <ellipse cx="{{ $f($d / 2) }}" cy="{{ $f($e) }}" rx="6" ry="2.04" fill="#4b5563" />
        </g>
        @foreach ($lines as $i => $line)
            <text x="{{ $f(1 + $d / 2) }}" y="{{ $f(1 + 1.8 * $e + $w / 2 + ($i - 0.5) * $rfont * 1.2) }}" font-size="{{ $f($rfont) }}" font-weight="600" fill="#374151" text-anchor="middle" dominant-baseline="central">{{ $line }}</text>
        @endforeach
    </svg>
@elseif ($w > 0 && $h > 0)
    <svg {{ $attributes->merge(['class' => 'label-view']) }} viewBox="0 0 {{ $W }} {{ $H }}" width="{{ round($W * $px, 1) }}" height="{{ round($H * $px, 1) }}" role="img"
        aria-label="{{ $n($w).' × '.$n($h).' '.__('mm').($tag && $mark ? ', '.__('mark.'.$mark) : '') }}">
        <rect width="{{ $W }}" height="{{ $H }}" fill="{{ $tag ? '#e5e7eb' : '#fdf0b3' }}" />
        @if ($tag)
            <rect x="{{ $side }}" y="-1" width="{{ $w }}" height="{{ $H + 2 }}" fill="#fff" stroke="#9ca3af" stroke-width=".3" />
            @foreach ([$edge, $edge + $h] as $y)
                @if ($mark === 'black_mark')
                    {{-- Printed on the back; drawn above the tear line. --}}
                    <rect x="{{ $side }}" y="{{ $y - 4 }}" width="{{ $w }}" height="3" fill="#111827" />
                @endif
                <line x1="{{ $side }}" x2="{{ $side + $w }}" y1="{{ $y }}" y2="{{ $y }}" stroke="#6b7280" stroke-width=".5" @if ($mark === 'black_mark') stroke-dasharray="2 1.4" @endif />
                @if ($mark === 'notch_sides')
                    @foreach ([$side - 1, $side + $w - $notch] as $x)<rect x="{{ $x }}" y="{{ $y - $cut / 2 }}" width="{{ $notch + 1 }}" height="{{ $cut }}" rx=".8" fill="#e5e7eb" stroke="#9ca3af" stroke-width=".3" />@endforeach
                @elseif ($mark === 'notch_center')
                    <rect x="{{ $side + ($w - $notch) / 2 }}" y="{{ $y - $cut / 2 }}" width="{{ $notch }}" height="{{ $cut }}" rx="1.7" fill="#e5e7eb" stroke="#9ca3af" stroke-width=".3" />
                @endif
            @endforeach
        @else
            @for ($c = 0; $c < $columns; $c++)
                <rect x="{{ $side + $c * $cw }}" y="{{ $edge }}" width="{{ $cw }}" height="{{ $h }}" rx="{{ $columns > 1 ? 0 : 1.5 }}" fill="#fff" stroke="#d9c98a" stroke-width=".4" />
            @endfor
        @endif
        @for ($c = 0; $c < $columns; $c++)
            <text x="{{ $side + ($c + 0.5) * $cw }}" y="{{ $H / 2 }}" font-size="{{ round($font, 2) }}" font-weight="600" fill="#374151" text-anchor="middle" dominant-baseline="central">{{ $text }}</text>
        @endfor
    </svg>
@endif

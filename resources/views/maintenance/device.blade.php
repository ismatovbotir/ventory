{{-- Maintenance block on the device page: next tests, counter (e.g. print head km), recent reports. --}}
@php
    $canRun = auth()->user()->can('maintenance.run');
    $counter = $plan->pluck('counter')->filter()->first();
@endphp
@if ($plan->isNotEmpty() || $reports->isNotEmpty())
    <h3 style="margin:18px 0 10px">{{ __('Maintenance') }}</h3>
    @if ($plan->isNotEmpty())
        <div class="tbl mb16">
            <table>
                <thead><tr><th>{{ __('Template') }}</th><th>{{ __('Last test') }}</th><th>{{ __('Due') }}</th><th></th></tr></thead>
                <tbody>
                    @foreach ($plan as $row)
                        <tr>
                            <td>{{ $row['template']->label() }}<div class="small muted">{{ $row['template']->intervalLabel() }}</div></td>
                            <td class="muted">{{ $row['last']?->created_at->format('d.m.Y') ?? __('Never') }}</td>
                            @include('maintenance.due', ['row' => $row])
                            <td style="text-align:right">
                                @if ($canRun && $asset->status === \App\Models\Asset::INSTALLED)
                                    <a class="btn sm p" href="{{ route('maintenance.create', [$asset, $row['template']]) }}">{{ __('Run test') }}</a>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif

    @if ($counter)
        <div class="card mb16">
            <div style="display:flex;justify-content:space-between;gap:12px;flex-wrap:wrap;align-items:center">
                <div>
                    <div class="small muted">{{ __('Counter') }}</div>
                    <div class="b" style="font-size:18px">
                        {{ $counter['current'] !== null ? $counter['current'] + 0 : '—' }}@if ($counter['life']) / {{ $counter['life'] + 0 }}@endif {{ $counter['unit'] }}
                    </div>
                    @if ($counter['worn'])<div class="red small b">{{ __('The part is near the end of its life. Replace it soon.') }}</div>@endif
                    @if ($counter['rate'])<div class="small muted">{{ __('About :n :unit per day', ['n' => round($counter['rate'], 2), 'unit' => $counter['unit']]) }}</div>@endif
                </div>
                @if ($canRun)
                    <form method="POST" action="{{ route('maintenance.reading', $asset) }}" style="display:flex;gap:6px;align-items:center;flex-wrap:wrap">
                        @csrf
                        <input name="value" inputmode="decimal" required placeholder="{{ $counter['unit'] }}" style="width:110px" aria-label="{{ __('Counter reading') }}">
                        <label class="chk"><input type="checkbox" name="is_reset" value="1"> {{ __('Part replaced') }}</label>
                        <button type="submit" class="btn sm">{{ __('Enter reading') }}</button>
                    </form>
                @endif
            </div>
            @error('value')<span class="err-text">{{ $message }}</span>@enderror
        </div>
    @endif

    @if ($reports->isNotEmpty())
        <div class="tbl mb16">
            <table>
                <thead><tr><th>{{ __('Date') }}</th><th>{{ __('Template') }}</th><th>{{ __('Performed by') }}</th><th>{{ __('Result') }}</th></tr></thead>
                <tbody>
                    @foreach ($reports as $r)
                        <tr>
                            <td><a href="{{ route('maintenance.report', $r) }}">{{ $r->created_at->format('d.m.Y H:i') }}</a></td>
                            <td>{{ $r->title() }}</td>
                            <td>{{ $r->performer_name }}</td>
                            <td>@if ($r->passed)<span class="badge b-grn">{{ __('Passed') }}</span>@else<span class="badge b-red">{{ __('Failed') }}</span>@endif</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
@endif

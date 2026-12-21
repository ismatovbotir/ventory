@extends('layouts.app')

@section('title', $template->label())

@section('content')
    <div class="ph">
        <div>
            <h1>{{ $template->label() }}</h1>
            <div class="sub"><span class="mono">{{ $asset->serial }}</span> · {{ $asset->product->name }} · {{ $asset->placeName() }}</div>
        </div>
        <div class="acts"><a class="btn" href="{{ route('stock.show', $asset) }}">← {{ __('Back') }}</a></div>
    </div>

    @if ($errors->has('photos'))
        <div class="flash err">{{ $errors->first('photos') }}</div>
    @elseif ($errors->any())
        <div class="flash err">{{ __('Check the highlighted steps.') }}</div>
    @endif

    <form method="POST" action="{{ route('maintenance.store', [$asset, $template]) }}" enctype="multipart/form-data" class="card" style="max-width:900px">
        @csrf
        @if ($template->reference)<p class="small muted">{{ __('Reference') }}: {{ $template->reference }}</p>@endif

        @foreach ($template->steps as $step)
            @php($p = $step->position)
            <div class="run-step">
                <div class="muted b">{{ $p }}</div>
                <div>
                    <div class="b">{{ $step->label() }}</div>
                    @if ($step->helpText())
                        <div class="step-hint">ⓘ {!! nl2br(e($step->helpText())) !!}</div>
                    @endif
                    @if (in_array($step->type, ['measure', 'count'], true))
                        <div class="small muted">
                            {{ __('Allowed') }}: {{ $step->min !== null ? $step->min + 0 : '…' }} – {{ $step->max !== null ? $step->max + 0 : '…' }} {{ $step->unit }}
                            @if ($step->is_counter) · {{ __('Counter reading') }}@endif
                        </div>
                    @endif
                    @if ($step->tool)
                        <div class="fld" style="margin-top:6px">
                            <label for="tool-{{ $p }}">{{ __('Instrument') }}: {{ $step->tool->label() }}</label>
                            <select id="tool-{{ $p }}" name="tools[{{ $p }}]">
                                <option value="">—</option>
                                @foreach ($tools[$step->test_tool_id] ?? [] as $unit)
                                    <option value="{{ $unit->id }}" @selected(old("tools.$p") === $unit->id) @disabled(! $unit->isApproved())>
                                        {{ $unit->serial }}@if ($unit->valid_until) · {{ __('valid until') }} {{ $unit->valid_until->format('d.m.Y') }}@endif{{ $unit->isApproved() ? '' : ' · '.__('expired') }}
                                    </option>
                                @endforeach
                            </select>
                            @error("tools.$p")<span class="err-text">{{ $message }}</span>@enderror
                            @if (empty($tools[$step->test_tool_id]))<span class="hint">{{ __('Add your instrument on the Test tools page first.') }}</span>@endif
                        </div>
                    @endif
                </div>
                <div>
                    @switch($step->type)
                        @case('check')
                            <div class="yn">
                                <label><input type="radio" name="steps[{{ $p }}]" value="yes" @checked(old("steps.$p") === 'yes')> {{ __('Yes') }}</label>
                                <label><input type="radio" name="steps[{{ $p }}]" value="no" @checked(old("steps.$p") === 'no')> {{ __('No') }}</label>
                            </div>
                            @break
                        @case('measure')
                        @case('count')
                            <div style="display:flex;gap:6px;align-items:center">
                                <input name="steps[{{ $p }}]" value="{{ old("steps.$p") }}" inputmode="decimal" aria-label="{{ $step->label() }}" style="width:140px">
                                <span class="muted">{{ $step->unit }}</span>
                            </div>
                            @break
                        @case('photo')
                            <input type="file" name="photos[{{ $p }}]" accept="image/jpeg,image/png,image/webp" capture="environment" aria-label="{{ $step->label() }}">
                            @error("photos.$p")<span class="err-text">{{ $message }}</span>@enderror
                            @break
                        @default
                            <textarea name="steps[{{ $p }}]" rows="2" maxlength="1000" aria-label="{{ $step->label() }}">{{ old("steps.$p") }}</textarea>
                    @endswitch
                    @error("steps.$p")<span class="err-text">{{ $message }}</span>@enderror
                </div>
            </div>
        @endforeach

        <div class="fld" style="margin-top:12px">
            <label for="comment">{{ __('Comment') }}</label>
            <textarea id="comment" name="comment" rows="2" maxlength="2000">{{ old('comment') }}</textarea>
        </div>
        <button type="submit" class="btn p">{{ __('Save report') }}</button>
    </form>
@endsection

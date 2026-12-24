{{-- In-house or outsourced, for one maintenance type. Params: $template, $rule, $agreements (those that can be chosen), $rows (branches). --}}
@extends('layouts.app')

@section('title', __('Performed by'))

@php
    $chosen = old('agreement', $rule?->service_agreement_id);
    $out = old('performer', $chosen ? 'out' : 'in') === 'out';
@endphp

@section('content')
    <div class="ph">
        <div>
            <h1>{{ __('Performed by') }}: {{ $template->label() }}</h1>
            <div class="sub">{{ $template->intervalLabel() }}</div>
        </div>
        <div class="acts">
            <a class="btn" href="{{ route('mtemplates.index') }}"><x-icon name="arrow-left" size="15" /> {{ __('Maintenance templates') }}</a>
            @can('service.partners')<a class="btn" href="{{ route('agreements.create') }}"><x-icon name="plus" size="15" /> {{ __('Request to a supplier') }}</a>@endcan
        </div>
    </div>
    @error('agreement')<div class="flash err" role="alert">{{ $message }}</div>@enderror

    <form method="POST" action="{{ route('mtemplates.performers.save', $template) }}">
        @csrf @method('PUT')
        <div class="card mb16">
            <label class="chk"><input type="radio" name="performer" value="in" @checked(! $out)> <b>{{ __('In-house') }}</b></label>
            <div class="small muted" style="margin:0 0 10px 24px">{{ __('Our staff run the test.') }}</div>
            <label class="chk"><input type="radio" name="performer" value="out" @checked($out) @disabled($agreements->isEmpty())> <b>{{ __('Outsourced') }}</b></label>
            <div class="small muted" style="margin-left:24px">{{ __('A supplier runs it under an agreement. The supplier and the end date come from the agreement.') }}</div>
            <div id="outsource" style="margin:10px 0 0 24px" @unless ($out) hidden @endunless>
                <div class="fld">
                    <label for="agreement">{{ __('Service agreement') }}</label>
                    <select id="agreement" name="agreement" @disabled(! $out)>
                        @foreach ($agreements as $a)<option value="{{ $a->id }}" @selected($chosen === $a->id)>{{ $a->label() }}@if (in_array($a->status(), ['ended', 'disconnected', 'later'], true)) ({{ __('agreement.'.$a->status()) }})@endif</option>@endforeach
                    </select>
                </div>
            </div>
            @if ($agreements->isEmpty())<p class="small" style="margin:10px 0 0 24px">{{ __('No accepted agreement includes this maintenance type yet: send a request to a supplier first.') }}</p>@endif
        </div>

        @if ($agreements->isNotEmpty())
            <details class="mb16" @if ($rows->contains(fn ($r) => $r['rule'])) open @endif>
                <summary class="b" style="cursor:pointer;margin-bottom:8px">{{ __('Exceptions for single branches') }}</summary>
                <div class="tbl">
                    <table>
                        <thead><tr><th>{{ __('Branch') }}</th><th>{{ __('Performed by') }}</th><th>{{ __('Today') }}</th></tr></thead>
                        <tbody>
                            @foreach ($rows as $row)
                                @php($pick = old('branches.'.$row['branch']->id, $row['rule'] ? ($row['rule']->service_agreement_id ?? 'own') : ''))
                                <tr>
                                    <td><x-place-link :location="$row['branch']" /></td>
                                    <td>
                                        <select name="branches[{{ $row['branch']->id }}]" aria-label="{{ __('Performed by') }}: {{ $row['branch']->name }}">
                                            <option value="">{{ __('As chosen above') }}</option>
                                            <option value="own" @selected($pick === 'own')>{{ __('In-house') }}</option>
                                            @foreach ($agreements->filter(fn ($a) => $a->covers($row['branch']->id) || $a->id === $pick) as $a)<option value="{{ $a->id }}" @selected($pick === $a->id)>{{ $a->label() }}</option>@endforeach
                                        </select>
                                    </td>
                                    <td class="small">{{ $row['now']?->centerName() ?? __('In-house') }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </details>
        @endif
        <button type="submit" class="btn p">{{ __('Save') }}</button>
    </form>
    <script>
        document.querySelectorAll('[name="performer"]').forEach(r => r.addEventListener('change', () => {
            const out = document.querySelector('[name="performer"]:checked').value === 'out';
            document.getElementById('outsource').hidden = !out;
            document.getElementById('agreement').disabled = !out;
        }));
    </script>
@endsection

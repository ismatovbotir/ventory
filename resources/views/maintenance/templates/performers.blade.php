@extends('layouts.app')

@section('title', __('Performed by'))

@section('content')
    <div class="ph">
        <div>
            <h1>{{ __('Performed by') }}: {{ $template->label() }}</h1>
            <div class="sub">{{ $template->intervalLabel() }} · {{ __('Who runs this test at each branch') }}</div>
        </div>
        <div class="acts"><a class="btn" href="{{ route('mtemplates.index') }}">← {{ __('Maintenance templates') }}</a></div>
    </div>
    @error('performers')<div class="flash err" role="alert">{{ $message }}</div>@enderror
    @if ($links->isEmpty())
        <div class="card"><p>{{ __('No service center may run maintenance tests yet. Connect one and choose its branches on Service centers.') }}</p><a class="btn p" href="{{ route('centers.index') }}">{{ __('Service centers') }}</a></div>
    @else
        <form method="POST" action="{{ route('mtemplates.performers.save', $template) }}">
            @csrf @method('PUT')
            <div class="filters">
                <select id="for-all" aria-label="{{ __('For all branches') }}">
                    <option value="-">{{ __('For all branches') }}…</option>
                    <option value="">{{ __('Our staff') }}</option>
                    @foreach ($links as $l)<option value="{{ $l->id }}">{{ $l->centerName() }}</option>@endforeach
                </select>
                <span class="small muted">{{ __('A center can be chosen only at branches where it may run tests (Service centers).') }}</span>
            </div>
            <div class="tbl mb16">
                <table>
                    <thead><tr><th>{{ __('Branch') }}</th><th>{{ __('Performed by') }}</th></tr></thead>
                    <tbody>
                        @foreach ($rows as $row)
                            <tr>
                                <td><x-place-link :location="$row['branch']" /></td>
                                <td>
                                    @if ($row['candidates']->isEmpty())
                                        <span class="muted">{{ __('Our staff') }}</span>
                                    @else
                                        <select name="performers[{{ $row['branch']->id }}]" aria-label="{{ __('Performed by') }}: {{ $row['branch']->name }}">
                                            <option value="">{{ __('Our staff') }}</option>
                                            @foreach ($row['candidates'] as $l)<option value="{{ $l->id }}" @selected($row['link']?->id === $l->id)>{{ $l->centerName() }}</option>@endforeach
                                        </select>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <button type="submit" class="btn p">{{ __('Save') }}</button>
        </form>
        <script>
            document.getElementById('for-all').addEventListener('change', e => {
                if (e.target.value === '-') return;
                document.querySelectorAll('select[name^="performers["]').forEach(s => { if ([...s.options].some(o => o.value === e.target.value)) s.value = e.target.value; });
            });
        </script>
    @endif
@endsection

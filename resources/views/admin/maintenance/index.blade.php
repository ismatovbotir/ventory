@extends('layouts.app')

@section('title', __('Maintenance templates'))

@section('content')
    <div class="ph">
        <div>
            <h1>{{ __('Maintenance templates') }}</h1>
            <div class="sub">{{ __('Global tests offered to every company: what to check, on which equipment, how often') }}</div>
        </div>
        <div class="acts">
            <a class="btn" href="{{ route('admin.directories.index', ['type' => 'tools']) }}">{{ __('Test tools') }}</a>
            <a class="btn p" href="{{ route('admin.maintenance.create') }}"><x-icon name="plus" size="15" /> {{ __('New template') }}</a>
        </div>
    </div>

    <div class="tbl">
        <table>
            <thead><tr><th>{{ __('Template') }}</th><th>{{ __('Applies to') }}</th><th>{{ __('Interval') }}</th><th>{{ __('Steps') }}</th><th>{{ __('Switched off by') }}</th><th></th></tr></thead>
            <tbody>
                @forelse ($templates as $t)
                    <tr>
                        <td><a class="b" href="{{ route('admin.maintenance.edit', $t) }}">{{ $t->label() }}</a> @unless ($t->is_active)<span class="badge b-gry">{{ __('Off') }}</span>@endunless</td>
                        <td class="small">{{ $t->categories->map->label()->implode(', ') }}</td>
                        <td>{{ $t->intervalLabel() }}</td>
                        <td>{{ $t->steps->count() }}</td>
                        <td class="muted">{{ $t->disabled_by_count }}</td>
                        <td style="text-align:right;white-space:nowrap">
                            <a class="btn sm" href="{{ route('admin.maintenance.edit', $t) }}">{{ __('Edit') }}</a>
                            <form method="POST" action="{{ route('admin.maintenance.destroy', $t) }}" style="display:inline">
                                @csrf @method('DELETE')
                                <button type="submit" class="btn sm">{{ __('Delete') }}</button>
                            </form>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="empty">{{ __('No templates yet.') }}</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
@endsection

@extends('layouts.app')

@section('title', __('Maintenance templates'))

@php($canManage = auth()->user()->can('maintenance.manage'))

@section('content')
    <div class="ph">
        <div>
            <h1>{{ __('Maintenance templates') }}</h1>
            <div class="sub">{{ __('What is tested on which equipment and how often') }}</div>
        </div>
        @if ($canManage)
            <div class="acts"><a class="btn p" href="{{ route('mtemplates.create') }}">＋ {{ __('New template') }}</a></div>
        @endif
    </div>

    <h3>{{ __('Global templates') }}</h3>
    <p class="small muted">{{ __('Prepared by Ventory for everyone. Switch one off, or copy it to change steps and limits for your company.') }}</p>
    <div class="tbl mb16">
        <table>
            <thead><tr><th>{{ __('Template') }}</th><th>{{ __('Applies to') }}</th><th>{{ __('Interval') }}</th><th>{{ __('Steps') }}</th><th>{{ __('Status') }}</th>@if ($performers)<th>{{ __('Performed by') }}</th>@endif<th></th></tr></thead>
            <tbody>
                @forelse ($global as $t)
                    @php($off = $t->disabledBy->isNotEmpty())
                    <tr>
                        <td class="b">{{ $t->label() }}@if ($t->reference)<div class="small muted">{{ $t->reference }}</div>@endif</td>
                        <td class="small">{{ $t->categories->map->label()->implode(', ') }}</td>
                        <td>{{ $t->intervalLabel() }}</td>
                        <td><details><summary>{{ $t->steps->count() }}</summary><ol class="small">@foreach ($t->steps as $s)<li>{{ $s->label() }}</li>@endforeach</ol></details></td>
                        <td>@if ($off)<span class="badge b-gry">{{ __('Off') }}</span>@else<span class="badge b-grn">{{ __('On') }}</span>@endif</td>
                        @if ($performers)<td class="small">@if ($canManage)<a href="{{ route('mtemplates.performers', $t) }}">@endif{{ $performers[$t->id]->map(fn ($n, $who) => $who.' ('.$n.')')->implode(', ') }}@if ($canManage)</a>@endif</td>@endif
                        <td style="text-align:right;white-space:nowrap">
                            @if ($canManage)
                                <form method="POST" action="{{ route('mtemplates.toggle', $t) }}" style="display:inline">@csrf<button type="submit" class="btn sm">{{ $off ? __('Switch on') : __('Switch off') }}</button></form>
                                <form method="POST" action="{{ route('mtemplates.clone', $t) }}" style="display:inline">@csrf<button type="submit" class="btn sm">{{ __('Copy and change') }}</button></form>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="7" class="empty">{{ __('No templates yet.') }}</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <h3>{{ __('Your templates') }}</h3>
    <div class="tbl">
        <table>
            <thead><tr><th>{{ __('Template') }}</th><th>{{ __('Applies to') }}</th><th>{{ __('Interval') }}</th><th>{{ __('Steps') }}</th><th>{{ __('Status') }}</th>@if ($performers)<th>{{ __('Performed by') }}</th>@endif<th></th></tr></thead>
            <tbody>
                @forelse ($own as $t)
                    <tr>
                        <td class="b">{{ $t->label() }}@if ($t->source)<div class="small muted">{{ __('Copy of: :name', ['name' => $t->source->label()]) }}</div>@endif</td>
                        <td class="small">{{ $t->categories->map->label()->merge($t->products->pluck('name'))->implode(', ') }}</td>
                        <td>{{ $t->intervalLabel() }}</td>
                        <td>{{ $t->steps->count() }}</td>
                        <td>@if ($t->is_active)<span class="badge b-grn">{{ __('On') }}</span>@else<span class="badge b-gry">{{ __('Off') }}</span>@endif</td>
                        @if ($performers)<td class="small">@if ($canManage)<a href="{{ route('mtemplates.performers', $t) }}">@endif{{ $performers[$t->id]->map(fn ($n, $who) => $who.' ('.$n.')')->implode(', ') }}@if ($canManage)</a>@endif</td>@endif
                        <td style="text-align:right;white-space:nowrap">
                            @if ($canManage)
                                <a class="btn sm" href="{{ route('mtemplates.edit', $t) }}">{{ __('Edit') }}</a>
                                <form method="POST" action="{{ route('mtemplates.destroy', $t) }}" style="display:inline">@csrf @method('DELETE')<button type="submit" class="btn sm">{{ __('Delete') }}</button></form>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="7" class="empty">{{ __('No own templates yet.') }}</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
@endsection

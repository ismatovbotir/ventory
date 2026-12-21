@extends('layouts.app')

@section('title', __('Clients (tenants)'))

@section('content')
    <div class="ph">
        <div>
            <h1>{{ __('Clients (tenants)') }}</h1>
            <div class="sub">{{ __('Companies using Ventory') }}</div>
        </div>
    </div>

    <div class="tabs">
        <a href="{{ route('admin.tenants.index') }}" class="{{ $status ? '' : 'on' }}">{{ __('All') }} ({{ $counts->sum() }})</a>
        @foreach (\App\Http\Controllers\Admin\TenantController::STATUSES as $s)
            <a href="{{ route('admin.tenants.index', ['status' => $s]) }}" class="{{ $status === $s ? 'on' : '' }}">{{ __('company.'.$s) }} ({{ $counts[$s] ?? 0 }})</a>
        @endforeach
    </div>

    <div class="tbl">
        <table>
            <thead>
                <tr>
                    <th>{{ __('Company') }}</th>
                    <th>{{ __('Type') }}</th>
                    <th>{{ __('INN (STIR)') }}</th>
                    <th>{{ __('Owner') }}</th>
                    <th>{{ __('Users') }}</th>
                    <th>{{ __('Status') }}</th>
                    <th>{{ __('Signed up') }}</th>
                    <th></th>
                </tr>
            </thead>
            <tbody>
                @forelse ($tenants as $tenant)
                    @php($owner = $tenant->users->first())
                    <tr>
                        <td class="b">
                            {{ $tenant->company->name ?? $tenant->name }}
                            @if ($tenant->company)
                                <div class="small muted">{{ $tenant->company->address }} · {{ $tenant->company->phone }}@if ($tenant->company->map_url) · <a href="{{ $tenant->company->map_url }}" target="_blank" rel="noopener noreferrer">{{ __('Open on map') }} ↗</a>@endif</div>
                            @endif
                        </td>
                        <td>{{ $tenant->typeLabel() }}</td>
                        <td>{{ $tenant->company->tax_id ?? '—' }}</td>
                        <td class="muted">{{ $owner?->name }}<div class="small">{{ $owner?->email }}</div></td>
                        <td>{{ $tenant->users_count }}</td>
                        <td>@include('partials.status-badge', ['status' => $tenant->status])</td>
                        <td class="muted">{{ $tenant->created_at?->format('d.m.Y') }}</td>
                        <td style="white-space:nowrap">
                            @if ($tenant->company && $tenant->status !== 'active')
                                <form method="POST" action="{{ route('admin.tenants.approve', $tenant) }}" style="display:inline">
                                    @csrf
                                    <button type="submit" class="btn sm p">{{ __('Approve') }}</button>
                                </form>
                            @endif
                            @if (in_array($tenant->status, ['pending', 'active'], true))
                                <form method="POST" action="{{ route('admin.tenants.reject', $tenant) }}" style="display:inline">
                                    @csrf
                                    <button type="submit" class="btn sm">{{ $tenant->status === 'active' ? __('Block') : __('Reject') }}</button>
                                </form>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="8" class="empty">{{ __('No companies yet.') }}</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>

    {{ $tenants->links('partials.pagination') }}
@endsection

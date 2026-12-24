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
        <a href="{{ route('admin.tenants.index', ['status' => 'requests']) }}" class="{{ $status === 'requests' ? 'on' : '' }}">{{ __('Selling and service requests') }} ({{ $requests }})</a>
        @foreach (\App\Http\Controllers\Admin\TenantController::STATUSES as $s)
            <a href="{{ route('admin.tenants.index', ['status' => $s]) }}" class="{{ $status === $s ? 'on' : '' }}">{{ __('company.'.$s) }} ({{ $counts[$s] ?? 0 }})</a>
        @endforeach
    </div>

    <div class="tbl">
        <table>
            <thead>
                <tr>
                    <th>{{ __('Company') }}</th>
                    <th>{{ __('INN (STIR)') }}</th>
                    <th>{{ __('Owner') }}</th>
                    <th>{{ __('Users') }}</th>
                    <th>{{ __('Status') }}</th>
                    <th>{{ __('Sells / Service') }}</th>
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
                        <td>{{ $tenant->company->tax_id ?? '—' }}</td>
                        <td class="muted">{{ $owner?->name }}<div class="small">{{ $owner?->email }}</div></td>
                        <td>{{ $tenant->users_count }}</td>
                        <td>@include('partials.status-badge', ['status' => $tenant->status])</td>
                        <td style="min-width:220px">
                            @foreach (['sells' => __('We sell'), 'services' => __('We provide service')] as $kind => $label)
                                @continue($tenant->$kind === null)
                                <div class="small" style="margin-bottom:6px">
                                    <b>{{ $label }}</b>:
                                    <span class="badge {{ ['pending' => 'b-amb', 'active' => 'b-grn', 'rejected' => 'b-red'][$tenant->$kind] }}">{{ ['pending' => __('Waiting for approval'), 'active' => __('Approved'), 'rejected' => __('Rejected')][$tenant->$kind] }}</span>
                                    @if ($tenant->$kind === 'rejected' && $tenant->{$kind.'_note'})<span class="muted">· {{ $tenant->{$kind.'_note'} }}</span>@endif
                                    @if ($tenant->$kind === 'pending' && $tenant->status === 'active')
                                        <form method="POST" action="{{ route('admin.tenants.capability.approve', [$tenant, $kind]) }}" style="display:inline">
                                            @csrf
                                            <button type="submit" class="btn sm p">{{ __('Approve') }}</button>
                                        </form>
                                    @endif
                                    @if (in_array($tenant->$kind, ['pending', 'active'], true))
                                        <form method="POST" action="{{ route('admin.tenants.capability.reject', [$tenant, $kind]) }}" style="display:flex;gap:4px;margin-top:4px">
                                            @csrf
                                            <input name="reason" required maxlength="255" placeholder="{{ __('Reason') }}" aria-label="{{ __('Reason') }}" style="flex:1;min-width:0">
                                            <button type="submit" class="btn sm">{{ $tenant->$kind === 'active' ? __('Take back') : __('Reject') }}</button>
                                        </form>
                                    @endif
                                </div>
                            @endforeach
                        </td>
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
                    <tr><td colspan="9" class="empty">{{ __('No companies yet.') }}</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>

    {{ $tenants->links('partials.pagination') }}
@endsection

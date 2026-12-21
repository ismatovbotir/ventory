{{-- Repair requests table. Params: requests (paginator), showClient (center view: chain name instead of center). --}}
<div class="tbl">
    <table>
        <thead>
            <tr>
                <th>№</th><th>{{ __('Device') }}</th><th>{{ $showClient ? __('Client') : __('Service center') }}</th>
                <th>{{ __('Fault') }}</th><th>{{ __('Status') }}</th><th>{{ __('Created') }}</th><th>{{ __('Updated') }}</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($requests as $sr)
                <tr>
                    <td><a class="b" href="{{ route('service.show', $sr) }}">{{ $sr->code() }}</a></td>
                    <td>{{ $sr->asset->product->name }}<div class="mono small muted">{{ $sr->asset->serial }}</div></td>
                    <td>{{ $showClient ? $sr->holding->name : $sr->link->centerName() }}</td>
                    <td class="small">{{ \Illuminate\Support\Str::limit($sr->fault, 70) }}</td>
                    <td>
                        <span class="badge {{ \App\Models\ServiceRequest::BADGES[$sr->status] }}">{{ $sr->statusLabel() }}</span>
                        @if ($sr->quote_status === 'pending')<span class="badge b-amb">{{ __('Quote waiting') }}</span>@endif
                        @if ($sr->is_warranty)<span class="badge b-blue">{{ __('Warranty') }}</span>@endif
                    </td>
                    <td class="muted">{{ $sr->created_at->format('d.m.Y') }}</td>
                    <td class="muted">{{ $sr->updated_at->format('d.m.Y') }}</td>
                </tr>
            @empty
                <tr><td colspan="7" class="empty">{{ __('No requests.') }}</td></tr>
            @endforelse
        </tbody>
    </table>
</div>
{{ $requests->links('partials.pagination') }}

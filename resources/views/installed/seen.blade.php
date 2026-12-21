{{-- "Last verified" cell: red when not seen for 30+ days (or never since install 30+ days ago). --}}
@php($seen = $asset->lastSeen())
<td class="{{ ! $seen || $seen < now()->subDays(30) ? 'red b' : 'muted' }}">
    @if ($asset->verified_at)
        {{ $asset->verified_at->diffForHumans() }}
    @else
        {{ __('Never') }}
    @endif
</td>

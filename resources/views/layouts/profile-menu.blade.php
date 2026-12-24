{{-- The profile menu (top right): "me and my company". Opens on click, closes on Esc or a click outside.
     Items: [route, label, icon, permission or role key, counter]; one whose route doesn't exist yet is dimmed. --}}
@php
    $user = auth()->user();
    $initials = collect(explode(' ', $user->name))->map(fn ($p) => mb_substr($p, 0, 1))->take(2)->implode('');
    $unread = $user->isSuperAdmin() ? 0 : \App\Models\SupportRequest::unreadFor($user)->count();
    $items = $user->isSuperAdmin() ? [] : array_filter([
        ['company.edit', 'Company profile', 'building', 'owner'],
        ['users.index', 'Users and roles', 'user', 'team.manage'],
        ['settings.index', 'Settings', 'settings', null],
        ['support.index', 'Messages to Ventory', 'mail', null, $unread],
        ['help.index', 'Instructions', 'help', 'owner'],
    ], fn ($i) => empty($i[3]) || (Gate::has($i[3]) ? $user->can($i[3]) : $user->hasRole($i[3])));
    $icons = \App\Support\Icons::all() + \App\Support\UiIcons::all();
@endphp
<div class="pmenu" data-pmenu>
    <button type="button" class="chip pmenu-btn" aria-haspopup="true" aria-expanded="false" aria-controls="pmenu-list">
        <span class="av">{{ mb_strtoupper($initials) }}@if ($unread)<i class="dot" aria-hidden="true"></i>@endif</span>
        <span class="who">
            <span class="b">{{ $user->name }}</span>
            <span class="small muted">{{ $user->role?->label() ?? $user->email }}</span>
        </span>
        <span class="muted small" aria-hidden="true">▾</span>
    </button>
    <div class="pmenu-list" id="pmenu-list" hidden>
        <div class="pmenu-head">
            <div class="b">{{ $user->name }}</div>
            <div class="small muted">{{ $user->email }}</div>
        </div>
        @foreach ($items as $i)
            @if (Route::has($i[0]))
                <a href="{{ route($i[0]) }}" class="{{ request()->routeIs($i[0]) ? 'on' : '' }}">
            @else
                <a class="soon" title="{{ __('Coming soon') }}">
            @endif
                <span class="ic">@if (isset($icons[$i[2]]))<x-icon :name="$i[2]" size="16" />@else{{ $i[2] }}@endif</span>
                {{ __($i[1]) }}
                @if (! empty($i[4]))<span class="cnt">{{ $i[4] }}</span>@endif
            </a>
        @endforeach
        <div class="pmenu-row">
            <span class="ic"><x-icon name="globe" size="16" /></span>
            @include('partials.lang-switch')
        </div>
        <form method="POST" action="{{ route('logout') }}">
            @csrf
            <button type="submit"><span class="ic"><x-icon name="logout" size="16" /></span>{{ __('Logout') }}</button>
        </form>
    </div>
</div>
<script>
    (() => {
        const root = document.currentScript.previousElementSibling, btn = root.querySelector('.pmenu-btn'), list = root.querySelector('.pmenu-list');
        const set = open => { list.hidden = !open; btn.setAttribute('aria-expanded', open); };
        btn.addEventListener('click', () => set(list.hidden));
        document.addEventListener('click', e => { if (!root.contains(e.target)) set(false); });
        document.addEventListener('keydown', e => { if (e.key === 'Escape' && !list.hidden) { set(false); btn.focus(); } });
    })();
</script>

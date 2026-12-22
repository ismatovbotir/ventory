@php
    $user = auth()->user();
    // Messages to the super admin, with the number of unread answers.
    $support = ['support.index', 'Messages to Ventory', '✉', null, [], $user && ! $user->isSuperAdmin() ? \App\Models\SupportRequest::unreadFor($user)->count() : 0];

    if ($user?->isSuperAdmin()) {
        // Super admin navigation (mock: "super" panel).
        $nav = [
            ['sec', 'Platform'],
            ['admin.tenants.index', 'Clients (tenants)', 'building'],
            ['admin.support.index', 'Support requests', '✉', null, [], \App\Models\SupportRequest::where('status', \App\Models\SupportRequest::NEW)->count()],
            ['admin.centers.index', 'Suppliers', 'wrench'],
            ['admin.translations.index', 'Translations', 'globe'],
            ['sec', 'Equipment'],
            ['admin.directories.index', 'Categories', 'box', null, ['type' => 'categories']],
            ['admin.directories.index', 'Brands', 'tag', null, ['type' => 'brands']],
            ['admin.directories.index', 'Units of measure', 'box', null, ['type' => 'units']],
            ['admin.directories.index', 'Consumable sizes', 'tag', null, ['type' => 'labels']],
            ['sec', 'Maintenance'],
            ['admin.maintenance.index', 'Maintenance templates', 'maintenance'],
            ['admin.directories.index', 'Test tools', 'scale', null, ['type' => 'tools']],
            ['sec', 'Locations'],
            ['admin.directories.index', 'Countries', 'globe', null, ['type' => 'countries']],
            ['admin.directories.index', 'Regions', 'map', null, ['type' => 'regions']],
            ['admin.directories.index', 'Cities', 'map-pin', null, ['type' => 'cities']],
        ];
    } elseif ($user && ! $user->hasActiveCompany()) {
        // Company not approved yet: only the profile page.
        $nav = [
            ['sec', 'Setup'],
            ['company.edit', 'Company profile', '▣'],
            $support,
            ['help.index', 'Instructions', 'help', 'owner'],
        ];
    } else {
        // Tenant panel, built from the company's types (a company can have several,
        // e.g. an equipment seller that also repairs). Retail items follow the mock.
        // Items with a route that does not exist yet are shown as "soon".
        $holding = $user?->holding;
        $nav = [['sec', 'Overview'], ['home', 'Dashboard', '◧']];
        // Sales that sellers sent to this company, with the number that wait for an answer.
        $purchases = ['purchases.index', 'Incoming sales', '⇩', 'stock.manage', [], $user ? \App\Models\Sale::boughtBy($user)->where('status', \App\Models\Sale::SENT)->count() : 0];

        $agreements = ['agreements.index', 'Service agreements', '§', 'service.partners', [], $user?->can('service.partners') && $holding ? \App\Models\ServiceAgreement::toDo($holding->id) : 0];

        if ($holding?->hasType('retail')) {
            array_push($nav,
                ['stock.index', 'Devices', '▤'], // under Overview: serial stock, installed base, regions and branches
                ['sec', 'Equipment'],
                ['catalog.index', 'Model catalog', '☰'],
                ['consumables.index', 'Consumables', '◫'],
                ['stock.erp', 'ERP numbers', '#'],
                ['sec', 'Documents'],
                ['price-requests.index', 'Price requests', '⇵', 'purchasing.manage', [], $user ? \App\Models\Offer::where('buyer_holding_id', $holding->id)->where('status', \App\Models\Offer::OFFERED)->count() : 0],
                $purchases,
                ['group', 'Receipts', '⇣', [
                    ['receipts.index', 'Devices', '▤'],
                    ['consumable-receipts.index', 'Consumables', '◫'],
                ]],
                ['corrections.index', 'Corrections', '±'],
                ['handovers.index', 'Handover', '⇆'],
                ['stocktakes.index', 'Inventory count', '☑'],
                ['movements.index', 'Movement log', '⇄'],
                ['sec', 'Operations'],
                ['tickets.index', 'Tickets', '✉'],
                ['service.index', 'Service requests', '⚒'],
                ['maintenance.index', 'Maintenance', '✓'],
                ['parts.index', 'Spare part replacements', '⛭'],
                ['labels.index', 'Labels', '▦'],
                ['sec', 'B2B'],
                ['companies.index', 'Companies', 'building'],
                ['centers.index', 'Suppliers', '✚'],
                $agreements,
                ['market.index', 'Marketplace', '🛒'],
            );
        }

        if ($holding?->hasType('supplier')) {
            // Supplier (service center and seller in one): repairs and maintenance for its clients, and what it sells them.
            array_push($nav,
                ['sec', 'Service'],
                ['repairs.index', 'Repair requests', 'wrench'],
                ['maintenance.index', 'Maintenance', 'maintenance'],
                $agreements,
                ['sec', 'Sales'],
                ['offers.index', 'Offers', '✎', 'offers.manage', [], \App\Models\Offer::where('holding_id', $holding->id)->where('status', \App\Models\Offer::REQUESTED)->count()],
                ['sales.index', 'Sales documents', '⇧', 'sales.manage', [], \App\Models\Sale::soldBy($user)->where('status', \App\Models\Sale::REJECTED)->count()],
                ['tenders.index', 'Tenders', 'tag'],
                // What it sells: a chain's Model catalog page, shown as a product list (class and package codes).
                ['catalog.index', $holding->hasType('retail') ? 'Model catalog' : 'Products', 'box'],
                ['consumables.index', 'Consumables', '◫'],
            );
        }

        if (! $holding?->hasType('retail')) {
            array_push($nav, ['sec', 'B2B'], ['companies.index', 'Companies', 'building']);
        }

        $nav[] = ['sec', 'Setup'];
        $nav[] = ['company.edit', 'Company profile', '▣'];

        if ($holding?->hasType('retail')) {
            array_push($nav,
                ['mtemplates.index', 'Maintenance templates', '☷'],
                ['locations.index', 'Locations', '▣'],
            );
        }

        if ($holding?->hasType('supplier')) {
            array_push($nav,
                ['mtemplates.index', 'Maintenance templates', '☷'],
                ['coverage.index', 'Service area and models', 'map'],
            );
        }

        if ($holding?->hasType('retail')) {
            $nav[] = ['employees.index', 'Employees', '♟', 'employees.manage'];
        }

        array_push($nav,
            ['users.index', 'Users and roles', '☺', 'team.manage'],
            ['settings.index', 'Settings', '⚙'],
            $support,
            ['help.index', 'Instructions', 'help', 'owner'],
        );

        // A page shared by two types appears once, in its first section.
        $seen = [];
        $nav = array_values(array_filter($nav, function ($item) use (&$seen) {
            if ($item[0] === 'sec') {
                return true;
            }

            return ! in_array($item[0], $seen, true) && ($seen[] = $item[0]);
        }));
        // Drop section titles left empty by that.
        $nav = array_values(array_filter($nav, fn ($item, $i) => $item[0] !== 'sec' || (isset($nav[$i + 1]) && $nav[$i + 1][0] !== 'sec'), ARRAY_FILTER_USE_BOTH));
    }

    // A 4th value limits an item to a permission (config/ventory.php → permissions) or a role key.
    // A 5th value holds route parameters, a 6th a counter shown when it is not zero.
    // The 3rd value is a name from the inventory icon set (App\Support\Icons) or a text glyph.
    $icons = \App\Support\Icons::all();
    $allowed = fn ($item) => empty($item[3]) || (Gate::has($item[3]) ? $user?->can($item[3]) : $user?->hasRole($item[3]));
    $isActive = fn ($item) => request()->routeIs($item[0])
        && collect($item[4] ?? [])->every(fn ($v, $k) => request()->route($k) === $v);

    // Menu tree: sections ('sec') → items or groups (['group', label, icon, [items]]).
    $menu = [];
    foreach ($nav as $item) {
        if ($item[0] === 'sec') {
            $menu[] = ['label' => $item[1], 'active' => false, 'entries' => []];

            continue;
        }
        if ($item[0] === 'group') {
            $items = array_values(array_filter($item[3], $allowed));
            $entry = $items ? ['label' => $item[1], 'icon' => $item[2], 'items' => $items, 'active' => collect($items)->contains($isActive)] : null;
        } else {
            $entry = $allowed($item) ? $item : null;
        }
        if ($entry) {
            $last = array_key_last($menu);
            $menu[$last]['entries'][] = $entry;
            $menu[$last]['active'] = $menu[$last]['active'] || ($entry['active'] ?? (isset($entry[0]) && $isActive($entry)));
        }
    }
    $menu = array_filter($menu, fn ($section) => $section['entries']);
@endphp
{{-- Sections and groups fold (native <details>); closed ones are remembered in this browser.
     The one with the current page always opens. --}}
<nav class="side">
    @foreach ($menu as $section)
        @if ($section['label'])
            <details class="fold" data-fold="{{ $section['label'] }}" {{ $section['active'] ? 'data-current' : '' }} open>
                <summary class="sec">{{ __($section['label']) }}</summary>
        @endif
        @foreach ($section['entries'] as $entry)
            @if (isset($entry['items']))
                <details class="fold" data-fold="{{ $section['label'].'/'.$entry['label'] }}" {{ $entry['active'] ? 'data-current' : '' }} open>
                    <summary class="grp"><span class="ic">{{ $entry['icon'] }}</span>{{ __($entry['label']) }}</summary>
                    @foreach ($entry['items'] as $item)@include('layouts.sidebar-item', ['sub' => true])@endforeach
                </details>
            @else
                @include('layouts.sidebar-item', ['item' => $entry, 'sub' => false])
            @endif
        @endforeach
        @if ($section['label'])</details>@endif
    @endforeach
    <script>
        // Runs before the menu is painted, so closed sections don't flash open.
        (() => {
            const key = 'ventory.menu.closed', read = () => { try { return JSON.parse(localStorage.getItem(key)) || []; } catch { return []; } };
            const closed = read();
            document.querySelectorAll('.side details[data-fold]').forEach(d => {
                if (closed.includes(d.dataset.fold) && !('current' in d.dataset)) d.open = false;
                d.querySelector('summary').addEventListener('click', () => {
                    const rest = read().filter(k => k !== d.dataset.fold); // d.open is still the old state here
                    try { localStorage.setItem(key, JSON.stringify(d.open ? [...rest, d.dataset.fold] : rest)); } catch {}
                });
            });
        })();
    </script>

    <div class="sec"></div>
    <form method="POST" action="{{ route('logout') }}">
        @csrf
        <button type="submit" class="logout"><span class="ic">⎋</span>{{ __('Logout') }}</button>
    </form>
</nav>

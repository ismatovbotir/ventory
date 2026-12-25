@php
    $user = auth()->user();
    // Messages to the super admin, with the number of unread answers.
    $support = ['support.index', 'Messages to Ventory', 'mail', null, [], $user && ! $user->isSuperAdmin() ? \App\Models\SupportRequest::unreadFor($user)->count() : 0];

    if ($user?->isSuperAdmin()) {
        // Super admin navigation (mock: "super" panel).
        $nav = [
            ['sec', 'Platform'],
            // Counter: companies waiting for review, and requests to sell or give service.
            ['admin.tenants.index', 'Clients (tenants)', 'building', null, [], \App\Models\Holding::where('status', \App\Models\Holding::PENDING)->count() + \App\Services\Capabilities::waiting()],
            ['admin.support.index', 'Support requests', 'mail', null, [], \App\Models\SupportRequest::where('status', \App\Models\SupportRequest::NEW)->count()],
            ['admin.centers.index', 'Suppliers', 'wrench'],
            ['admin.market.index', 'Marketplace', 'cart'],
            ['admin.translations.index', 'Translations', 'globe'],
            ['sec', 'Public site'],
            ['admin.articles.index', 'Articles', 'file-text'],
            ['admin.site.index', 'Contacts and messages', 'send', null, [], \App\Models\ContactMessage::whereNull('handled_at')->count()],
            ['admin.seo.edit', 'SEO settings', 'search'],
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
            ['company.edit', 'Company profile', 'building'],
            $support,
            ['help.index', 'Instructions', 'help', 'owner'],
        ];
    } else {
        // Company panel: the same menu for every company (one kind of company, decided 2026-12-22);
        // only a user's role hides items. Items with a route that does not exist yet are shown as "soon".
        $holding = $user?->holding;
        $nav = [['sec', 'Overview'], ['home', 'Dashboard', 'dashboard']];
        // Sales that sellers sent to this company, with the number that wait for an answer.
        $purchases = ['purchases.index', 'Incoming sales', 'download', 'purchases.accept', [], $user ? \App\Models\Sale::boughtBy($user)->where('status', \App\Models\Sale::SENT)->count() : 0];

        $agreements = ['agreements.index', 'Service agreements', 'contract', 'service.partners', [], $user?->can('service.partners') && $holding ? \App\Models\ServiceAgreement::toDo($holding->id) : 0];

        // One kind of company (decided 2026-12-22), one menu grouped by job (decided 2026-12-23): Structure, Catalog,
        // Inventory (documents), Service (own equipment), Purchasing (buying), Sales and service (for other companies), Partners.
        if ($holding) {
            array_push($nav,
                ['stock.index', 'Devices', 'devices'], // under Overview: serial stock, installed base, regions and branches
                ['sec', 'Structure'],
                ['locations.index', 'Locations', 'map-pin'],
                ['employees.index', 'Employees', 'users', 'employees.manage'],
                ['sec', 'Catalog'],
                ['catalog.index', 'Model catalog', 'list'],
                ['consumables.index', 'Consumables', 'paper-roll'],
                ['stock.erp', 'ERP numbers', 'hash'],
                ['sec', 'Inventory'],
                ['group', 'Receipts', 'download', [
                    ['receipts.index', 'Devices', 'devices'],
                    ['consumable-receipts.index', 'Consumables', 'paper-roll'],
                ]],
                ['corrections.index', 'Corrections', 'adjust'],
                ['handovers.index', 'Handover', 'handover'],
                ['stocktakes.index', 'Inventory count', 'checklist'],
                ['movements.index', 'Movement log', 'history'],
                ['depreciation.index', 'Depreciation', 'stock'],
                ['labels.index', 'Labels', 'qr-code'],
                ['sec', 'Service'],
                ['tickets.index', 'Tickets', 'ticket'],
                ['service.index', 'Service requests', 'wrench'],
                ['maintenance.index', 'Maintenance', 'maintenance'],
                ['mtemplates.index', 'Maintenance templates', 'file-text'],
                ['parts.index', 'Spare part replacements', 'spare-part'],
                ['sec', 'Purchasing'],
                ['tenders.index', 'Tenders', 'tender', 'purchasing.manage', [], $user ? \App\Models\Offer::where('buyer_holding_id', $holding->id)->where('status', \App\Models\Offer::OFFERED)->count() : 0],
                $purchases,
                ['centers.index', 'Suppliers', 'truck'],
                $agreements,
                ['sec', 'Sales and service'],
                ['offers.index', 'Offers', 'send', 'offers.manage', [], \App\Models\Offer::where('holding_id', $holding->id)->where('status', \App\Models\Offer::REQUESTED)->count()],
                ['sales.index', 'Sales documents', 'upload', 'sales.manage', [], \App\Models\Sale::soldBy($user)->where('status', \App\Models\Sale::REJECTED)->count()],
                ['repairs.index', 'Repair requests', 'wrench'],
                ['coverage.index', 'Service area and models', 'map'],
                ['sec', 'Partners'],
                ['companies.index', 'Companies', 'building'],
                ['market.index', 'Marketplace', 'cart'],
            );
        }

        // Company profile, users, settings, messages to Ventory and instructions are in the profile menu (top right).
        // A page listed twice appears once, in its first section.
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
    $icons = \App\Support\Icons::all() + \App\Support\UiIcons::all();
    $allowed = fn ($item) => empty($item[3]) || (Gate::has($item[3]) ? $user?->can($item[3]) : $user?->hasRole($item[3]));
    $exact = fn ($item) => request()->routeIs($item[0])
        && collect($item[4] ?? [])->every(fn ($v, $k) => request()->route($k) === $v);
    // The current page: the item of this route, or on a page without its own item (a document, a form)
    // the first item of the same module ("receipts.show" lights up "receipts.index").
    $flat = collect($nav)->flatMap(fn ($i) => $i[0] === 'group' ? $i[3] : ($i[0] === 'sec' ? [] : [$i]));
    $module = fn (?string $route) => $route && str_contains($route, '.') ? substr($route, 0, strrpos($route, '.')) : $route;
    // Pages that belong to another module's item than their route name says.
    $current = ['stock.create' => 'receipts.index'][request()->route()?->getName()] ?? request()->route()?->getName();
    $here = $flat->first($exact) ?? $flat->first(fn ($i) => $module($i[0]) === $module($current) && empty($i[4]));
    $isActive = fn ($item) => $here && $item[0] === $here[0] && ($item[4] ?? []) === ($here[4] ?? []);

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
    // Breadcrumbs (layouts/app): section › group › page.
    $crumbs = [];
    foreach ($menu as $section) {
        foreach ($section['entries'] as $entry) {
            $found = isset($entry['items']) ? collect($entry['items'])->first($isActive) : ($isActive($entry) ? $entry : null);
            if ($found) {
                $crumbs = array_values(array_filter([$section['label'] ? [__($section['label']), null] : null, isset($entry['items']) ? [__($entry['label']), null] : null,
                    [__($found[1]), Route::has($found[0]) ? route($found[0], $found[4] ?? []) : null]]));
            }
        }
    }
    app()->instance('ventory.crumbs', $crumbs);
@endphp
{{-- Every section is open and the menu scrolls by itself (decided 2026-12-24). A section or group can be folded
     (native <details>); the browser remembers which ones, and the one with the current page is always open. --}}
<nav class="side" aria-label="{{ __('Menu') }}">
    @foreach ($menu as $section)
        @if ($section['label'])
            <details class="fold" data-fold="{{ $section['label'] }}" {{ $section['active'] ? 'data-current' : '' }} open>
                <summary class="sec">{{ __($section['label']) }}</summary>
        @endif
        @foreach ($section['entries'] as $entry)
            @if (isset($entry['items']))
                <details class="fold" data-fold="{{ $section['label'].'/'.$entry['label'] }}" {{ $entry['active'] ? 'data-current' : '' }} open>
                    <summary class="grp"><span class="ic">@if (isset($icons[$entry['icon']]))<x-icon :name="$entry['icon']" size="16" />@else{{ $entry['icon'] }}@endif</span>{{ __($entry['label']) }}</summary>
                    @foreach ($entry['items'] as $item)@include('layouts.sidebar-item', ['sub' => true])@endforeach
                </details>
            @else
                @include('layouts.sidebar-item', ['item' => $entry, 'sub' => false])
            @endif
        @endforeach
        @if ($section['label'])</details>@endif
    @endforeach
    <script>
        // Folded sections are remembered in this browser; the one with the current page stays open.
        (() => {
            const key = 'ventory.nav.folded', read = () => { try { return JSON.parse(localStorage.getItem(key)) || []; } catch { return []; } };
            const folded = read();
            document.querySelectorAll('.side details[data-fold]').forEach(d => {
                if (folded.includes(d.dataset.fold) && !d.hasAttribute('data-current')) d.open = false;
                d.addEventListener('toggle', () => {
                    const now = read().filter(f => f !== d.dataset.fold);
                    if (!d.open) now.push(d.dataset.fold);
                    try { localStorage.setItem(key, JSON.stringify(now)); } catch {}
                });
            });
            document.querySelector('.side a.on')?.scrollIntoView({block: 'nearest'});
        })();
    </script>
</nav>

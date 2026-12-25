# CLAUDE.md — Ventory (Laravel app)

Instructions for Claude Code (and any developer) working in this repository from VS Code.

## What Ventory is
Multi-tenant SaaS for **equipment inventory**, launching in Uzbekistan. POS equipment (cash registers, scanners, scales, label printers) is the starting market, and retail chains are the main customers. But the product must work for **any equipment** (IT, office, etc.).
- Keep models, categories, tables and UI text general: "device", "equipment", "model", "category". Don't use POS-only names such as `cash_register_id`.

## Product docs (read before building a module)
They live outside this repo, in `/Users/botirismatov/project/claude/ventory/`:
- `CLAUDE.md`: full v1/v2 scope.
- `laravel/00…12-*.md`: step-by-step build prompts, one per module, in order. `README.md` explains the order.
- `docs/decisions/`: decisions already made, such as: Claude is the AI provider, used only by the super admin with a $100/month budget; spare parts are tracked by serial number in their own warehouse; the thermal head km counter; the v2 marketplace has suppliers only.
- `mockup/ventory-admin-mock.html`: clickable mock, **the UI reference for every screen**. Open it in a browser. It covers the tenant admin, service center portal, super admin, Telegram bot and signup.

## Working rules
- **Before starting a new module, ask clarifying questions first, then build.** Each build prompt lists its open questions.
- Record each significant decision as a new file in `../claude/ventory/docs/decisions/`.
- Stay within v1 scope unless a change is agreed.
- Every new feature gets feature tests. Run `php artisan test` before you finish.
- Format PHP with `./vendor/bin/pint` (dirty files only).

## Stack
- **Migrations:** we are in development, so edit the original `create_*` migration instead of adding `add_*` ones, then rebuild the dev database.
- Laravel **13**, PHP **8.3+**, Blade, Vite + Tailwind 4 (`npm run dev` / `npm run build`).
- `laravel/ui` handles auth (login, register, password reset, verify).
- Livewire 4 is installed but not used yet.
- SQLite in development (`database/database.sqlite`).
- Time zone: `Asia/Tashkent`, also in the database. Don't use SQL's own clock (`CURRENT_TIMESTAMP`, `useCurrent()`): it is UTC in SQLite.
- Primary keys: **ULIDs** on every entity table (`users`, `holdings`, `companies`, `locations`, `assets`…; time-ordered, so indexes stay compact), integer ids on lookup tables (`roles`, `countries`, `regions`, `cities`, `categories`, `brands`). Use `$table->ulid('id')->primary()`, `foreignUlid()` and `use HasUlids` on the model. New entity tables use ULIDs too.
- Start everything at once with `composer dev` (server, queue, logs, vite).

## UI / design
- **Look: light and compact** (decided 2026-12-24, `docs/decisions/2026-12-24-enterprise-ui.md`; it moves on from the mock): 13.5px text, small corners, dense tables with a fixed header row, one line-icon set, teal accent. Keep it: no text symbols (＋ ✕ ←) as icons, no loose paddings.
- **Icons:** inventory icons (categories, exported for the bot) are `App\Support\Icons`; interface icons (menu, buttons, messages) are `App\Support\UiIcons`. `<x-icon name>` finds both. A button's icon is `<x-icon name="plus" size="15" />` before its text.
- **App shell** (`layouts/app`): the top bar has the search box (`SearchController`, `/search`: a document number like RC-000012 opens the document, a serial or number opens the device, other text lists devices, models, consumables, locations, employees; while typing it offers the menu pages; `/` or Ctrl+K focuses it). Above each page are **breadcrumbs** built from the menu (section › group › page). A page without its own menu item lights up the first item of its module (`receipts.show` → `receipts.index`); exceptions are listed in `layouts/sidebar` (`stock.create` → Receipts).
- **Feedback:** `session('status')` is a toast that leaves by itself; `session('error')` stays on the page. Every form with `@method('DELETE')` asks first in the layout's confirm dialog; mark any other risky form with `data-confirm="question"` (`resources/js/app.js`).
- **Documents:** the action row of a long form is `<div class="savebar">` (stays at the bottom of the window); a document page shows where it stands with `<x-doc-steps :steps :current :end>`.
- **Lists:** a page's main `.tbl` (direct child of the page) scrolls inside the window with its header fixed; `table.nw` keeps rows on one line; numbers use `.num`.
- **Dashboard** (`HomeController::todo()`): "Needs attention" lines `[tone, count, text, link]`, shown only to a role that may act and only when not zero. Add a new waiting thing there, with its link.
- **Design code** (the rules every new or changed screen follows; values are CSS variables in `:root` of `resources/css/app.css`, change them there, never hard-code a new colour or size in a view):
  - **Colours:** page `--bg` #f4f5f7, surfaces `--card` #fff, borders `--line` #dfe3e8 (controls #cfd5dd, table rows #eceff3), text `--text` #1c2430, secondary text `--muted` #667085, labels and menu text #344054. One accent: teal `--acc` #0f6f67 with its tint `--acc2` #ccfbf1 (selected item #e6f6f3). Status pairs (text on tint): `--grn`/`--grnbg` done or OK, `--amb`/`--ambbg` waiting or draft, `--red`/`--redbg` problem or rejected, `--blue`/`--bluebg` information or in stock, `--gry`/`--grybg` neutral or closed. A colour always means the same thing; never use colour alone, the text says it too.
  - **Type:** Inter, 13.5px/1.45 body. `h1` 20px bold (one per page, in `.ph`), `h3` 14px bold (card titles), table headers 11px uppercase, form labels 12.5px semibold, hints and notes 12px `.small.muted`, codes and serials `.mono`. Numbers in tables are tabular; amounts and counts right-aligned (`.num`), thousands separated by a space (`number_format($n, 0, '.', ' ')`).
  - **Shape and space:** cards and tables radius `--r` 8px, buttons and fields `--rc` 6px, badges 5px, modals 10px. Card padding 16px, grid gap 12px, page padding 14px 24px, top bar `--top` 52px, sidebar 236px. Fields are ~32px high, table cells 7px 12px. No shadows on cards; shadows only on things that float (modals, menus, toasts, the save bar).
  - **Page anatomy, top to bottom:** breadcrumbs (automatic) → `.ph` with `h1`, a one-line `.sub` and the actions on the right (one primary `.btn.p`, at the far right; the rest plain `.btn`) → optional `.kpi` number cards that link to filtered lists → `.tabs` → `.filters` → the content (`.tbl` list or `.card`s) → pagination.
  - **Buttons:** one primary action per page or modal; verbs for labels ("Post", "Send to the client", not "OK"); an icon before the text (`<x-icon name="plus" size="15" />`), never a text symbol; destructive ones are plain buttons that open the confirm dialog (`.btn.p.danger` only inside it); `.btn.sm` in table rows.
  - **Tables:** the header says what the column is, never an action; the first column is the record's name or number as a link to its page; the status is a `.badge`; a second line under a value is `.small.muted`; row actions sit in the last column, right-aligned (`.row-acts`); empty lists use `<td colspan class="empty">` with a sentence that says what to do next.
  - **Forms:** labels above fields, hints below (`.hint`), errors under the field (`.err-text`, `.is-invalid`); optional fields say so; group related fields in a `.card` with an `h3`; date fields default to today; long documents end with `.savebar`.
  - **Statuses and steps:** every document shows its status as a badge next to the title and as `<x-doc-steps>` under the header; a list of things to do carries a counter (menu `.cnt`, dashboard `.todo`).
  - **Words:** short and plain; the same thing has the same name on every screen and in the guide; messages say what happened and what to do next.
  - **Don't:** new colours or font sizes, emoji or text symbols as icons, `max-width` on a page, inline `style` for anything a class already does, a second primary button, native `alert()`/`confirm()`.
- The design system started from the mock and lives in `resources/css/app.css`.
  - Classes: `.card`, `.btn` / `.btn.p` (primary) / `.btn.sm`, `.tbl` + `table`, `.badge b-grn|b-amb|b-red|b-blue|b-gry|b-acc`, `.grid g2..g5`, `.kpi`, `.ph` (page header), `.filters`, `.fld` (form field), `.tabs`, `.modal`, `.drawer`, `.empty`.
  - Reuse these classes and copy the matching markup from the mock rather than inventing new styles.
  - Modals: `<div class="ov" id="x" data-modal hidden>` > `.modal` > `.mh` / `.mb` / `.mf`, opened by `data-open-modal="x"`, closed by `data-close-modal`, a click outside or Esc (`resources/js/app.js`).
  - Add and edit share one modal (see the model catalog). `data-close-href` returns to the list after `?edit=`. Tailwind utilities are available for small tweaks.
  - **Every page is full width**: never put a `max-width` on a page's card, form or wrapper (`LayoutTest` checks it). In a full-width form wrap the fields in `.fields`: as many columns as fit. Modals keep their width.
  - **List pages** follow the Model catalog: the list is full width, the "Add …" button sits in the page header, and add/edit is a modal. Use `<x-form-modal id=… :title :action :editing :back :delete>` (`resources/views/components/form-modal.blade.php`); edit with `?edit=<id>`.
- Layouts:
  - `layouts/app.blade.php`: top bar, sidebar and `@yield('content')`, for signed-in pages.
  - `layouts/guest.blade.php`: centred card, for auth pages and the welcome page.
- Sidebar: `resources/views/layouts/sidebar.blade.php` holds the menu, **grouped by job** (decided 2026-12-23, `docs/decisions/2026-12-23-menu-by-job-and-two-roles.md`): Overview (Dashboard, Devices), Structure (Locations, Employees), Catalog (Model catalog, Consumables, ERP numbers), Inventory (Receipts, Corrections, Handover, Inventory count, Movement log, Labels), Service (Tickets, Service requests, Maintenance, Maintenance templates, Spare part replacements), Purchasing (Tenders, Incoming sales, Suppliers, Service agreements), Sales and service (Offers, Sales documents, Repair requests, Service area and models), Partners (Companies, Marketplace). The sidebar has only work: **Company profile, Users and roles, Settings, Messages to Ventory, Instructions, language and Logout are in the profile menu** (top right, `layouts/profile-menu.blade.php`, opens on click; decided 2026-12-22). A company not approved yet still has its short sidebar. A group (`['group', label, icon, [items]]`) shows a heading with indented items (Receipts → Devices, Consumables). Every section and group is open and the menu scrolls by itself (decided 2026-12-24); one can be folded (native `<details>`), the browser remembers which, and the one with the current page is always open. One link is `layouts/sidebar-item.blade.php`.
  - Each item names a route (e.g. `stock.index`). It shows dimmed until that route exists, so **name your module's routes to match**.
- Country, region and city: `@include('partials.place-fields', ['value' => $record])` (needs `$regions` with country and cities). Regions follow the country; the city is disabled until a region is chosen and lists only that region's cities. It also has the optional free-text `district` (street and building go there too). The **address is never typed**: `App\Support\Address::compose()` builds it from country, region, city and district when the form is saved; the form shows it disabled. Used by Locations and the company profile (copied to the central warehouse on approval).
- Form fields: `@include('partials.field', ['name' => ..., 'label' => __('...'), 'type' => ...])`.

## Languages (important)
- Supported languages: `uz`, `en`, `ru`, `kk` (Kazakh), `tg` (Tajik). They are defined in `App\Http\Middleware\SetLocale::LOCALES`.
- Each user has their own language (`users.locale`, default **uz**). Signed-in users pick any of the 5 in the top bar (saved to their account); admins set it for team members on `/users`. Guest pages show only **UZ / EN / RU** (`SetLocale::VISIBLE`). All 5 **must always be complete**.
- Translations are JSON files in `lang/{code}.json`, keyed by the English text, e.g. `{{ __('Serial stock') }}`.
- **Every new UI string must be added to all 5 files.** `tests/Feature/LanguagesTest.php` fails if any file is missing a key.
- For DB values, use dotted keys such as `status.new` and `move.transfer`.
- Database name columns follow the same idea: `uz`, `ru`, `en` (see `roles`, `regions`, `products`). Use `Role::label()` for the current-language pattern.
- Have a native speaker check Kazakh and Tajik texts.
- The super admin can edit every interface text in all 5 languages at `/admin/translations`. Edits are stored in `translations` and override the JSON files (`App\Support\TranslationLoader` + `TranslationOverrides`, cached); "Back to the original" removes them. Placeholders (`:count`) must stay. The JSON files stay the source: add new keys there as before.

## Roles, signup and approval
- **One kind of company** (decided 2026-12-22, `docs/decisions/2026-12-22-one-kind-of-company.md`): two kinds of account, the super admin and a company. Every company manages its equipment and may also sell, answer tenders, take repairs and sign service agreements. In code `retail` (buying side) and `supplier` (selling side) stay as names: `Holding::hasType()` is true for both, `keepsStock()` is always true, `holdings.types` is not used for decisions. Older notes below that separate retail chains and suppliers describe the two sides of one company.
- **Selling and service need approval** (decided 2026-12-24, `docs/decisions/2026-12-24-sell-and-service-approval.md`): on Company profile → What we do for other companies the owner ticks **We sell** / **We provide service**; each is a request (`holdings.sells` / `holdings.services`: null, `pending`, `active`, `rejected` + `*_note`) the super admin approves on `/admin/tenants` (tab "Selling and service requests"). All rules in `App\Services\Capabilities`. Check `Holding::sells()` (Marketplace, offers, sale documents, seller-only codes), `services()` (found by coverage, repairs, service agreements, outsourced maintenance), `supplies()` (either: connections, ratings), never `hasType('supplier')` for these. The menu is the same; unapproved pages show `company/ask-note`. In tests `User::factory()` companies are approved for both; use `notApprovedToSupply()` for the other case.
- Roles live in `roles` with a `key` (`config/ventory.php` → `roles`): `super_admin`, `owner`, and the company roles `admin`, `regional` (regional manager, linked to regions via `region_user`), `warehouse`, `branch` (branch staff, linked to branches via `branch_user`), `technician`, `purchaser` (tenders, Incoming sales, catalog), `sales` (Sales manager: offers, sale documents, service area, catalog), `viewer`. Check roles by key (`$user->hasRole(Role::OWNER, Role::ADMIN)`, `isSuperAdmin()`), never by id.
- **Permissions:** `config/ventory.php` → `permissions` maps abilities to roles (`team.manage`, `branches.manage`, `stock.manage`, `service.manage`…). They are registered as gates in `AppServiceProvider`: use `can:stock.manage` on routes, `@can` in Blade, `$user->can()` in code. The owner may do everything in their company. Add a new ability there rather than checking role keys in controllers.
- **Super admin** is created by `php artisan db:seed` from `.env` (`SUPER_ADMIN_NAME`, `SUPER_ADMIN_EMAIL`, `SUPER_ADMIN_PASSWORD`). It has no tenant (`users.holding_id` is null) and nobody can sign up as one.
- **Signup** (`/register`): name, email, password and the **language** (any of the 5, default the page's; saved to `users.locale`; choosing one switches the page and keeps name and email, never passwords). No company type: every holding gets both sides (`types` = retail, supplier). Signup creates the tenant (`holdings`, status `draft`) and its owner.
- **Company status** (`holdings.status`): `draft` → `pending` (owner sent the profile on `/company`) → `active` (super admin approved) or `rejected` (owner can fix it and send it again).
- The profile includes the region (required) and city from the system directories. On approval, `Holding::approve()` also creates the company's **central warehouse** there (once; responsible: the owner). No branch is created.
- Until a company is `active`, its users can open only `/company`. The `approved` middleware sends them there. Put every tenant route inside the `approved` group in `routes/web.php`.
- Super admin: `/admin/tenants` lists companies and approves or rejects them. Routes use the `role:super_admin` middleware.
- The owner and admins manage users on `/users` ("Users and roles", `can:team.manage`): give a company role, link branch staff to branches, change roles, deactivate. Nobody can make an owner, change the owner, or deactivate themself.
- **Users are never deleted, only deactivated** (`users.deactivated_at`): documents and history keep their name. Deactivating signs them out everywhere (`EnsureUserActive`, tokens deleted), blocks sign-in (web and API), gives their warehouses to the owner and leaves their branches and open tickets without a responsible person; Activate brings them back. Use `User::active()` wherever a person is chosen.
- **Employees** (`employees`, `/employees`, `employees.manage`): everyone who can be responsible for devices and areas; a login (`user_id`) is optional. `User::saved` keeps each user's employee in step (name, phone, deactivation); never create users with events off without `Employee::syncFrom()`. "Add team member" can give a login to an existing employee. Employees are never deleted, only deactivated. Choose people with `Employee::active()` and `partials/employee-options`.
  - `badge_code` confirms handovers, so treat it as a secret: only on the Employees page and printed badges (`/employees/badges`, QR + Code 128 from `App\Support\Barcode`). Never put it on other pages, in the API or in logs.
- Owner's guide: `/help` ("Instructions"), open to owners before approval too. The text is in `lang/{uz,en,ru,kk,tg}/guide.php`, with the same sections and step counts in every language (`GuideTest`). When you add an owner feature, add it to the guide in all 5 languages, and use the exact screen labels in `<b>`.

## System directories (super admin)
- System-wide lists that only the super admin edits, at `/admin/directories/{type}`, and every tenant uses:
  - **Equipment:** categories and brands.
  - **Locations:** countries, regions and cities.
- They're configured in `App\Support\Directories`: name columns (`uz/ru/en`, or just `name` for brands), parent (subcategory → category, region → country, city → region), extra columns, image upload, icon picker, and the tables that block deleting an entry still in use. Add a new directory there; the controller and view are shared. The side menu has one item per directory, grouped; the page has no tabs.
- Categories are the **master list** for every company: equipment categories, and **consumable categories** (`categories.consumable_type` = one of `Consumable::TYPES`: Labels, Price tags, Receipt paper, Ribbons are seeded; a subcategory takes its parent's type). Use `Category::equipment()` wherever models, parts, coverage or maintenance pick a category, `Category::consumableTree()` for consumables. Two levels: a category and its subcategories (`categories.parent_id`). Each can have an icon from the icon set and an uploaded image. Products link to `brand_id`; the old free-text `mark` column is gone. **Brands are matched to categories** by the super admin (`brand_category`, checkboxes on the brand): a brand is offered only in its ticked categories (a main category covers its subcategories; a main category also offers the brands of its subcategories). In forms use `partials/brand-options` with `Brand::withCategories()` on a `select[data-brand-filter]` next to a `[data-brand-category]` select (`app.js` narrows it), and check `Brand::fits()` on save.
- Uploaded images go to the `public` disk (`storage/app/public/directories/...`). Run `php artisan storage:link` once per machine. SVG uploads are refused because they can carry scripts.
- Use `$model->label()` for the name in the current language (`HasTranslatedName`; brands return `name`).
- `DirectorySeeder` (run by `db:seed`) adds 3 countries (Uzbekistan, Kazakhstan, Tajikistan), their regions (14 + 20 incl. Astana/Almaty/Shymkent + 5) and their main cities (218, the region's centre listed first in `REGIONS`), 4 categories with subcategories and icons, and 25 brands. It's safe to run again.
- Categories have a **Uses consumables** checkbox (`categories.uses_consumables`, a `flags` entry in `Directories`). Only ticked categories are offered as "Fits category" in the consumable form (`Category::forConsumables()`). Printing devices are ticked when first seeded.
- `categories.rate` is the depreciation rate, % per year (optional); see Depreciation.

## Icons
- The inventory icon set is in `App\Support\Icons`: 59 line icons on a 24×24 grid that use the current text colour. Render one with `<x-icon name="scale" size="20" />`.
- `php artisan icons:export` writes them to `public/icons/inventory/*.svg` (for the Telegram bot, a mobile app, documents).
- Add a new icon in the same style (stroke 1.75, round caps, no fill) and run the export again.

## API (mobile app)
- The mobile app is a separate React Native (Expo) project. This app is its backend: a JSON API in `routes/api.php` under `/api/v1`. See `docs/decisions/2026-12-20-mobile-app-react-native.md`.
- Auth: Laravel Sanctum tokens. `POST /api/v1/auth/login` takes `email`, `password` and `device_name` and returns a token; the app sends `Authorization: Bearer <token>`.
- Controllers are in `App\Http\Controllers\Api\V1` and output goes through `App\Http\Resources`. Never return models directly.
- Put tenant endpoints inside the `approved` group; it answers 403 JSON for companies that aren't approved. Every API error is JSON (`bootstrap/app.php`).
- Language comes from the `Accept-Language` header (`SetLocale` is also on the API group).
- Keep the business rules in one place that both web and API controllers call. Don't copy logic between them.
- Never change a released `/api/v1` response in a breaking way; add fields, or start `/api/v2`.
- Every endpoint gets a feature test (see `tests/Feature/ApiTest.php`).

## Multi-tenancy
- One domain for everyone; the company comes from the signed-in user. One user belongs to one company (`users.holding_id`).
- Every model with a `holding_id` must `use BelongsToTenant` (`App\Models\Concerns`): queries see only the user's company (other companies' records are 404), new rows get the company automatically, and saving into another company throws.
- No scope for the super admin, the console, seeders and queued jobs: filter by `holding_id` yourself there. `Tenant::asSystem(fn () => …)` runs code across companies on purpose (seeders, dev login); never around user input.
- Tables without `holding_id` (e.g. rows under a branch) are reached through their tenant-scoped parent.
- Every data module gets tenant-isolation tests like `tests/Feature/TenancyTest.php`.
- **Locations** (`locations` table, `/locations`, decided 2026-12-21): a company's warehouses and branches in one table with `type` = `warehouse` | `branch` (fixed after creation; names are unique per type).
  - `App\Models\Warehouse` and `App\Models\Branch` extend `Location` with a type scope; use them everywhere. Other tables keep `warehouse_id` / `branch_id`, both pointing to `locations`: `->constrained('locations')`, and in validation `Rule::exists('locations', 'id')->where('type', 'warehouse')`.
  - Each company has one central warehouse (`is_central`, `Location::centralFor()`); it can't be deleted. Every branch needs a serving warehouse (`warehouse_id`); the central one is the default.
  - Responsible person: a warehouse has a **user** (`user_id`, default the owner; its tickets go to them); a branch has the **employee** of its main area (`Branch::responsible`, saved by `LocationController::saveResponsible()`), optional.
  - `district` is a free-text level below the city (optional).
  - `LocationController` handles both types in one modal (`?add=branch`, `?edit=<id>`). `/warehouses` redirects there. `/locations/{id}` is the hub of one location: number cards that open the filtered lists (devices, tickets, counts), areas and spots with device counts, devices by model, a warehouse's consumables, waiting handovers. Show a warehouse or branch name anywhere with `<x-place-link :location="…" />`: it links to this page only when the user may open it.
  - Inside a branch: **areas** (`areas`, `Area`: name, `size` m², responsible `employee_id`) and in them **spots** (`spots`, `Spot`: lane, room, desk). A main area (`is_main`) is created with every branch and can't be deleted; a spot without an area goes there. Warehouses have no areas. Managed on the branch's page (`/locations/{id}`, `AreaController`, `branches.manage`); Devices only shows and filters them (`&area=`).
  - Selects offer both together: `@include('partials.area-options')`, value `a:<id>` / `s:<id>`, read with `Area::split()`; `StockService::inside()` resolves area and spot. `data-inside="<branch select id>"` narrows the select to the chosen branch.
- Branch staff see only their branches (enforce per module with `$user->branches`).

## Serial stock and warehouses (module 02)
- Tables:
  - `products`: the company's equipment models ("Model catalog"), with a category and brand.
  - `locations` (warehouses and branches, see Multi-tenancy)
  - `assets`: one row per physical unit, with serial, inventory number, status, place (`warehouse_id` or `branch_id`) and the optional purchase, warranty, supplier and invoice fields.
  - `asset_movements`: append-only history; updating or deleting a row throws.
- Unit statuses (`Asset::STATUSES`): `in_wh`, `faulty`, `installed`, `in_service` (module 05), `written_off`, `returned`. Movement types: `receive`, `transfer`, `issue`, `return` (reason `working`/`faulty`), `writeoff`, `to_supplier`.
- **All changes go through `App\Services\StockService`** (`receive()`, `move()`): it checks which action is allowed from which status (`StockService::ACTIONS`), runs all-or-nothing in a transaction and logs every movement with user and time. Never update `assets.status` or the place directly.
- Receiving is a **receipt document** (`stock_receipts`, `RC-000001` per company; `/stock/receive` → `/receipts`, `/receipts/{id}`, printable).
  - Header: date (default today), warehouse, supplier INN, invoice, warranty, comment.
  - Lines: one row per model in the form (model typed with suggestions, quantity, price, sum). Its devices open in a modal from the **IDs** button: the list is read-only, and one input on top fills serials top to bottom (scan + Enter, or paste a column); click a line to refill it, ✕ clears a serial; the input is disabled when all have one. Inventory numbers are the system ULIDs; ERP numbers are matched later on `/stock/erp`. Each device is still posted as one `lines[]` entry, so saving is unchanged. Several models per document.
  - Each line: model, inventory number (default: the system ULID, which is also the unit's id; an ERP number may be typed over it), optional serial, price.
  - **Status draft → posted** (`stock_receipts.status`). A draft keeps its lines in `stock_receipts.lines` (JSON, no devices yet) and is edited in the same form (`/receipts/{id}/edit`; buttons Check / Save draft / Post). `StockService::saveReceipt()`, `postReceipt()` (creates the devices, all or nothing); `receiveDocument()` = save + post. Posting needs the supplier INN and invoice number; without them a receipt can only be saved as a draft.
  - A posted receipt is **locked**. `unpostReceipt()` ("Return to draft") works only while every device is untouched (still in that warehouse, only its `receive` movement, nothing refers to it); it removes those devices and turns them back into draft lines with the same ids. Any later change is a new document (Correction). Drafts can be deleted; posted receipts can't.
  - The receipts list has a status filter, Edit on drafts, and checkboxes on posted receipts for group label printing (button shows once `labels.index` exists).
  - Units point to the document (`assets.receipt_id`).
- **Correction** documents (`stock_corrections`, `CR-000001`; `/corrections`, menu Corrections, permission `stock.correct` = admin). One **type** per document (`StockCorrection::TYPES`, text `correction.*`), decided 2026-12-21:
  - `opening` ("Opening balance", ввод начальных остатков): the devices a company already has. Same lines as a receipt (one row per model, IDs modal; shared `partials/device-lines` with `$places`) plus a place per row: a warehouse (working / faulty) or a branch (installed, responsible employee). **Load from Excel** (`/corrections/import`, `App\Services\CorrectionImport`, decided 2026-12-25) is its own page in four steps: upload (.xlsx/.csv; columns of `/corrections/template`: model; quantity; serial; inventory_number; place = warehouse or branch name; responsible = employee name; price; faulty; Russian and Uzbek headers are understood, `ALIASES`), match (a model, place or person the file names and Ventory doesn't is answered once per name, or its rows are left out), preview (every row with its problems: repeated or registered serials and inventory numbers, quantity, price), then **Make a draft**. A row is one device, or `quantity` devices of a model without serials (scanned later in the draft). The file's rows and answers live in the session until then; nothing is saved by the upload, rows with errors stay out, and the draft is checked again when posted.
  - `writeoff` ("Write-off", списание): missing devices, scanned, each with a reason.
  - "Fix device data" was dropped: inventory numbers are changed on the device page, ERP numbers on `/stock/erp`; a wrong model/serial is written off and entered again.
  - **Draft → posted** like receipts: `StockService::saveCorrection()`, `postCorrection()` (all or nothing), `unpostCorrection()`, `deleteCorrection()` (drafts only). A draft keeps `stock_corrections.lines` (JSON). Posted lines (`stock_correction_lines`) are immutable and keep `changes`; device history gets a `correction` movement whose comment starts with the document code. "Return to draft" only while untouched: opening = each device has only that movement and nothing refers to it (devices are removed again, same ids); write-off = device still written off (it goes back to its place, kept in `changes`).
- **Inventory count** (`stocktakes`, `IC-000001`; `/stocktakes`, menu Inventory count): one warehouse or branch per count, devices only.
  - All rules are in `App\Services\StocktakeService`: `start()` (one open count per location; writes a `stocktake_items` row for every device registered there), `scan()` (serial, inventory/ERP number, ULID or the QR label link), `see()` (marked by hand), `undo()`, `submit()`, `reopen()`, `finish()`. Status `counting` → `review` → `finished`.
  - Nothing in stock changes before `finish()`: found installed devices are verified, ticked devices from elsewhere are moved here (`StockService::placeByCount()`, movement `count`), the missing ones go into a **draft** write-off correction (`stocktakes.correction_id`). An admin posts it.
  - Results (`StocktakeItem::RESULTS`, text `count.*`) are live while open (`state()`) and fixed when finished; a device moved away during the count is `left`, not missing.
  - **Places in a branch** (optional): scanning the QR code of an area or spot (`placeOf()`), or choosing it, sets where the counter is; the page sends it with every scan (`stocktake_items.area_id/spot_id`), so several people can count at once. Seen at another place = `misplaced`; ticked ones (ticked by default) are relocated at `finish()` (`relocated`, the responsible person stays). Seen in an area: any of its spots is right.
  - Permissions: `stocktake.count` (own locations only), `stocktake.finish` (admin).
- Model catalog: rows have checkboxes, and the buttons on top act on the ticked models (receive opens one line per model; labels come next). Counts link to the filtered serial stock. **Devices** on a line opens a window with the model's devices (`catalog.devices`: ID, serial, "location, spot", responsible person; ticked ones go to Print labels).
- Supplier: only the **Supplier INN** is saved (`supplier_inn`, 9 or 14 digits). The suppliers directory and the hippo.uz lookup wait for the API docs.
- `StockService::renumber()` changes an inventory number later (logged as `renumber`).
- **ERP numbers** (`assets.erp_number`, unique per company when given) sit next to the system inventory number; they don't replace it. Set them on `/stock/erp` ("ERP numbers", `stock.manage`): find a device by serial, inventory number, ULID or ERP number, type the ERP number (scanner friendly). `StockService::setErpNumber()` logs an `erp` movement. `Asset::identifiedBy()` and the Devices search find devices by it.
- Look up a device with `Asset::identifiedBy($code)` (serial, inventory number, ERP number or ULID).
- Serials are trimmed and upper-cased. When given, they are unique per company and model. Inventory numbers are unique per company.
- Stock levels are counted from serials (`StockService::levels()`), never stored.
- Import: `App\Services\StockImport` reads CSV (`,` or `;`) and XLSX (OpenSpout). It checks every row, keeps the preview in the session, and imports only the rows without errors. `/stock/import/template` downloads the column template.
- Branch staff see only units at their branches: `Asset::visibleTo($user)`. Use it in every list, page and count.
- Permissions: viewing is open to every company role; `stock.manage` (receive, move), `catalog.manage`, `warehouses.manage`.

## Depreciation
- Decided 2026-12-25 (`docs/decisions/2026-12-25-depreciation.md`): a **management figure, not accounting**. All rules in `App\Services\Depreciation`.
- Rate, % per year: the model's own (`products.depreciation_rate`, Model catalog form, equipment only) or else its category's, a subcategory falling back to its main category (`categories.rate`, super admin). `rate($asset)`.
- Straight line per device: price × rate ÷ 12 a month, from the month after it was **put into use** (`assets.in_use_from`; the rule of Uzbekistan's NSBU 5), never below zero, stopping the day it was written off or returned to the supplier. `of($asset, $month)` returns null without a price, a put-into-use date or a rate, and for spare parts.
- `in_use_from` is filled by itself at the first install (`Asset::saving`, from `installed_at`) and stays when the device returns to a warehouse. On the device page it is set or corrected with `StockService::setInUse()` (`stock.manage`, movement `in_use`; not in the future, not before the purchase date). A device never installed has none until someone types it.
- **Nothing is stored and no scheduled job runs**: figures are counted when asked. Don't add a column or a cron for it.
- `/depreciation` (Inventory → Depreciation, `depreciation.view` = admin, purchaser): a month's totals by category, by location, per device, "Not counted" with what is missing, `?export=csv`. Uses `Asset::visibleTo()`. The device page shows its rate, depreciated sum and residual value.

## Regions, branches and installed base (module 03)
- **One page, "Devices" (`/stock`, menu: Overview)**: serial stock, installed base and regions/branches were merged on 2026-12-20.
  - The tree on the left (all devices, warehouses, regions → branches, with counts) filters the list.
  - Filters: status, model, search and "not verified for N days".
  - A chosen branch shows its details, areas and spots, plus the consumables issued there. Add and Edit branch open Locations.
  - One bar works on the ticked devices: move (`stock.manage`) and on-site check (`installed.verify`).
  - `/regions` and `/installed` redirect to it (`?place=br:<id>`, `?status=installed&days=N`).
- `/regions` ("Regions and branches"): tree of regions → branches with installed counts; areas and spots are managed on Locations.
- `/installed` ("Installed base"): devices at branches, filters by region/branch/model and "not verified for N days"; bulk on-site check (`stock.verify`, permission `installed.verify`).
- Issue to a branch takes an optional area or spot (default: the main area), and install date (default today), but **no person**: a device gets a responsible person only with a handover (`StockService` refuses `employee_id` in moves and returns from service; only opening balances record one). `relocate` changes the spot inside the same branch. Branch → branch goes through a warehouse (return, then issue).
- Who sees what: `App\Support\Visibility` (branch staff: their branches; regional managers: their regions). Use the `visibleTo($user)` scopes on `Asset`, `Branch`, `Warehouse`; `StockService` refuses actions outside the user's reach.
- Places (company profile, warehouses, branches) take an optional **Yandex Maps link** (`map_url`) instead of typed coordinates; `App\Support\MapLink` checks it is a yandex.<tld>/maps link and reads coordinates from `pt=`/`ll=` into `location` when present. Warehouses also have area (m²) and a responsible person (default: the owner).
- Date fields on documents default to today.

## Handover
- `/handovers` (`handovers`, `handover_items`, `HO-000001` per company). Types (`Handover::TYPES`, text `handover.*`): `give` (warehouse → person at a branch), `assign` (another person in the same branch), `return` (person → warehouse, each device working or faulty).
- **Badge is a company setting** (`holdings.handover_badge`, Company profile, retail chains, owner only), **off by default**: the person is chosen from the list and `create()` moves the devices at once (`confirmed`). A document keeps the setting it was made with (`handovers.badge`).
- All rules are in `App\Services\HandoverService`. With the badge on: `create()` → `waiting`, `confirm()` with the badge (receiver; for `return` the person giving back) → `confirmed`, or `cancel()` → `cancelled`. Devices move only through `StockService::handOver()` (movements `issue`, `assign`, `return` with the document code).
- Devices of a waiting document are **reserved**: `StockService::assertFree()` refuses every other move. Call it in any new code that moves devices.
- `assign` without a place keeps area and spot. In tests, use the `HandsOver` trait (`handTo()`) to make a person responsible.
- **QR codes of places** (`/locations/{id}/codes`, `App\Support\PlaceCode`): every warehouse, branch, area and spot. A code is the link `/p/{ULID}` (`PlaceController`): the place, its responsible person (warehouse: its user; branch: its main area's person; area: its person; spot: its area's) and the devices there with each one's responsible person, for signed-in users who may see the place (others 404, guests sign in first). Scanners (handover, inventory count, Devices search) take the link or a bare ULID (`PlaceCode::id()`), so older labels still work. Not secret, never a confirmation.
- Permissions: `handovers.manage` (make, cancel), `handovers.confirm` (also branch staff). Confirming is throttled.

## Labels
- **Consumable sizes** are a super admin directory (`/admin/directories/labels`; `label_templates`: name, `type` label/price_tag/receipt, width/height mm, `length_m`, `columns`, `mark`; seeded from `DirectorySeeder::LABEL_SIZES`, `PRICE_TAG_SIZES` and `RECEIPT_SIZES`). The width is the whole row: 80×40 with 4 columns = four 20×40 labels without a gap. Sizes with several columns are not offered for printing device labels.
- `/labels` (`stock.manage`): QR labels for ticked devices (Devices bulk bar), all devices of ticked models (Model catalog) or of ticked posted receipts (Receipts list), or one device (device page). Choose size, roll (one label per page, `@page` = label size) or A4 sheet, and copies; printed with the browser (Save as PDF works). Label: the inventory number (ID) on top across the whole width; below it the QR on the left, and serial, ERP number and model on the right. Company and phone are only on the page the QR opens.
- QR codes are inline SVG from `App\Support\Qr` (bacon/bacon-qr-code). Each device gets a random `assets.label_token` when first printed (`LabelService`); "New QR code" on the device page renews it, and old labels stop working.
- The QR opens `/d/{token}` (public, no login, throttled): the device, the company's phone, and a form (name, phone, message) to report a problem or order consumables. It opens a ticket with `source = qr` for the device's branch, routed like any ticket (serving warehouse). Only for devices installed at a branch.

## Consumables (module 04)
- `/consumables`: a company's consumable items only. Each has a **category** from the master list (`consumable_category_id`, required in the form), which sets its **type** (`Consumable::TYPES`: `label`, `price_tag`, `receipt`, `ribbon`; text `ctype.*`) and a size: labels and price tags have width × height (mm) and pieces per roll; receipt paper and ribbons have width (mm) and length (m) (`sizeLabel()`). The form shows the **Consumable sizes** directory (`label_templates.type`, ribbons included) as drawings, and **only those sizes** are accepted (an item keeps a size it already had); a new size or type is asked for with Write to Ventory. Labels also store `columns`; price tags store the mark between tags (`LabelTemplate::MARKS`: `notch_sides`, `notch_center`, `black_mark` with perforation) and the notch width `mark_mm`. The drawing is `<x-label-view :width :height :type :columns :mark :mark-mm scale|max>`: labels are white on a light yellow liner, price tags are cardboard without a liner, receipt paper (`:length`, m) is a roll standing on its end, thicker when longer, ribbons share one drawing (black roll, paper core) with the size as a caption, all in true proportions with the size on them; also in the list, on the item page and in the super admin's Consumable sizes. Also unit (super admin `units` directory), minimum, **fits category** (`category_id`, subcategories included, empty = any device; `Consumable::fitsModel()`), stock per warehouse, ≈ use per month, low-stock status, and one form to receive / transfer / issue / write off.
- **Codes** on consumables and on Model catalog items (trait `HasItemCodes`: rules and labels; fields in `partials/item-codes`), all optional: `official_name` (for the accountant: the name in invoices; every company type enters its own; shown on receipts and sale documents), `erp_code` (unique per company) and `accounting_code` for everyone; `class_code` (MXIK, 17 digits) and `package_code` **only for suppliers** (`hasType('supplier')`): others don't see them and their input is dropped. Suppliers' models also have **Technical parameters** (`products.description`, free text, same rule), copied into the sale snapshot and shown to the client.
- All changes go through `App\Services\ConsumableService`; `consumable_movements` is append-only and stock is counted from it (`levels()`), never stored.
- **Deliveries are consumable receipts** (`consumable_receipts`, `CN-000001`; `/consumable-receipts`, menu Receipts → Consumables; "Receive consumables" on Consumables opens one with the ticked items). Header like device receipts, lines in `lines` JSON (consumable, quantity, price per unit). Draft → posted with the same rules: posting needs supplier INN and invoice, writes one `receive` movement per line (`consumable_movements.consumable_receipt_id`); a posted one is locked, "Return to draft" only while the warehouse still holds the delivered quantities. `ConsumableService::saveReceipt()/postReceipt()/unpostReceipt()`. The move form no longer receives (transfer, issue, write-off only).
- Issue goes to a branch (counts as used), optionally for an installed device by serial. Low stock: dashboard, list, and a warning after a movement.

## Spare parts (module 10)
- Spare parts are **Model catalog items with type `part`** (`products.type`: `equipment` | `part`; decided 2026-12-20). Their category is the equipment category they fit, subcategories included (`Product::fitsModel()`, `fittingCategories()`). Extra fields: price, warranty months, minimum stock, `resets_counter` (print head).
- Their units are **assets** like any device: received with Receipts, fixed with Corrections, shown on Devices, labelled. A part fitted in a device has status `fitted` and `assets.parent_id` = the device; only replacements change that.
- All replacements go through `App\Services\SparePartService::replace()`. It records a `part_replacements` row (immutable):
  - a unit from a warehouse is fitted in the device, or a part bought separately is named;
  - the removed part goes to a warehouse as `faulty` (keeping its serial; a unit is created if it was never registered), or is written off;
  - cost and warranty default to the part's price and warranty months;
  - parts with `resets_counter` add a reset counter reading;
  - the device and both parts get a `part` movement.
- Pages: `/stock/{asset}/replace` (`parts.replace` permission; linked from a failed maintenance report), `/parts` (search, total cost, warranty ending within 30 days, also on the dashboard).
- Service centers: finishing a repair turns each part into a replacement (`performer_holding_id`, `service_request_id`). With `service_links.parts` (the chain ticks "May use our spare parts"), the center may fit units from the chain's stock, and the removed part goes back to the same warehouse.

## Tickets (internal requests, CRM style)
- `/tickets` (menu: Operations → Tickets): a branch's requests inside the company. Types (`Ticket::TYPES`): `device` (a problem with a device, by serial/inventory/ERP number; branch taken from where it is installed, description required; the page shows the device's details), `consumables` (item + quantity, or just a scanned device: the page shows its ID and the type, and the handler picks an item that fits the device when issuing), `equipment` (model + quantity). Priority low/normal/high. Number `TK-000001` per company.
- Statuses (`Ticket::STATUSES`, text `ticket.*`): `new` → `in_progress` → `waiting` → `done`, or `rejected` (reason required); done/rejected can be reopened. Allowed moves: `TicketService::FLOW`.
- **All changes go through `App\Services\TicketService`**: `open()`, `take()` (take responsibility), `assign()` (only to users with `tickets.manage`), `setStatus()`, `comment()`, and the finishing actions `issueConsumables()` (ConsumableService issue to the branch), `issueDevices()` (StockService issue), `toService()` (creates a service request, ticket waits). Whoever changes a ticket nobody is responsible for takes it.
- **Serving warehouse:** a branch has `warehouse_id` ("Served by warehouse", required, set on Locations); `Branch::servedBy()` falls back to the central warehouse. A new ticket stores that warehouse (`tickets.warehouse_id`, filter on the list) and is assigned to its responsible person (`warehouses.user_id`) if they handle tickets; it stays `new` until they take it.
- History `ticket_events` is append-only (created, taken, assigned, status, comment, issued, service) with user and time.
- Tabs: Open, Mine, Nobody responsible, Closed, All. Branch staff/regional managers see their branches only (`Ticket::visibleTo`). Permissions `tickets.open` (open, comment) and `tickets.manage` (handle).
- `source` = `web` | `qr` | `telegram`; `open()` accepts `$by = null` + holding for QR tickets (contact name/phone). The public QR page comes with the labels module, the bot later.
- Service requests (`/service`) stay the chain ↔ service center process; a device ticket links to one (`tickets.service_request_id`).

## Messages to the super admin
- **Write to Ventory** (top bar, `support/window`) on every company page, before approval too (`company` middleware). `support_requests` (`SR-000001`, one sequence for the platform) with `support_messages`; status `new` → `answered` → `closed`; writing again makes it `new`. Not to be confused with tickets (inside a company).
- All changes go through `App\Services\SupportService`. Company side `/support` (own requests; `support.all` = whole company), super admin `/admin/support`. Menu counters: unread answers / new requests.
- `SendSupportAlert` (queued) tells the super admin in Telegram when `TELEGRAM_BOT_TOKEN` and `TELEGRAM_ADMIN_ID` are set; keep the token out of exceptions and logs.

## Sales between companies
- A **seller** sells to a **client**, both approved companies on Ventory (`sales`, `SL-000001` per seller). `holding_id` = seller, `buyer_holding_id` = client; the model's own scope shows it to the client only once sent. Statuses `draft` → `sent` → `accepted` | `rejected` (reason; corrected and sent again); the seller can take a sent one back.
- All rules are in `App\Services\SaleService`. The seller keeps **no stock**: for a supplier a model is a product (`Holding::keepsStock()` is false: no device counts, receiving, labels or Incoming sales; Model catalog is a product list), and serials are entered in the sale document and required to send. Only retail chains buy and connect to suppliers. Consumables by quantity in the same document.
- The seller (a supplier) picks from `clients()`: only companies with an **active connection** to it (`service_links`: one connection covers repairs, maintenance agreements and sales), checked again by `send()`. A draft may have no client yet.
- `send()` stores a `snapshot` (both companies, items, class and package codes). The client's pages read only that, never the seller's catalog.
- Seller: `/sales` (`sales.manage`). Client: **Incoming sales** `/purchases` (`purchases.accept`): chooses a warehouse and its own item per line (remembered in `sales.mapping`; "new" needs `catalog.manage`). Each line is matched only to the client's item of the same type and master category (consumables: unit and category), shown with its brand; "create new" is the default when nothing matches. `accept()` creates and posts the receipts, all or nothing, with the seller's INN and invoice (default: the SL number). `version` stops accepting a document changed since the page was opened.
- The client and the seller are told in Telegram (`CompanyAlerts`: `sale`, `sale_answer`).
- Receipts made this way keep `sale_id` (another company's record, so no foreign key) and can't go back to draft.

## Tenders and offers
- A retail chain runs a **tender** (`tenders`, `TN-000001` per chain; `/tenders`, menu Documents → Tenders, `purchasing.manage`), draft → sent → closed, with three tables: models (equipment category, optional brand, a free-text description of what is needed, quantity), consumables (consumable category, description, quantity) and **services** (maintenance types and repair per installed model, from `ServiceAgreements::options()`, with a period `service_from`/`service_to`). **Terms of the tender** are the free-text `comment`. **Create tender** on Model catalog / Consumables opens one with the ticked items.
- The reply date defaults to 10 days from today on a new tender.
- **Who may answer** (`tenders.open`): selected suppliers (connected ones, chosen as tags) or **any supplier** (open tender). An open tender gets no offers when sent: it is published at `/open-tenders` (public front page: `layouts/front`, the welcome page's design at full width; `OpenTenderController`, `OfferService::published()`: sent, reply date not passed, approved chain) with only the chain's region, never its name. Suppliers see open tenders on Offers; **Make an offer** (`OfferService::join()`) creates their offer then (a hidden supplier only for chains it is connected to). Guests are sent to sign up as a supplier (`/register?type=supplier`). Accepting an offer connects that supplier to the chain (`service_links`), so it can make the sale.
- The form: suppliers are chosen as tags; Models, Consumables and Services are tabs; model and consumable lines are added from a bar on top, like on a receipt.
- Sending creates one **offer** per supplier (`offers`, `OF-000001` per supplier; supplier menu Sales → Tenders = `/offers`, `offers.manage`) with a copy of the tender (`offers.request`): the supplier reads only that. The model's own scope shows an offer to the supplier and the chain only. Suppliers answer tenders only; they never start an offer.
- For each line the supplier can supply (its own product of the same category or a subcategory; services just a price per device, each time) it gives **two prices per unit, with VAT**: `price_all` if the chain takes every line it offered, `price_part` if only some (empty = the same). Another model than asked is a **substitute** (ticked, or set by itself when the requested brand differs). It may change and send again until the chain picks (`version`), or decline.
- The chain compares the offers side by side (`/tenders/{id}`: one column per supplier, ★ lowest price, technical parameters) and picks **one supplier per line**. `accept()` accepts each picked offer with the price that applies (`offers.chosen`, keys `p:`/`g:`/`s:`), marks the others not chosen and closes the tender. Chosen services become a **service agreement** in force at once (`ServiceAgreements::fromTender()`, all branches, the tender's period, the offer's number; `offers.service_agreement_id`).
- For goods the supplier presses **Make a sale**: a draft sale with one device line per unit and the agreed prices (`offers.sale_id`); serials are entered there.
- All rules are in `App\Services\OfferService`. Telegram: types `tender` and `offer` (state = the offer's status and version). Not built yet: the API.

## Marketplace
- Decided 2026-12-23 (`docs/decisions/2026-12-23-marketplace-listings.md`; replaces the old supplier directory idea). All rules in `App\Services\Marketplace`.
- A company ticks **Show on Marketplace** on a Model catalog item or consumable (`on_market`, `partials/market-tick`). Other approved, visible companies browse them at `/market` (Partners → Marketplace, signed-in only): Equipment / Consumables tabs, category tree with counts, search, region. Never prices or stock; a company doesn't see its own.
- **Ask for a quote** (`purchasing.manage`) opens `/tenders/create?market=p:<id>|g:<id>`: that item as the line, that seller chosen. `OfferService::suppliers()` includes every active Marketplace seller, connected or not.
- Fee: free `ventory.market.free_months` (6) from the first listed item (`holdings.market_from`, set by `listed()`), then `monthly_fee` (500 000 UZS). The super admin records payments on `/admin/market` (`pay()`, `market_payments` immutable, moves `holdings.market_paid_until`). After the period the items are hidden, still ticked (`sellers()`, `active()`).
- The guide's `:months` and `:fee` are filled from the config (`help/owner.blade.php`).

## Public site
- Decided 2026-12-25 (`docs/decisions/2026-12-25-public-site.md`). Layout `layouts/site` (nav bar: Features, Marketplace, Sellers, Open tenders, News, Contacts; footer with the contact details), pages in `resources/views/site/`, all in `App\Http\Controllers\SiteController` (routes `site.*`, no login). `layouts/guest` stays for login and signup.
- **What a guest may see:** items companies listed (`Marketplace::items(null, …)`), and companies that are approved, not hidden and approved to sell: name, logo, region, city, rating, number of listed items. **Never** a phone, email, price, stock, or who wrote a rating. Asking for a quote and contacts need an account. Open tenders keep hiding the buyer's name.
- **Home** (`site/home`): features by kind of client in tabs (companies with equipment, sellers, service providers), industries, four steps, Marketplace items and articles when there are any. The device table in the hero is a drawing with sample rows.
- **News** (called News on every screen since 2026-12-25; in code still `Article`, table `articles`, route names `site.articles` / `admin.articles.*`; addresses `/news`, `/news/{slug}`, `/admin/news`): written by the super admin in one language (`Article::LOCALES` uz/ru/en; Kazakh and Tajik readers get the Russian ones), draft until "Show on the public site" is ticked; the link (`slug`) is fixed once published. The text is plain text with three marks (`App\Support\ArticleText`: blank line, `## `, `- `), never HTML.
- **Contacts:** details in `site_settings` (`App\Support\SiteSettings`, cached; `/admin/site`, tab Contact details), empty ones are not shown. The form saves a `contact_messages` row (throttled, hidden `website` field against robots); the super admin marks it handled on `/admin/site`.
- **Styles:** the block "Public site" at the end of `app.css`, scoped by `body.site`; the container is `.sw` (`.wrap` is the app shell's). Same colours as the app, its own larger type scale; this is the only place with a page `max-width`.
- Every text is in `lang/*.json` like the rest, so the super admin can edit the site's wording on `/admin/translations`.
- **Search and AI robots** (`App\Support\Seo`, `SeoController`; super admin: Public site → SEO settings, `/admin/seo`, stored in `SiteSettings::SEO`): every public page gets its head from `site/head` (title, description, canonical, hreflang, Open Graph, schema.org Organization; articles add Article). To set a page's own, fill `@section('title')`, `@section('description')`, `@section('image')` or `@push('jsonld')`. `/robots.txt`, `/sitemap.xml` and `/llms.txt` (an English summary for AI assistants) are routes, not files: don't add `public/robots.txt`. The two switches (search engines, AI robots named in `Seo::AI_BOTS`) are on by default. A new public page goes into the sitemap in `SeoController::sitemap()`; pages behind the login go into `Seo::CLOSED` only if their address prefix is new.
- **One address per language:** a guest's `?lang=uz|ru|en` sets the language (`SetLocale`) and is what canonical and hreflang point to; the default language has no `?lang=`. Articles have one address (one language each).

## Telegram bot
- `App\Services\TelegramBot` is the only place that calls sendMessage, getMe and setWebhook; its errors never hold the token. Use it for new messages.
- A user connects on Company profile or Incoming sales: `TelegramLink::url()` makes a one-time code (15 minutes) for `t.me/<bot>?start=…`; the webhook `POST /api/telegram/webhook` (secret header) saves `users.telegram_chat_id`. `/stop` or a blocked bot disconnects. Private chats only.
- **Who gets what** (`App\Services\CompanyAlerts`, Company profile → Telegram messages, owner only; every company type): per message type any of owner (default for all), team group (`holdings.telegram_group_id`), responsible staff; stored in `holdings.telegram_alerts`. Types: `maintenance` (daily), `agreement`, `ticket`, `service`, `repair`, `sale`, `sale_answer`, `low_stock`, `tender` (selling side: invited, offer chosen or not; `offers.manage`), `offer` (buying side: an offer sent, changed or declined; `purchasing.manage`); texts `alert.*`. Open tenders send no message when published. Add a new message there: a type in `TYPES`, its text in `text()`, and `CompanyAlerts::send()` where it happens. No prices, serials, contacts or free text in messages.
  - `SendCompanyAlert`: one job per recipient; it checks again who may get it and that the event is still true.
  - The group is chosen in Telegram (one-time `?startgroup=` code) or typed; a typed ID needs the bot and the owner in that group (`TelegramLink::assertGroup()`).
- `telegram:reminders` runs daily at 9:00 by the scheduler: the server needs cron for `php artisan schedule:run` and a queue worker (`composer dev` runs both).
- Per server, once: `php artisan telegram:webhook` (needs a public https address). Commands (stock, device search…) aren't built yet.

## Suppliers: service (module 05)
- Chain:
  - `/suppliers` (route names `centers.*`): find suppliers by region and model, ranked by the support level the super admin set. Connect (the supplier accepts; the same connection lets it send sales), or add an outside supplier. Outsourced maintenance: service agreements. In code a supplier on the service side is still called the "center" (`center_holding_id`, `ServiceLink`).
  - `/service`: repair requests.
- Center:
  - `/repairs`: incoming requests, connection requests, clients.
  - `/coverage`: hours, regions, the equipment it repairs.
- Super admin: `/admin/centers` checks each coverage item and sets `authorized` > `certified` > `basic` (`declared`/`rejected` are hidden from chains).
- All rules are in `App\Services\ServiceRequestService`:
  - status flow, optional quote (repair only after approval), return destination chosen by the chain.
  - The device moves via `StockService::toService()`/`fromService()`.
- `service_links` and `service_requests` use `SharedWithCenter`: the chain and the center see them, others get 404. Load the other side's records with `Tenant::asSystem` only after that check.
- Permissions: `service.request` (chain steps), `service.manage` (center steps), `service.partners` (connections, coverage).
- A center's maintenance report keeps `holding_id` = chain and `performer_holding_id` = center.

## Service agreements
- `/agreements` (`service.partners`), all rules in `App\Services\ServiceAgreements`. One record (`service_agreements`) from request to agreement: `requested` (the chain ticks services per installed model: maintenance types, repair) → `offered` (the center ticks what it can do, a price per line, number, dates) → `accepted`; or `declined` (center) / `rejected` (chain; the center may offer again), both with a reason.
- Price = UZS per device, each time the service is done (`service_agreement_lines.price`). The agreed repair price is prefilled in a repair quote.
- `version` grows with every step: nobody answers terms they haven't seen. An accepted agreement never changes: new terms are a new request (`replaces_id`); the old one ends the day before the new one starts. The chain may end one early.
- The center sees model names, quantities and branch names in a request, never devices or serials. It sees a device only when it runs its outsourced test or repairs it.
- A request to a center that isn't connected also asks for the connection; the center's offer accepts it. For a center outside Ventory the chain enters the offer, accepted at once.

## Companies
- **Logo** (`companies.logo`, Company profile, owner): PNG/JPG/WebP redrawn by `App\Support\Logo` as a PNG of at most 256 px on the public disk (`logos/`), SVG refused. Shown with `<x-logo :path size>` on the profile, the Companies list, sale documents (in the snapshot), tenders and offers (in their copies).
- **Supplier ratings** (`supplier_reviews`, `/companies/{id}/reviews`, `App\Services\ReviewService`): a retail chain may rate a supplier only after it **accepted a sale** from it; one rating per chain (1–5 stars, comment), updated later; shown with the chain's name to every company that sees the supplier (Companies list column, tender comparison). The supplier may reply (`offers.manage`). `<x-stars :value>`.
- `/companies`: approved companies see each other (name, region, contacts, ratings), never devices or stock. Every company sees every visible one: `Holding::seenBy($viewer)` (visible, not itself). `holdings.hidden` (Company profile, off by default) takes a company out of this list and of Find a service center (`Holding::visible()`); existing partners still work with it. Use `visible()` in every list of other companies.
- **Connect** on a supplier sends a connection request (`ServiceRequestService::requestLink()`); once the supplier accepts, it can take repairs and send sales.

## Maintenance tests (module 09, built early)
- Super admin manages everything: **test tools** directory (`/admin/directories/tools`: kinds of instrument, shown on the test form as information only) and **global templates** (`/admin/maintenance`): categories, interval days and/or counter (e.g. every 25 km), ordered steps (`check`, `measure`, `count`, `photo`, `text`; min/max; required tool; one counter step).
- Companies don't register their own instruments or certificates (removed 2026-12-21 on request).
- Companies: `/maintenance/templates` (switch off or copy a global one, own templates by category/model), `/maintenance` (overdue / 14 days / planned / reports), run a test, counter readings on the device page.
- All rules are in `App\Services\MaintenanceService` (templates, due dates, record a test, readings). `MaintenanceTemplate` has its own scope: companies see global (`holding_id` null) + own, and can't save a global one.
- **Performed by** (`App\Services\MaintenancePerformers`, `maintenance_performers`): each maintenance type is **in-house** (default) or **outsourced** under a service agreement, chosen at `/maintenance/templates/{id}/performers`: one rule for every branch (`branch_id` null) and exceptions per branch. A center sees and runs only its own tests; the chain may still run any.
  - The agreement comes from the request flow below (Service agreements); accepting it outsources its maintenance types by itself. `at()` answers who runs a test of a model on a day: outside the period, branches or models of the agreement, or with the center disconnected = in-house. A test due after the end is in-house.
  - Warnings: dashboard (30 days, and ended but still chosen), Telegram type `agreement` (every step of the flow; 30, 7, 0 days before the end).
  - `/maintenance?tab=summary&month=YYYY-MM`: planned / done / not done / failed per branch and performer, for both sides; agreement dates count, otherwise today's devices and settings. Amount = done × agreed price (`service.partners` only).
- Reports and their results are immutable and keep a snapshot of the template. Permissions: `maintenance.run`, `maintenance.manage`.
- Steps can have an instruction (`maintenance_steps.help`, uz/ru/en) shown on the test form.
- **Photos live in Telegram**, not on disk: `App\Services\TelegramMedia` posts them to the media group and returns the `file_id`, which is all we store (`maintenance_results.photo_id`); `maintenance.photo` streams it back. Settings in `.env`: `TELEGRAM_BOT_TOKEN`, `TELEGRAM_MEDIA_CHAT_ID`, `TELEGRAM_ADMIN_ID`. Without a token, local/testing fall back to the public disk (`local:` ids); production refuses the photo.
- `MaintenanceSeeder` (run by `db:seed`) adds 2 test tools and 4 global templates (scales weekly, receipt printer head, label printer, scanner).

## Panels
- `resources/views/layouts/sidebar.blade.php` chooses the menu:
  - **super admin**: platform and directories
  - **company not approved yet**: profile only
  - **company**: the full menu grouped by job (see Sidebar under UI / design); its dashboard counts devices
- Name a new module's routes to match its menu item. Before building supplier modules, check the open questions in `docs/decisions/`.

## Development login and role switcher
- In local, `db:seed` also runs `DevCompanySeeder`: one approved test company per type (`App\Support\DevCompanies`), each with a filled profile, a building, an owner and a staff member (password `password`):
  - **SavdoMart**, retail chain: `owner@` and `staff@ventory.local` (warehouse staff)
  - **TexServis**, supplier: `service@` and `service-staff@ventory.local` (technician); approved to give service
  - **POS Market**, supplier: `seller@` and `seller-staff@ventory.local` (administrator), approved to sell; SavdoMart is connected to both
- The top-bar switcher shows one entry per player (`DevLogin::players()`): Super admin, Company · SavdoMart, Company · POS Market (owners; every company has the same menu). Every other persona (`service.owner` = TexServis, `*.staff`) still signs in by key (`DevLogin::personas()`), e.g. in tests.
- With `APP_ENV=local`, you are signed in automatically, so there's no login screen (`App\Http\Middleware\DevAutoLogin`, `App\Support\DevLogin`).
- If `roles` is empty, it creates the roles from `config/ventory.php` → `roles`. Dev users belong to an approved "Dev holding" (the super admin has none), and the default dev user is the owner.
- Set `DEV_AUTO_LOGIN=false` in `.env` to test the real login.
- **Never active outside `APP_ENV=local`**: `tests/Feature/DevLoginTest.php` checks production. Don't weaken this check.
- When panels per role are built, switch the sidebar menu based on `auth()->user()->role`.

## Known gaps / TODO
- Signup is a single page. The mock's 4-step signup (company → owner → structure → plan) and tariffs aren't built yet.
- No email verification yet (needs mail settings). Turn it on with `MustVerifyEmail` on `User`.

## Useful commands
```
composer install && npm install
php artisan migrate --seed  # creates roles and the super admin from .env
composer dev                # run everything
php artisan test            # all tests
./vendor/bin/pint --dirty   # format changed PHP files
```

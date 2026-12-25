<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Super admin
    |--------------------------------------------------------------------------
    |
    | Created (or updated) by `php artisan db:seed`. The super admin is not
    | tied to any tenant and approves new companies. Nobody can sign up as
    | super admin.
    |
    */

    'super_admin' => [
        'name' => env('SUPER_ADMIN_NAME', 'Super admin'),
        'email' => env('SUPER_ADMIN_EMAIL'),
        'password' => env('SUPER_ADMIN_PASSWORD'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Roles
    |--------------------------------------------------------------------------
    |
    | Created by the seeder (and by the development login when the table is
    | empty). Code checks roles by `key`, never by id.
    |
    */

    'roles' => [
        ['key' => 'super_admin', 'en' => 'Super admin', 'ru' => 'Супер-админ', 'uz' => 'Super admin'],
        ['key' => 'owner', 'en' => 'Owner', 'ru' => 'Владелец', 'uz' => 'Egasi'],
        ['key' => 'admin', 'en' => 'Administrator', 'ru' => 'Администратор', 'uz' => 'Administrator'],
        ['key' => 'regional', 'en' => 'Regional manager', 'ru' => 'Региональный менеджер', 'uz' => 'Hududiy menejer'],
        ['key' => 'warehouse', 'en' => 'Warehouse staff', 'ru' => 'Кладовщик', 'uz' => 'Omborchi'],
        ['key' => 'branch', 'en' => 'Branch staff', 'ru' => 'Сотрудник филиала', 'uz' => 'Filial xodimi'],
        ['key' => 'technician', 'en' => 'Technician', 'ru' => 'Техник', 'uz' => 'Texnik'],
        ['key' => 'purchaser', 'en' => 'Purchaser', 'ru' => 'Закупщик', 'uz' => 'Xaridlar menejeri'],
        ['key' => 'sales', 'en' => 'Sales manager', 'ru' => 'Менеджер по продажам', 'uz' => 'Savdo menejeri'],
        ['key' => 'viewer', 'en' => 'Viewer', 'ru' => 'Наблюдатель', 'uz' => 'Kuzatuvchi'],
    ],

    /*
    |--------------------------------------------------------------------------
    | Permissions
    |--------------------------------------------------------------------------
    |
    | What each company role may do: ability => roles. Checked with
    | $user->can('stock.manage'), @can in Blade and the `can:` middleware
    | (registered in AppServiceProvider). The owner may do everything in
    | their own company. Every company role may view its company's data.
    | Branch staff see only their branches and regional managers only their
    | regions: App\Support\Visibility, used by the visibleTo() scopes.
    |
    */

    'permissions' => [
        'team.manage' => ['admin'],             // add and remove users
        'employees.manage' => ['admin'],        // people without a login too, and their badges
        'branches.manage' => ['admin'],         // regions and branches
        'warehouses.manage' => ['admin'],
        'catalog.manage' => ['admin', 'warehouse', 'purchaser', 'sales'], // equipment models
        'stock.manage' => ['admin', 'regional', 'warehouse'], // receive, move, issue, return
        'maintenance.run' => ['admin', 'regional', 'warehouse', 'branch', 'technician'], // run tests, enter counter readings
        'maintenance.manage' => ['admin'], // company templates, switch off / copy global ones
        'purchasing.manage' => ['admin', 'warehouse', 'purchaser'], // buying: tenders to suppliers, comparing and accepting offers
        'purchases.accept' => ['admin', 'regional', 'warehouse', 'purchaser'], // buying: Incoming sales, accept a sale into a warehouse
        'offers.manage' => ['admin', 'warehouse', 'sales'], // selling: answer price requests with offers
        'sales.manage' => ['admin', 'warehouse', 'sales'], // selling: sale documents to clients (accepting a purchase is purchases.accept)
        'depreciation.view' => ['admin', 'purchaser'], // the depreciation report (management figures, not accounting)
        'stock.correct' => ['admin'], // correction documents: add existing devices, write off missing ones, fix data
        'handovers.manage' => ['admin', 'regional', 'warehouse'], // give, take back and pass on devices
        'handovers.confirm' => ['admin', 'regional', 'warehouse', 'branch'], // open a waiting handover for the badge scan
        'stocktake.count' => ['admin', 'regional', 'warehouse', 'branch'], // start an inventory count and scan, own locations only
        'stocktake.finish' => ['admin'], // review and finish it: move found devices, draft write-off of the missing ones
        'parts.replace' => ['admin', 'regional', 'warehouse', 'technician'], // record a spare part replacement on a device
        'installed.verify' => ['admin', 'regional', 'warehouse', 'branch', 'technician'], // on-site check
        'service.request' => ['admin', 'regional', 'warehouse', 'branch', 'technician'], // report a fault
        'service.manage' => ['admin', 'technician'], // repairs, maintenance, spare parts
        'service.partners' => ['admin', 'sales'], // connect service centers / clients, service area and models
        'support.all' => ['admin'], // read the whole company's messages to the super admin (everyone may write)
        'tickets.open' => ['admin', 'regional', 'warehouse', 'branch', 'technician'], // open a ticket, comment
        'tickets.manage' => ['admin', 'regional', 'warehouse', 'technician'], // take, assign, change status, issue, send to service
    ],

    /*
    |--------------------------------------------------------------------------
    | Company (tenant) types
    |--------------------------------------------------------------------------
    |
    | Chosen at signup, one or more. Keys are stored in holdings.types; values
    | are the English UI text (translated through lang/*.json).
    |
    */

    'company_types' => [
        'retail' => 'Retail chain',
        'supplier' => 'Supplier', // repairs, maintains and sells equipment (service center and seller in one)
    ],

    /*
    |--------------------------------------------------------------------------
    | Marketplace
    |--------------------------------------------------------------------------
    |
    | Listing products is free for the first months, counted from the day a
    | company lists its first item; then the fee is per month (UZS). The super
    | admin records payments (App\Services\Marketplace::pay()).
    |
    */

    'market' => [
        'free_months' => 6,
        'monthly_fee' => 500000,
    ],

    /*
    |--------------------------------------------------------------------------
    | Development login
    |--------------------------------------------------------------------------
    |
    | When true AND the app runs with APP_ENV=local, every visitor is signed
    | in automatically as a development user and a role switcher appears in
    | the top bar. It is ignored in every other environment, so it can never
    | switch on in production. Set DEV_AUTO_LOGIN=false to test the real login.
    |
    */

    'dev_login' => (bool) env('DEV_AUTO_LOGIN', true),

];

<?php

use App\Http\Controllers\Admin\ArticleController;
use App\Http\Controllers\Admin\DirectoryController;
use App\Http\Controllers\Admin\MaintenanceTemplateController as AdminMaintenance;
use App\Http\Controllers\Admin\MarketController as AdminMarket;
use App\Http\Controllers\Admin\ServiceCenterController as AdminCenters;
use App\Http\Controllers\Admin\SiteController as AdminSite;
use App\Http\Controllers\Admin\SupportController as AdminSupport;
use App\Http\Controllers\Admin\TenantController;
use App\Http\Controllers\Admin\TranslationController;
use App\Http\Controllers\AreaController;
use App\Http\Controllers\CatalogController;
use App\Http\Controllers\CompanyCapabilitiesController;
use App\Http\Controllers\CompanyListController;
use App\Http\Controllers\CompanyProfileController;
use App\Http\Controllers\CompanyTelegramController;
use App\Http\Controllers\ConsumableController;
use App\Http\Controllers\ConsumableReceiptController;
use App\Http\Controllers\CorrectionController;
use App\Http\Controllers\CoverageController;
use App\Http\Controllers\DepreciationController;
use App\Http\Controllers\EmployeeController;
use App\Http\Controllers\ErpNumberController;
use App\Http\Controllers\HandoverController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\InstalledController;
use App\Http\Controllers\LabelController;
use App\Http\Controllers\LocationController;
use App\Http\Controllers\MaintenanceController;
use App\Http\Controllers\MaintenanceTemplateController;
use App\Http\Controllers\MarketController;
use App\Http\Controllers\MovementController;
use App\Http\Controllers\OfferController;
use App\Http\Controllers\OpenTenderController;
use App\Http\Controllers\PartController;
use App\Http\Controllers\PlaceController;
use App\Http\Controllers\PublicDeviceController;
use App\Http\Controllers\PurchaseController;
use App\Http\Controllers\ReceiptController;
use App\Http\Controllers\RegionController;
use App\Http\Controllers\RepairController;
use App\Http\Controllers\SaleController;
use App\Http\Controllers\SearchController;
use App\Http\Controllers\SeoController;
use App\Http\Controllers\ServiceAgreementController;
use App\Http\Controllers\ServiceCenterController;
use App\Http\Controllers\ServiceRequestController;
use App\Http\Controllers\SiteController;
use App\Http\Controllers\StockController;
use App\Http\Controllers\StockImportController;
use App\Http\Controllers\StocktakeController;
use App\Http\Controllers\SupplierReviewController;
use App\Http\Controllers\SupportController;
use App\Http\Controllers\TeamController;
use App\Http\Controllers\TelegramController;
use App\Http\Controllers\TenderController;
use App\Http\Controllers\TicketController;
use App\Http\Middleware\SetLocale;
use App\Models\Role;
use App\Support\DevLogin;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;

// The public site: home, Marketplace, Sellers, Articles, Contacts (App\Http\Controllers\SiteController).
// For robots: what they may read, the list of public pages, and a plain summary for AI assistants.
Route::middleware('throttle:120,1')->group(function () {
    Route::get('/robots.txt', [SeoController::class, 'robots'])->name('seo.robots');
    Route::get('/sitemap.xml', [SeoController::class, 'sitemap'])->name('seo.sitemap');
    Route::get('/llms.txt', [SeoController::class, 'llms'])->name('seo.llms');
});

Route::middleware('throttle:120,1')->name('site.')->group(function () {
    Route::get('/', [SiteController::class, 'home'])->name('home');
    Route::get('/marketplace', [SiteController::class, 'market'])->name('market');
    Route::get('/sellers', [SiteController::class, 'sellerList'])->name('sellers');
    Route::get('/sellers/{holding}', [SiteController::class, 'seller'])->name('seller');
    Route::get('/news', [SiteController::class, 'articles'])->name('articles');
    Route::get('/news/{slug}', [SiteController::class, 'article'])->name('article');
    Route::get('/contacts', [SiteController::class, 'contacts'])->name('contacts');
    Route::post('/contacts', [SiteController::class, 'send'])->middleware('throttle:5,1,contact')->name('contacts.send');
});

// Open tenders on the public site: anyone reads them; approved suppliers answer.
Route::middleware('throttle:60,1')->group(function () {
    Route::get('/open-tenders', [OpenTenderController::class, 'index'])->name('open-tenders.index');
    Route::get('/open-tenders/{tender}', [OpenTenderController::class, 'show'])->name('open-tenders.show');
});

// Language switcher
Route::get('/locale/{locale}', function (string $locale) {
    abort_unless(in_array($locale, SetLocale::LOCALES, true), 404);
    session(['locale' => $locale]);
    auth()->user()?->update(['locale' => $locale]); // remembered for the next sign-in

    return back();
})->name('locale');

// Development only: switch the signed-in user (APP_ENV=local), e.g. persona=service.owner.
Route::post('/dev/role', function (Request $request) {
    abort_unless(DevLogin::enabled(), 404);

    $user = DevLogin::userFor($request->string('persona')->toString());
    session(['dev_persona' => DevLogin::personaOf($user)]);
    Auth::login($user);

    // Each panel starts on its own home page.
    return redirect('/home');
})->name('dev.role');

Auth::routes();

// A device's QR label opens this page, no login (labels module).
Route::get('/d/{token}', [PublicDeviceController::class, 'show'])->name('device.public');
Route::post('/d/{token}', [PublicDeviceController::class, 'store'])->middleware('throttle:10,1')->name('device.public.store');

Route::middleware('auth')->group(function () {
    // Open to every signed-in user, also before the company is approved.
    Route::get('/company', [CompanyProfileController::class, 'edit'])->name('company.edit');
    Route::put('/company', [CompanyProfileController::class, 'update'])->name('company.update');

    // Owner's guide: open before approval too, so new owners know what to do.
    Route::view('/help', 'help.owner')->middleware('role:'.Role::OWNER)->name('help.index');

    // Messages to the super admin: every company user, before approval too.
    Route::middleware('company')->group(function () {
        Route::get('/support', [SupportController::class, 'index'])->name('support.index');
        Route::post('/support', [SupportController::class, 'store'])->middleware('throttle:10,1')->name('support.store');
        Route::get('/support/{support}', [SupportController::class, 'show'])->name('support.show');
        Route::post('/support/{support}/reply', [SupportController::class, 'reply'])->middleware('throttle:10,1')->name('support.reply');
    });

    // Super admin
    Route::middleware('role:'.Role::SUPER_ADMIN)->prefix('admin')->name('admin.')->group(function () {
        Route::get('/tenants', [TenantController::class, 'index'])->name('tenants.index');
        Route::post('/tenants/{holding}/approve', [TenantController::class, 'approve'])->name('tenants.approve');
        Route::post('/tenants/{holding}/reject', [TenantController::class, 'reject'])->name('tenants.reject');
        Route::post('/tenants/{holding}/{kind}/approve', [TenantController::class, 'approveCapability'])->whereIn('kind', ['sells', 'services'])->name('tenants.capability.approve');
        Route::post('/tenants/{holding}/{kind}/reject', [TenantController::class, 'rejectCapability'])->whereIn('kind', ['sells', 'services'])->name('tenants.capability.reject');

        Route::get('/support', [AdminSupport::class, 'index'])->name('support.index');
        Route::get('/support/{support}', [AdminSupport::class, 'show'])->name('support.show');
        Route::post('/support/{support}/answer', [AdminSupport::class, 'answer'])->name('support.answer');
        Route::post('/support/{support}/close', [AdminSupport::class, 'close'])->name('support.close');

        // System directories: inventory types, countries, regions, cities (App\Support\Directories).
        Route::get('/directories/{type}', [DirectoryController::class, 'index'])->name('directories.index');
        Route::post('/directories/{type}', [DirectoryController::class, 'store'])->name('directories.store');
        Route::put('/directories/{type}/{id}', [DirectoryController::class, 'update'])->whereNumber('id')->name('directories.update');
        Route::delete('/directories/{type}/{id}', [DirectoryController::class, 'destroy'])->whereNumber('id')->name('directories.destroy');

        // Service centers and what they repair: check and rank support (module 05).
        Route::get('/centers', [AdminCenters::class, 'index'])->name('centers.index');
        Route::put('/centers/coverage/{coverage}', [AdminCenters::class, 'level'])->name('centers.level');

        // Marketplace: who lists items, free and paid periods, payments received (App\Services\Marketplace).
        Route::get('/market', [AdminMarket::class, 'index'])->name('market.index');
        Route::post('/market/{holding}/pay', [AdminMarket::class, 'pay'])->name('market.pay');

        // The public site: articles, contact details, messages from guests.
        Route::resource('news', ArticleController::class)->parameters(['news' => 'article'])->names('articles')->except('show');
        Route::get('/site', [AdminSite::class, 'index'])->name('site.index');
        Route::put('/site', [AdminSite::class, 'update'])->name('site.update');
        Route::post('/site/messages/{message}/handle', [AdminSite::class, 'handle'])->name('site.handle');
        Route::get('/seo', [AdminSite::class, 'seo'])->name('seo.edit');
        Route::put('/seo', [AdminSite::class, 'saveSeo'])->name('seo.update');

        // Interface texts in every language (override lang/*.json).
        Route::get('/translations', [TranslationController::class, 'index'])->name('translations.index');
        Route::put('/translations', [TranslationController::class, 'update'])->name('translations.update');
        Route::delete('/translations', [TranslationController::class, 'reset'])->name('translations.reset');

        // Global maintenance templates (module 09).
        Route::get('/maintenance', [AdminMaintenance::class, 'index'])->name('maintenance.index');
        Route::get('/maintenance/create', [AdminMaintenance::class, 'create'])->name('maintenance.create');
        Route::post('/maintenance', [AdminMaintenance::class, 'store'])->name('maintenance.store');
        Route::get('/maintenance/{template}/edit', [AdminMaintenance::class, 'edit'])->name('maintenance.edit');
        Route::put('/maintenance/{template}', [AdminMaintenance::class, 'update'])->name('maintenance.update');
        Route::delete('/maintenance/{template}', [AdminMaintenance::class, 'destroy'])->name('maintenance.destroy');
    });

    // Tenant panel: only after the super admin approves the company.
    Route::middleware('approved')->group(function () {
        Route::get('/home', [HomeController::class, 'index'])->name('home');

        // Telegram: everyone connects their own; the owner sets the group and who gets which message.
        Route::post('/telegram/connect', [TelegramController::class, 'connect'])->middleware('throttle:10,1')->name('telegram.connect');
        Route::post('/telegram/disconnect', [TelegramController::class, 'disconnect'])->name('telegram.disconnect');
        Route::get('/search', [SearchController::class, 'index'])->name('search');
        Route::put('/company/capabilities', [CompanyCapabilitiesController::class, 'update'])->name('company.capabilities');
        Route::put('/company/telegram', [CompanyTelegramController::class, 'update'])->middleware('throttle:20,1')->name('company.telegram');
        Route::post('/company/telegram/group', [CompanyTelegramController::class, 'group'])->middleware('throttle:10,1')->name('company.telegram.group');

        // Serial stock and warehouses (module 02). Viewing is open to every company role;
        // changes need the permission named in each controller (config/ventory.php → permissions).
        Route::get('/stock', [StockController::class, 'index'])->name('stock.index');
        Route::get('/stock/receive', [StockController::class, 'create'])->name('stock.create');
        Route::post('/stock/receive', [StockController::class, 'store'])->name('stock.store');
        Route::get('/receipts', [ReceiptController::class, 'index'])->name('receipts.index');
        Route::get('/receipts/{receipt}', [ReceiptController::class, 'show'])->name('receipts.show');
        Route::get('/receipts/{receipt}/edit', [ReceiptController::class, 'edit'])->name('receipts.edit');
        Route::put('/receipts/{receipt}', [ReceiptController::class, 'update'])->name('receipts.update');
        Route::post('/receipts/{receipt}/post', [ReceiptController::class, 'post'])->name('receipts.post');
        Route::post('/receipts/{receipt}/unpost', [ReceiptController::class, 'unpost'])->name('receipts.unpost');
        Route::delete('/receipts/{receipt}', [ReceiptController::class, 'destroy'])->name('receipts.destroy');
        Route::put('/stock/{asset}/inventory', [StockController::class, 'renumber'])->name('stock.renumber');
        Route::put('/stock/{asset}/in-use', [StockController::class, 'inUse'])->name('stock.in-use');
        Route::post('/stock/move', [StockController::class, 'move'])->name('stock.move');
        Route::post('/stock/verify', [StockController::class, 'verify'])->name('stock.verify');
        Route::get('/labels', [LabelController::class, 'index'])->name('labels.index');
        Route::post('/stock/{asset}/label', [LabelController::class, 'renew'])->name('labels.renew');
        Route::get('/stock/erp', [ErpNumberController::class, 'index'])->name('stock.erp');
        Route::put('/stock/erp/{asset}', [ErpNumberController::class, 'update'])->name('stock.erp.update');
        Route::get('/stock/import', [StockImportController::class, 'create'])->name('stock.import');
        Route::get('/stock/import/template', [StockImportController::class, 'template'])->name('stock.import.template');
        Route::post('/stock/import', [StockImportController::class, 'preview'])->name('stock.import.preview');
        Route::post('/stock/import/confirm', [StockImportController::class, 'store'])->name('stock.import.store');
        Route::get('/stock/{asset}', [StockController::class, 'show'])->name('stock.show');

        // Sales between two companies: the seller's documents, and the client's side of them.
        // Tenders (chain) and offers (supplier), decided 2026-12-22.
        Route::middleware('can:purchasing.manage')->group(function () {
            Route::get('/tenders', [TenderController::class, 'index'])->name('tenders.index');
            Route::get('/tenders/create', [TenderController::class, 'create'])->name('tenders.create');
            Route::post('/tenders', [TenderController::class, 'store'])->name('tenders.store');
            Route::get('/tenders/{tender}', [TenderController::class, 'show'])->name('tenders.show');
            Route::get('/tenders/{tender}/edit', [TenderController::class, 'edit'])->name('tenders.edit');
            Route::put('/tenders/{tender}', [TenderController::class, 'update'])->name('tenders.update');
            Route::post('/tenders/{tender}/send', [TenderController::class, 'send'])->name('tenders.send');
            Route::post('/tenders/{tender}/accept', [TenderController::class, 'accept'])->name('tenders.accept');
            Route::post('/tenders/{tender}/close', [TenderController::class, 'close'])->name('tenders.close');
            Route::delete('/tenders/{tender}', [TenderController::class, 'destroy'])->name('tenders.destroy');
        });
        Route::middleware('can:offers.manage')->group(function () {
            Route::get('/offers', [OfferController::class, 'index'])->name('offers.index');
            Route::get('/offers/{offer}', [OfferController::class, 'show'])->name('offers.show');
            Route::put('/offers/{offer}', [OfferController::class, 'update'])->name('offers.update');
            Route::post('/offers/{offer}/decline', [OfferController::class, 'decline'])->name('offers.decline');
            Route::post('/offers/{offer}/sale', [OfferController::class, 'sale'])->name('offers.sale');
            Route::post('/open-tenders/{tender}/answer', [OpenTenderController::class, 'answer'])->name('open-tenders.answer');
        });
        Route::middleware('can:sales.manage')->group(function () {
            Route::get('/sales', [SaleController::class, 'index'])->name('sales.index');
            Route::get('/sales/create', [SaleController::class, 'create'])->name('sales.create');
            Route::post('/sales', [SaleController::class, 'store'])->name('sales.store');
            Route::get('/sales/{sale}', [SaleController::class, 'show'])->name('sales.show');
            Route::get('/sales/{sale}/edit', [SaleController::class, 'edit'])->name('sales.edit');
            Route::put('/sales/{sale}', [SaleController::class, 'update'])->name('sales.update');
            Route::post('/sales/{sale}/send', [SaleController::class, 'send'])->name('sales.send');
            Route::post('/sales/{sale}/withdraw', [SaleController::class, 'withdraw'])->name('sales.withdraw');
            Route::delete('/sales/{sale}', [SaleController::class, 'destroy'])->name('sales.destroy');
        });
        Route::middleware('can:purchases.accept')->group(function () {
            Route::get('/purchases', [PurchaseController::class, 'index'])->name('purchases.index');
            Route::get('/purchases/{sale}', [PurchaseController::class, 'show'])->name('purchases.show');
            Route::post('/purchases/{sale}/accept', [PurchaseController::class, 'accept'])->name('purchases.accept');
            Route::post('/purchases/{sale}/reject', [PurchaseController::class, 'reject'])->name('purchases.reject');
        });

        Route::get('/movements', [MovementController::class, 'index'])->name('movements.index');
        // Depreciation of devices: a management report (App\Services\Depreciation).
        Route::get('/depreciation', [DepreciationController::class, 'index'])->middleware('can:depreciation.view')->name('depreciation.index');

        // Regions, branches and installed base (module 03).
        Route::get('/regions', [RegionController::class, 'index'])->name('regions.index');
        Route::get('/installed', [InstalledController::class, 'index'])->name('installed.index');

        // Consumables (module 04).
        Route::get('/consumables', [ConsumableController::class, 'index'])->name('consumables.index');
        Route::post('/consumables', [ConsumableController::class, 'store'])->name('consumables.store');
        Route::post('/consumables/move', [ConsumableController::class, 'move'])->name('consumables.move');
        Route::get('/consumable-receipts', [ConsumableReceiptController::class, 'index'])->name('consumable-receipts.index');
        Route::get('/consumable-receipts/create', [ConsumableReceiptController::class, 'create'])->name('consumable-receipts.create');
        Route::post('/consumable-receipts', [ConsumableReceiptController::class, 'store'])->name('consumable-receipts.store');
        Route::get('/consumable-receipts/{receipt}', [ConsumableReceiptController::class, 'show'])->name('consumable-receipts.show');
        Route::get('/consumable-receipts/{receipt}/edit', [ConsumableReceiptController::class, 'edit'])->name('consumable-receipts.edit');
        Route::put('/consumable-receipts/{receipt}', [ConsumableReceiptController::class, 'update'])->name('consumable-receipts.update');
        Route::post('/consumable-receipts/{receipt}/post', [ConsumableReceiptController::class, 'post'])->name('consumable-receipts.post');
        Route::post('/consumable-receipts/{receipt}/unpost', [ConsumableReceiptController::class, 'unpost'])->name('consumable-receipts.unpost');
        Route::delete('/consumable-receipts/{receipt}', [ConsumableReceiptController::class, 'destroy'])->name('consumable-receipts.destroy');
        Route::get('/consumables/{consumable}', [ConsumableController::class, 'show'])->name('consumables.show');
        Route::put('/consumables/{consumable}', [ConsumableController::class, 'update'])->name('consumables.update');
        Route::delete('/consumables/{consumable}', [ConsumableController::class, 'destroy'])->name('consumables.destroy');
        Route::get('/stocktakes', [StocktakeController::class, 'index'])->name('stocktakes.index');
        Route::post('/stocktakes', [StocktakeController::class, 'store'])->middleware('can:stocktake.count')->name('stocktakes.store');
        Route::get('/stocktakes/{stocktake}', [StocktakeController::class, 'show'])->name('stocktakes.show');
        Route::post('/stocktakes/{stocktake}/scan', [StocktakeController::class, 'scan'])->middleware('can:stocktake.count')->name('stocktakes.scan');
        Route::delete('/stocktakes/{stocktake}/items/{item}', [StocktakeController::class, 'undo'])->middleware('can:stocktake.count')->name('stocktakes.undo');
        Route::post('/stocktakes/{stocktake}/submit', [StocktakeController::class, 'submit'])->middleware('can:stocktake.count')->name('stocktakes.submit');
        Route::post('/stocktakes/{stocktake}/reopen', [StocktakeController::class, 'reopen'])->middleware('can:stocktake.finish')->name('stocktakes.reopen');
        Route::post('/stocktakes/{stocktake}/finish', [StocktakeController::class, 'finish'])->middleware('can:stocktake.finish')->name('stocktakes.finish');
        Route::delete('/stocktakes/{stocktake}', [StocktakeController::class, 'destroy'])->middleware('can:stocktake.count')->name('stocktakes.destroy');
        Route::get('/handovers', [HandoverController::class, 'index'])->name('handovers.index');
        Route::middleware('can:handovers.manage')->group(function () {
            Route::get('/handovers/create', [HandoverController::class, 'create'])->name('handovers.create');
            Route::get('/handovers/lookup', [HandoverController::class, 'lookup'])->name('handovers.lookup');
            Route::post('/handovers', [HandoverController::class, 'store'])->name('handovers.store');
            Route::post('/handovers/{handover}/cancel', [HandoverController::class, 'cancel'])->name('handovers.cancel');
        });
        Route::get('/handovers/{handover}', [HandoverController::class, 'show'])->name('handovers.show');
        Route::post('/handovers/{handover}/confirm', [HandoverController::class, 'confirm'])->middleware(['can:handovers.confirm', 'throttle:20,1'])->name('handovers.confirm');
        Route::get('/corrections', [CorrectionController::class, 'index'])->name('corrections.index');
        Route::get('/corrections/create', [CorrectionController::class, 'create'])->name('corrections.create');
        Route::post('/corrections', [CorrectionController::class, 'store'])->name('corrections.store');
        Route::get('/corrections/lookup', [CorrectionController::class, 'lookup'])->name('corrections.lookup');
        Route::get('/corrections/import', [CorrectionController::class, 'import'])->name('corrections.import');
        Route::post('/corrections/import', [CorrectionController::class, 'upload'])->name('corrections.import.upload');
        Route::post('/corrections/import/match', [CorrectionController::class, 'match'])->name('corrections.import.match');
        Route::post('/corrections/import/load', [CorrectionController::class, 'load'])->name('corrections.import.load');
        Route::post('/corrections/import/forget', [CorrectionController::class, 'forget'])->name('corrections.import.forget');
        Route::get('/corrections/template', [CorrectionController::class, 'template'])->name('corrections.template');
        Route::get('/corrections/{correction}', [CorrectionController::class, 'show'])->name('corrections.show');
        Route::get('/corrections/{correction}/edit', [CorrectionController::class, 'edit'])->name('corrections.edit');
        Route::put('/corrections/{correction}', [CorrectionController::class, 'update'])->name('corrections.update');
        Route::post('/corrections/{correction}/post', [CorrectionController::class, 'post'])->name('corrections.post');
        Route::post('/corrections/{correction}/unpost', [CorrectionController::class, 'unpost'])->name('corrections.unpost');
        Route::delete('/corrections/{correction}', [CorrectionController::class, 'destroy'])->name('corrections.destroy');
        Route::get('/parts', [PartController::class, 'index'])->name('parts.index');
        Route::get('/stock/{asset}/replace', [PartController::class, 'create'])->name('parts.create');
        Route::post('/stock/{asset}/replace', [PartController::class, 'store'])->name('parts.store');

        // Marketplace: other companies' listed models and consumables (decided 2026-12-23).
        Route::get('/market', [MarketController::class, 'index'])->name('market.index');

        // Companies on Ventory, and the sellers a client chose.
        Route::get('/companies', [CompanyListController::class, 'index'])->name('companies.index');
        // Supplier ratings by chains that bought from it (decided 2026-12-22).
        Route::get('/companies/{supplier}/reviews', [SupplierReviewController::class, 'show'])->name('companies.reviews');
        Route::post('/companies/{supplier}/reviews', [SupplierReviewController::class, 'store'])->name('companies.reviews.store');
        Route::post('/reviews/{review}/reply', [SupplierReviewController::class, 'reply'])->name('reviews.reply');

        // Service centers and repair requests (module 05).
        Route::middleware('can:service.partners')->group(function () {
            Route::get('/agreements', [ServiceAgreementController::class, 'index'])->name('agreements.index');
            Route::get('/agreements/create', [ServiceAgreementController::class, 'create'])->name('agreements.create');
            Route::post('/agreements', [ServiceAgreementController::class, 'store'])->name('agreements.store');
            Route::get('/agreements/{agreement}', [ServiceAgreementController::class, 'show'])->name('agreements.show');
            Route::get('/agreements/{agreement}/edit', [ServiceAgreementController::class, 'edit'])->name('agreements.edit');
            Route::put('/agreements/{agreement}', [ServiceAgreementController::class, 'update'])->name('agreements.update');
            Route::put('/agreements/{agreement}/offer', [ServiceAgreementController::class, 'offer'])->name('agreements.offer');
            Route::post('/agreements/{agreement}/answer', [ServiceAgreementController::class, 'answer'])->name('agreements.answer');
            Route::post('/agreements/{agreement}/end', [ServiceAgreementController::class, 'end'])->name('agreements.end');
            Route::delete('/agreements/{agreement}', [ServiceAgreementController::class, 'destroy'])->name('agreements.destroy');
        });
        Route::get('/suppliers', [ServiceCenterController::class, 'index'])->name('centers.index');
        Route::post('/suppliers/outside', [ServiceCenterController::class, 'outside'])->name('centers.outside');
        Route::post('/suppliers/{center}/connect', [ServiceCenterController::class, 'connect'])->name('centers.connect');
        Route::put('/service-links/{link}/parts', [ServiceCenterController::class, 'parts'])->name('centers.parts');
        Route::post('/service-links/{link}/end', [ServiceCenterController::class, 'end'])->name('centers.end');
        Route::get('/tickets', [TicketController::class, 'index'])->name('tickets.index');
        Route::post('/tickets', [TicketController::class, 'store'])->name('tickets.store');
        Route::get('/tickets/{ticket}', [TicketController::class, 'show'])->name('tickets.show');
        Route::post('/tickets/{ticket}/take', [TicketController::class, 'take'])->name('tickets.take');
        Route::post('/tickets/{ticket}/assign', [TicketController::class, 'assign'])->name('tickets.assign');
        Route::post('/tickets/{ticket}/status', [TicketController::class, 'status'])->name('tickets.status');
        Route::post('/tickets/{ticket}/comment', [TicketController::class, 'comment'])->name('tickets.comment');
        Route::post('/tickets/{ticket}/issue', [TicketController::class, 'issue'])->name('tickets.issue');
        Route::post('/tickets/{ticket}/service', [TicketController::class, 'service'])->name('tickets.service');
        Route::get('/service', [ServiceRequestController::class, 'index'])->name('service.index');
        Route::get('/service/create', [ServiceRequestController::class, 'create'])->name('service.create');
        Route::post('/service', [ServiceRequestController::class, 'store'])->name('service.store');
        Route::get('/service/{serviceRequest}', [ServiceRequestController::class, 'show'])->name('service.show');
        Route::post('/service/{serviceRequest}/action', [ServiceRequestController::class, 'action'])->name('service.action');
        Route::get('/repairs', [RepairController::class, 'index'])->name('repairs.index');
        Route::post('/repairs/links/{link}', [RepairController::class, 'link'])->name('repairs.link');
        Route::get('/coverage', [CoverageController::class, 'index'])->name('coverage.index');
        Route::put('/coverage/profile', [CoverageController::class, 'profile'])->name('coverage.profile');
        Route::post('/coverage', [CoverageController::class, 'store'])->name('coverage.store');
        Route::delete('/coverage/{coverage}', [CoverageController::class, 'destroy'])->name('coverage.destroy');

        // Periodic maintenance tests (module 09).
        Route::get('/maintenance', [MaintenanceController::class, 'index'])->name('maintenance.index');
        Route::get('/maintenance/run/{asset}/{template}', [MaintenanceController::class, 'create'])->name('maintenance.create');
        Route::post('/maintenance/run/{asset}/{template}', [MaintenanceController::class, 'store'])->name('maintenance.store');
        Route::get('/maintenance/reports/{report}', [MaintenanceController::class, 'report'])->name('maintenance.report');
        Route::get('/maintenance/photos/{result}', [MaintenanceController::class, 'photo'])->name('maintenance.photo');
        Route::post('/maintenance/readings/{asset}', [MaintenanceController::class, 'reading'])->name('maintenance.reading');
        Route::get('/maintenance/templates', [MaintenanceTemplateController::class, 'index'])->name('mtemplates.index');
        Route::get('/maintenance/templates/create', [MaintenanceTemplateController::class, 'create'])->name('mtemplates.create');
        Route::post('/maintenance/templates', [MaintenanceTemplateController::class, 'store'])->name('mtemplates.store');
        Route::get('/maintenance/templates/{template}/edit', [MaintenanceTemplateController::class, 'edit'])->name('mtemplates.edit');
        Route::put('/maintenance/templates/{template}', [MaintenanceTemplateController::class, 'update'])->name('mtemplates.update');
        Route::delete('/maintenance/templates/{template}', [MaintenanceTemplateController::class, 'destroy'])->name('mtemplates.destroy');
        Route::get('/maintenance/templates/{template}/performers', [MaintenanceTemplateController::class, 'performers'])->name('mtemplates.performers');
        Route::put('/maintenance/templates/{template}/performers', [MaintenanceTemplateController::class, 'savePerformers'])->name('mtemplates.performers.save');
        Route::post('/maintenance/templates/{template}/clone', [MaintenanceTemplateController::class, 'clone'])->name('mtemplates.clone');
        Route::post('/maintenance/templates/{template}/toggle', [MaintenanceTemplateController::class, 'toggle'])->name('mtemplates.toggle');

        Route::get('/catalog', [CatalogController::class, 'index'])->name('catalog.index');
        Route::post('/catalog', [CatalogController::class, 'store'])->name('catalog.store');
        Route::get('/catalog/{product}/devices', [CatalogController::class, 'devices'])->name('catalog.devices');
        Route::put('/catalog/{product}', [CatalogController::class, 'update'])->name('catalog.update');
        Route::delete('/catalog/{product}', [CatalogController::class, 'destroy'])->name('catalog.destroy');

        // Locations: warehouses and branches (one table, one page).
        Route::get('/locations', [LocationController::class, 'index'])->name('locations.index');
        Route::post('/locations', [LocationController::class, 'store'])->name('locations.store');
        Route::get('/locations/{location}', [LocationController::class, 'show'])->name('locations.show');
        Route::get('/locations/{location}/codes', [AreaController::class, 'codes'])->name('locations.codes');
        // What a place's QR code opens: the place, its responsible person and its devices.
        Route::get('/p/{code}', [PlaceController::class, 'show'])->name('places.show');
        Route::put('/locations/{location}', [LocationController::class, 'update'])->name('locations.update');
        Route::delete('/locations/{location}', [LocationController::class, 'destroy'])->name('locations.destroy');
        // Areas and spots inside a branch (on the location's page).
        Route::middleware('can:branches.manage')->group(function () {
            Route::post('/branches/{branch}/areas', [AreaController::class, 'store'])->name('areas.store');
            Route::put('/areas/{area}', [AreaController::class, 'update'])->name('areas.update');
            Route::delete('/areas/{area}', [AreaController::class, 'destroy'])->name('areas.destroy');
            Route::post('/branches/{branch}/spots', [AreaController::class, 'storeSpot'])->name('spots.store');
            Route::put('/spots/{spot}', [AreaController::class, 'updateSpot'])->name('spots.update');
            Route::delete('/spots/{spot}', [AreaController::class, 'destroySpot'])->name('spots.destroy');
        });
        Route::redirect('/warehouses', '/locations?type=warehouse');

        // Employees and their badges (a badge confirms handovers, so only administrators see the codes).
        Route::middleware('can:employees.manage')->group(function () {
            Route::get('/employees', [EmployeeController::class, 'index'])->name('employees.index');
            Route::get('/employees/badges', [EmployeeController::class, 'badges'])->name('employees.badges');
            Route::post('/employees', [EmployeeController::class, 'store'])->name('employees.store');
            Route::put('/employees/{employee}', [EmployeeController::class, 'update'])->name('employees.update');
            Route::delete('/employees/{employee}', [EmployeeController::class, 'deactivate'])->name('employees.deactivate'); // nobody is deleted
            Route::post('/employees/{employee}/activate', [EmployeeController::class, 'activate'])->name('employees.activate');
            Route::post('/employees/{employee}/badge', [EmployeeController::class, 'renewBadge'])->name('employees.badge');
        });

        // Users and roles: the owner and admins (config/ventory.php → permissions).
        Route::middleware('can:team.manage')->group(function () {
            Route::get('/users', [TeamController::class, 'index'])->name('users.index');
            Route::post('/users', [TeamController::class, 'store'])->name('users.store');
            Route::put('/users/{user}', [TeamController::class, 'update'])->name('users.update');
            Route::delete('/users/{user}', [TeamController::class, 'deactivate'])->name('users.deactivate'); // nobody is deleted
            Route::post('/users/{user}/activate', [TeamController::class, 'activate'])->name('users.activate');
        });
    });
});

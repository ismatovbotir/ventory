<?php

namespace App\Support;

use App\Models\Asset;
use App\Models\AssetMovement;
use App\Models\Branch;
use App\Models\Brand;
use App\Models\Category;
use App\Models\City;
use App\Models\Company;
use App\Models\Consumable;
use App\Models\CounterReading;
use App\Models\Employee;
use App\Models\Handover;
use App\Models\Holding;
use App\Models\Location;
use App\Models\MaintenancePerformer;
use App\Models\MaintenanceTemplate;
use App\Models\Product;
use App\Models\Role;
use App\Models\Sale;
use App\Models\ServiceAgreement;
use App\Models\ServiceAgreementLine;
use App\Models\ServiceCoverage;
use App\Models\ServiceLink;
use App\Models\ServiceProfile;
use App\Models\Spot;
use App\Models\Unit;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\ConsumableService;
use App\Services\HandoverService;
use App\Services\SaleService;
use App\Services\ServiceRequestService;
use App\Services\StockService;
use Illuminate\Support\Facades\DB;

/**
 * Test companies for local development, each with an owner and a staff
 * member (password "password"): a retail chain, a service center, and an
 * equipment seller that also repairs (two types at once). Used by DevCompanySeeder
 * and by the development role switcher. Never used outside APP_ENV=local.
 */
class DevCompanies
{
    public const PASSWORD = 'password';

    /** key => types, company, owner and staff. Values are test data. */
    public const COMPANIES = [
        'retail' => [
            'types' => ['retail'],
            'holding' => 'SavdoMart',
            'company' => ['name' => 'SavdoMart MChJ', 'tax_id' => '300000001', 'phone' => '+998 71 200 00 00', 'email' => 'info@savdomart.test', 'district' => 'Chilonzor tumani, 1-mavze', 'brand' => 'SavdoMart', 'map_url' => 'https://yandex.uz/maps/?pt=69.2034,41.2856&z=17', 'location' => ['lat' => 41.2856, 'lng' => 69.2034]],
            'owner' => ['name' => 'Sardor Nazarov', 'email' => 'owner@ventory.local', 'phone' => '+998 90 000 00 01'],
            'staff' => ['name' => 'Dilnoza Rahimova', 'email' => 'staff@ventory.local', 'phone' => '+998 90 000 00 02', 'role' => 'warehouse'],
            'branch' => 'SavdoMart Chilonzor',
        ],
        'service' => [
            'types' => ['supplier'],
            'approved' => ['services' => 'active'], // the super admin approved its service
            'holding' => 'TexServis',
            'company' => ['name' => 'TexServis MChJ', 'tax_id' => '300000002', 'phone' => '+998 71 200 00 10', 'email' => 'info@texservis.test', 'district' => 'Yunusobod tumani, 4-mavze', 'brand' => 'TexServis', 'map_url' => 'https://yandex.uz/maps/?pt=69.2870,41.3650&z=17', 'location' => ['lat' => 41.3650, 'lng' => 69.2870]],
            'owner' => ['name' => 'Bekzod Usmonov', 'email' => 'service@ventory.local', 'phone' => '+998 90 000 00 11'],
            'staff' => ['name' => 'Jasur Aliyev', 'email' => 'service-staff@ventory.local', 'phone' => '+998 90 000 00 12', 'role' => 'technician'],
            'branch' => 'TexServis Yunusobod',
        ],
        'seller' => [
            'types' => ['supplier'],
            'approved' => ['sells' => 'active'], // the super admin approved its selling
            'holding' => 'POS Market',
            'company' => ['name' => 'POS Market MChJ', 'tax_id' => '300000003', 'phone' => '+998 71 200 00 20', 'email' => 'info@posmarket.test', 'district' => 'Mirzo Ulugʻbek tumani, Buyuk Ipak yoʻli 10', 'brand' => 'POS Market', 'map_url' => 'https://yandex.uz/maps/?pt=69.3350,41.3260&z=17', 'location' => ['lat' => 41.3260, 'lng' => 69.3350]],
            'owner' => ['name' => 'Aziza Karimova', 'email' => 'seller@ventory.local', 'phone' => '+998 90 000 00 21'],
            'staff' => ['name' => 'Otabek Yusupov', 'email' => 'seller-staff@ventory.local', 'phone' => '+998 90 000 00 22', 'role' => 'admin'],
            'branch' => 'POS Market showroom',
        ],
    ];

    /** Creates (or finds) a test company with its users. Safe to run again. */
    public static function ensure(string $key): Holding
    {
        // Runs while another company's user may be signed in (role switcher).
        return Tenant::asSystem(fn () => self::create($key));
    }

    private static function create(string $key): Holding
    {
        $data = self::COMPANIES[$key];

        // Found by its owner: saving the company profile renames the holding.
        $holding = User::where('email', $data['owner']['email'])->first()?->holding
            ?? Holding::create([
                'name' => $data['holding'],
                'types' => $data['types'],
                'status' => Holding::ACTIVE,
                'approved_at' => now(),
            ] + ($data['approved'] ?? []));

        $owner = self::user($data['owner'], Role::OWNER, $holding);
        self::user($data['staff'], $data['staff']['role'], $holding);

        // Profile in Tashkent (system directories), approved: approval adds the head office branch.
        $city = City::where('en', 'Tashkent')->first();

        $address = Address::compose($city?->region_id, $city?->id, $data['company']['district']);
        Company::withoutGlobalScope('tenant')->firstOrCreate(['holding_id' => $holding->id], $data['company'] + [
            'address' => $address,
            'user_id' => $owner->id,
            'region_id' => $city?->region_id,
            'city_id' => $city?->id,
        ]);

        $holding->approve();

        // A branch, so lists and branch staff have something to show.
        if ($city && ! Branch::withoutGlobalScope('tenant')->where('holding_id', $holding->id)->where('name', $data['branch'])->exists()) {
            Branch::withoutGlobalScope('tenant')->create([
                'holding_id' => $holding->id,
                'name' => $data['branch'],
                'region_id' => $city->region_id,
                'city_id' => $city->id,
                'district' => $data['company']['district'],
                'address' => $address,
                'location' => $data['company']['location'],
            ]);
        }

        self::stock($holding, $owner, $key);

        return $holding;
    }

    /** A warehouse, a few models and devices, so the stock pages have data. Once per company. */
    private static function stock(Holding $holding, User $owner, string $key): void
    {
        $tashkent = City::where('en', 'Tashkent')->first();

        if (! $tashkent || Product::where('holding_id', $holding->id)->exists()) {
            return;
        }

        $warehouse = Location::centralFor($holding->id); // created by approve()
        $warehouse->update(['area' => 120]);

        $models = [
            ['ATOL 30F', 'Cash register', 'Atol', '30F'],
            ['Honeywell Voyager 1450g', 'Barcode scanner', 'Honeywell', '1450G'],
            ['CAS PR-15', 'Scale', 'CAS', 'PR-15'],
        ];

        $stock = app(StockService::class);
        $branch = Branch::where('holding_id', $holding->id)->orderBy('name')->first();
        $prefix = strtoupper(substr($key, 0, 2));

        $spots = $branch ? collect(['Kassa 1', 'Kassa 2', 'Back office'])
            ->map(fn ($name) => Spot::create(['holding_id' => $holding->id, 'branch_id' => $branch->id, 'name' => $name])) : collect();

        $keeper = Employee::where('holding_id', $holding->id)->where('name', self::COMPANIES[$key]['staff']['name'])->first();
        // A cashier has no login, only a badge.
        Employee::create(['holding_id' => $holding->id, 'name' => 'Malika Karimova', 'position' => 'Kassir', 'location_id' => $branch?->id]);
        if ($branch) {
            $branch->mainArea()->update(['size' => 450, 'employee_id' => $keeper?->id]);
        }

        $created = collect();
        foreach ($models as $i => [$name, $category, $brand, $part]) {
            $product = Product::create([
                'holding_id' => $holding->id,
                'name' => $name,
                'category_id' => Category::where('en', $category)->value('id') ?? Category::value('id'),
                'brand_id' => Brand::where('name', $brand)->value('id'),
                'part_number' => $part,
                'user_id' => $owner->id,
            ]);

            $created->push($product);
            if (! $holding->keepsStock()) {
                continue; // a supplier's models are products: serials only in its sales
            }
            $serials = array_map(fn ($n) => sprintf('%s%d%05d', $prefix, $i + 1, $n), range(1, 4));
            $units = $stock->receive($warehouse, $product, $serials, [
                'purchase_date' => today()->subMonths(3)->toDateString(),
                'warranty_until' => today()->addYears(2)->toDateString(),
                'supplier' => 'POS Market',
            ], $owner);

            if ($branch) {
                // Installed 45 days ago: one of them is verified, the other shows in "not verified for 30+ days".
                foreach ($units->take(2)->values() as $n => $unit) {
                    $stock->move(collect([$unit]), AssetMovement::ISSUE, [
                        'branch_id' => $branch->id,
                        'spot_id' => $spots[$n]->id,
                        'installed_at' => today()->subDays(45)->toDateString(),
                    ], $owner);
                }
                $stock->verify(collect([$units->first()->fresh()]), $owner);

                // Print head km on the first cash register: two readings, so the next test date can be predicted.
                if ($i === 0) {
                    foreach ([[20, 10], [2, 18]] as [$daysAgo, $km]) {
                        (new CounterReading)->forceFill([
                            'holding_id' => $holding->id, 'asset_id' => $units->first()->id, 'value' => $km,
                            'user_id' => $owner->id, 'created_at' => now()->subDays($daysAgo),
                        ])->save();
                    }
                }
            }
        }

        // The staff member took the installed devices.
        $installed = Asset::where('holding_id', $holding->id)->where('status', Asset::INSTALLED)->pluck('id');
        if ($keeper && $installed->isNotEmpty()) {
            $handovers = app(HandoverService::class);
            $handovers->create(['type' => Handover::ASSIGN, 'employee_id' => $keeper->id, 'items' => $installed->map(fn ($id) => ['asset_id' => $id])->all()], $owner);
        }

        self::consumables($holding, $owner, $warehouse, $branch, $created);
    }

    /** Demo consumables: thermal paper used at the branch, and a label roll below its minimum. */
    private static function consumables(Holding $holding, User $owner, Warehouse $warehouse, ?Branch $branch, $products): void
    {
        $service = app(ConsumableService::class);
        $items = [
            ['Thermal paper 57 mm × 40 m', 'roll', 100, 300, 'ATOL 30F', ['type' => 'receipt', 'width_mm' => 57, 'length_m' => 40]],
            ['Label roll 58 × 40 mm', 'roll', 50, 40, null, ['type' => 'label', 'width_mm' => 58, 'height_mm' => 40, 'per_roll' => 700]],
        ];

        foreach ($items as [$name, $unit, $min, $received, $fits, $size]) {
            $item = Consumable::create(['holding_id' => $holding->id, 'name' => $name, 'unit_id' => Unit::where('en', $unit)->value('id') ?? Unit::value('id'), 'min_stock' => $min, 'user_id' => $owner->id] + $size);
            if ($fits) {
                $item->update(['category_id' => $products->firstWhere('name', $fits)?->category_id]);
            }
            $service->receive($item, $warehouse, $received, $owner, ['supplier' => 'POS Market']);
            if ($branch && $fits) {
                $service->issue($item, $warehouse, $branch, 24, $owner);
            }
        }
    }

    /** A sale from the supplier POS Market that waits for the retail chain. Once. */
    public static function saleDemo(): void
    {
        Tenant::asSystem(function () {
            $seller = User::where('email', self::COMPANIES['seller']['owner']['email'])->first();
            $product = $seller ? Product::where('holding_id', $seller->holding_id)->orderBy('name')->first() : null;
            if (! $product || Sale::where('holding_id', $seller->holding_id)->exists()) {
                return;
            }
            $paper = Consumable::where('holding_id', $seller->holding_id)->orderBy('name')->first();
            $retail = User::where('email', self::COMPANIES['retail']['owner']['email'])->firstOrFail();
            // One connection for service and sales: the chain is connected to POS Market too.
            ServiceLink::firstOrCreate(['holding_id' => $retail->holding_id, 'center_holding_id' => $seller->holding_id], ['status' => ServiceLink::ACTIVE, 'user_id' => $retail->id]);
            $sales = app(SaleService::class);
            $sales->send($sales->save(null, [
                'buyer_id' => $retail->holding_id, 'date' => today(), 'warranty_until' => today()->addYear(),
                'lines' => array_map(fn ($n) => ['product_id' => $product->id, 'serial' => 'DEMO-'.$n, 'price' => 3500000], [1, 2, 3]),
                'goods' => $paper ? [['consumable_id' => $paper->id, 'quantity' => 50, 'price' => 9000]] : [],
            ], $seller), $seller);
        });
    }

    /** Key of the test company a user belongs to, or null. */
    /**
     * Service demo once all companies exist: TexServis and POS Market declare
     * what they repair (checked, with levels); SavdoMart is connected to
     * TexServis (maintenance allowed at the head office) with one repair on the way.
     */
    public static function serviceDemo(): void
    {
        Tenant::asSystem(function () {
            $retail = self::ensure('retail');
            $center = self::ensure('service');
            $seller = self::ensure('seller');
            if (ServiceLink::where('holding_id', $retail->id)->where('center_holding_id', $center->id)->exists()) {
                return;
            }

            $tashkent = City::where('en', 'Tashkent')->value('region_id');
            $admin = User::whereNull('holding_id')->first();
            $levels = [
                [$center, 'Cash register', 'Atol', ServiceCoverage::AUTHORIZED], [$center, 'Scale', null, ServiceCoverage::CERTIFIED],
                [$center, 'Barcode scanner', null, ServiceCoverage::DECLARED], [$seller, 'Cash register', null, ServiceCoverage::BASIC],
                [$seller, 'Barcode scanner', 'Honeywell', ServiceCoverage::CERTIFIED],
            ];
            foreach ($levels as [$holding, $category, $brand, $level]) {
                $checked = $level !== ServiceCoverage::DECLARED;
                ServiceCoverage::create([
                    'holding_id' => $holding->id, 'category_id' => Category::where('en', $category)->value('id'),
                    'brand_id' => $brand ? Brand::where('name', $brand)->value('id') : null, 'level' => $level,
                    'checked_by' => $checked ? $admin?->id : null, 'checked_at' => $checked ? now() : null,
                ]);
            }
            foreach ([$center, $seller] as $holding) {
                ServiceProfile::create(['holding_id' => $holding->id, 'hours' => 'Mon–Sat 9:00–18:00']);
                DB::table('service_regions')->insert(['holding_id' => $holding->id, 'region_id' => $tashkent]);
            }

            $owner = User::where('email', self::COMPANIES['retail']['owner']['email'])->first();
            $link = ServiceLink::create(['holding_id' => $retail->id, 'center_holding_id' => $center->id, 'status' => ServiceLink::ACTIVE, 'user_id' => $owner->id]);
            // The receipt printer and cash register test, and repairs, by agreement for a year.
            $template = MaintenanceTemplate::whereNull('holding_id')->whereHas('categories', fn ($q) => $q->where('en', 'Cash register'))->first();
            $register = Product::where('holding_id', $retail->id)->whereHas('category', fn ($q) => $q->where('en', 'Cash register'))->first();
            if ($template && $register) {
                $agreement = ServiceAgreement::create(['holding_id' => $retail->id, 'service_link_id' => $link->id, 'center_holding_id' => $center->id, 'state' => ServiceAgreement::ACCEPTED,
                    'number' => '1', 'starts_on' => today(), 'ends_on' => today()->addYear(), 'accepted_at' => now(), 'user_id' => $owner->id]);
                $line = ['product_id' => $register->id, 'model' => $register->name, 'quantity' => 1, 'offered' => true];
                $agreement->lines()->createMany([
                    $line + ['service' => ServiceAgreementLine::MAINTENANCE, 'maintenance_template_id' => $template->id, 'price' => 50000],
                    $line + ['service' => ServiceAgreementLine::REPAIR, 'price' => 150000],
                ]);
                MaintenancePerformer::create(['holding_id' => $retail->id, 'maintenance_template_id' => $template->id, 'service_agreement_id' => $agreement->id, 'user_id' => $owner->id]);
            }

            $asset = Asset::where('holding_id', $retail->id)->where('status', Asset::FAULTY)->first()
                ?? Asset::where('holding_id', $retail->id)->where('status', Asset::IN_WH)->first();
            if ($asset) {
                $service = app(ServiceRequestService::class);
                $request = $service->create($asset, $link, 'Does not print receipts, paper jams.', false, $owner);
                $service->send($request, $owner);
            }
        });
    }

    public static function keyOf(?Holding $holding): ?string
    {
        if (! $holding) {
            return null;
        }

        $emails = $holding->users()->pluck('email')->all();

        foreach (self::COMPANIES as $key => $data) {
            if (in_array($data['owner']['email'], $emails, true)) {
                return $key;
            }
        }

        return null;
    }

    /** The owner or staff user of a test company. */
    public static function userFor(string $key, string $role): User
    {
        $holding = self::ensure($key);

        return User::where('email', self::COMPANIES[$key][$role === 'owner' ? 'owner' : 'staff']['email'])
            ->where('holding_id', $holding->id)
            ->firstOrFail();
    }

    private static function user(array $data, string $role, Holding $holding): User
    {
        return User::firstOrCreate(['email' => $data['email']], [
            'name' => $data['name'],
            'phone' => $data['phone'],
            'password' => self::PASSWORD,
            'role_id' => Role::idFor($role),
            'holding_id' => $holding->id,
            'email_verified_at' => now(),
        ]);
    }
}

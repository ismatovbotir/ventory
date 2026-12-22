<?php

namespace Tests\Feature;

use App\Models\Asset;
use App\Models\AssetMovement;
use App\Models\Branch;
use App\Models\Category;
use App\Models\CounterReading;
use App\Models\Holding;
use App\Models\PartReplacement;
use App\Models\Product;
use App\Models\Region;
use App\Models\Role;
use App\Models\ServiceLink;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\SparePartService;
use App\Support\Tenant;
use Database\Seeders\DirectorySeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use LogicException;
use Tests\TestCase;

/** Spare parts are catalog items of type "part"; their units are assets. */
class SparePartsTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private Warehouse $central;

    private Warehouse $north;

    private Product $printer;

    private Product $head;

    private Asset $device;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DirectorySeeder::class);
        $this->owner = User::factory()->create();
        $this->actingAs($this->owner)->withSession(['locale' => 'en']);

        $regions = Region::orderBy('id')->take(2)->pluck('id');
        $this->central = Warehouse::create(['name' => 'Central', 'region_id' => $regions[0]]);
        $this->north = Warehouse::create(['name' => 'North', 'region_id' => $regions[1]]);
        $branch = Branch::create(['name' => 'Chilonzor', 'region_id' => $regions[0]]);
        $printers = Category::whereNull('parent_id')->orderBy('id')->first();
        $this->printer = Product::create(['name' => 'Xprinter XP-365B', 'category_id' => $printers->id]);

        // The spare part's category is the equipment category it fits.
        $this->post('/catalog', [
            'type' => 'part', 'name' => 'Print head 203 dpi', 'category_id' => $printers->id, 'part_number' => 'PH-365',
            'price' => 450000, 'warranty_months' => 6, 'resets_counter' => 1, 'min_stock' => 2,
        ])->assertSessionHasNoErrors();
        $this->head = Product::where('name', 'Print head 203 dpi')->sole();

        $this->receive([['product_id' => $this->printer->id, 'serial' => 'XP1']]);
        $this->device = Asset::where('serial', 'XP1')->sole();
        $this->from('/stock')->post('/stock/move', ['assets' => [$this->device->id], 'action' => 'issue', 'branch_id' => $branch->id])->assertSessionHasNoErrors();
    }

    private function receive(array $lines)
    {
        return $this->post('/stock/receive', ['date' => today()->toDateString(), 'warehouse_id' => $this->central->id, 'supplier_inn' => '305123456', 'invoice_number' => 'INV-1', 'lines' => $lines, 'confirm' => 1])
            ->assertSessionHasNoErrors();
    }

    private function heads(string ...$serials): void
    {
        $this->receive(array_map(fn ($s) => ['product_id' => $this->head->id, 'serial' => $s], $serials));
    }

    private function part(string $serial): Asset
    {
        return Asset::where('serial', $serial)->sole();
    }

    private function replace(array $data)
    {
        return $this->post("/stock/{$this->device->id}/replace", $data + ['reason' => 'wear', 'replaced_at' => today()->toDateString()]);
    }

    public function test_spare_part_is_a_catalog_item_received_like_a_device(): void
    {
        $this->assertTrue($this->head->isPart());
        $this->assertSame([true, 6, 2, '450000.00'], [$this->head->resets_counter, $this->head->warranty_months, $this->head->min_stock, $this->head->price]);
        $this->heads('h-1');
        $this->assertSame(Asset::IN_WH, $this->part('H-1')->status);

        // The catalog shows the type, filters by it, and marks stock below the minimum.
        $this->get('/catalog')->assertOk()->assertSee(__('Spare part'))->assertSee(__('Below the minimum: :min', ['min' => 2]));
        $this->get('/catalog?type=part')->assertSee('Print head 203 dpi')->assertDontSee('Xprinter XP-365B');
        $this->get('/catalog?type=equipment')->assertSee('Xprinter XP-365B')->assertDontSee('Print head 203 dpi');

        // Equipment drops the part fields; the type can't change once units exist.
        $this->put('/catalog/'.$this->printer->id, ['type' => 'equipment', 'name' => 'Xprinter XP-365B', 'category_id' => $this->printer->category_id, 'price' => 5])
            ->assertSessionHasNoErrors();
        $this->assertNull($this->printer->fresh()->price);
        $this->put('/catalog/'.$this->head->id, ['type' => 'equipment', 'name' => 'Print head 203 dpi', 'category_id' => $this->head->category_id])
            ->assertSessionHasErrors('type');
    }

    public function test_replacement_fits_a_unit_and_keeps_the_removed_part_as_faulty(): void
    {
        $this->heads('H-1', 'H-2');
        CounterReading::create(['holding_id' => $this->owner->holding_id, 'asset_id' => $this->device->id, 'value' => 48, 'user_id' => $this->owner->id]);

        $this->get("/stock/{$this->device->id}/replace")->assertOk()->assertSee('H-1 · ');
        $this->replace(['new_part_id' => $this->part('H-1')->id, 'old_serial' => 'old-77', 'removed' => 'faulty', 'old_warehouse_id' => $this->north->id])
            ->assertSessionHasNoErrors()->assertRedirect("/stock/{$this->device->id}");

        $new = $this->part('H-1');
        $this->assertSame([Asset::FITTED, $this->device->id, null], [$new->status, $new->parent_id, $new->warehouse_id]);
        $this->assertSame(today()->addMonths(6)->toDateString(), $new->warranty_until->toDateString());
        $old = $this->part('OLD-77');
        $this->assertSame([Asset::FAULTY, $this->north->id, $this->head->id], [$old->status, $old->warehouse_id, $old->product_id]);

        $r = PartReplacement::sole();
        $this->assertSame(['Print head 203 dpi', 'PH-365', 'OLD-77', 'H-1', '450000.00', 'wear'], [$r->part_name, $r->part_number, $r->old_serial, $r->new_serial, $r->cost, $r->reason]);
        $this->assertTrue((bool) CounterReading::latest('id')->first()->is_reset);
        $this->assertSame(3, AssetMovement::where('type', AssetMovement::PART)->count()); // device, new part, old part
        $this->get("/stock/{$this->device->id}")->assertOk()->assertSee(__('Replaced parts'))->assertSee('OLD-77');
        $this->get('/parts')->assertOk()->assertSee('Print head 203 dpi')->assertSee('450 000');

        // The next replacement removes H-1 (fitted in the device) and writes it off.
        $this->replace(['new_part_id' => $this->part('H-2')->id, 'old_serial' => 'H-1', 'removed' => 'scrapped'])->assertSessionHasNoErrors();
        $this->assertSame([Asset::WRITTEN_OFF, null], [$this->part('H-1')->status, $this->part('H-1')->parent_id]);
        $this->assertSame(Asset::FITTED, $this->part('H-2')->status);

        // A fitted unit can't be fitted again; replacements are immutable.
        $this->replace(['new_part_id' => $this->part('H-2')->id])->assertSessionHasErrors('new_part_id');
        $this->expectException(LogicException::class);
        PartReplacement::first()->update(['cost' => 1]);
    }

    public function test_parts_must_fit_the_device_category(): void
    {
        $other = Category::whereNull('parent_id')->orderByDesc('id')->first();
        $belt = Product::create(['type' => 'part', 'name' => 'Scale belt', 'category_id' => $other->id]);
        $this->receive([['product_id' => $belt->id, 'serial' => 'B-1']]);

        $this->get("/stock/{$this->device->id}/replace")->assertOk()->assertDontSee('B-1 · ');
        $this->replace(['part_id' => $belt->id, 'part_name' => ''])->assertSessionHasErrors('part_id');
        $this->replace(['new_part_id' => $this->part('B-1')->id])->assertSessionHasErrors('part_id');
        // A part of the parent category fits devices in its subcategories.
        $child = Category::where('parent_id', $this->printer->category_id)->first();
        if ($child) {
            $this->printer->update(['category_id' => $child->id]);
            $this->assertTrue($this->head->fitsModel($this->printer->fresh()));
        }
    }

    public function test_part_bought_separately_and_warranty_reminder(): void
    {
        $this->replace(['part_name' => 'Platen roller', 'new_serial' => 'pr-1', 'cost' => 90000, 'warranty_months' => 1,
            'reason' => 'failure', 'replaced_at' => today()->subDays(10)->toDateString()])->assertSessionHasNoErrors();
        $r = PartReplacement::sole();
        $this->assertNull($r->part_product_id);
        $this->assertTrue($r->warrantyEndsSoon());

        $this->get('/parts?warranty=1')->assertOk()->assertSee('Platen roller')->assertSee(__('Part warranty ends within 30 days: :count.', ['count' => 1]));
        $this->get('/home')->assertSee(__('Part warranty ends within 30 days: :count.', ['count' => 1]));

        // Keeping a removed part needs a catalog spare part; a name is required.
        $this->replace(['part_name' => 'Roller', 'removed' => 'faulty'])->assertSessionHasErrors('removed');
        $this->replace([])->assertSessionHasErrors('part_name');
    }

    public function test_tenancy_and_permissions(): void
    {
        $other = User::factory()->create();
        $this->actingAs($other)->get("/stock/{$this->device->id}/replace")->assertNotFound();
        $this->actingAs($other)->get("/catalog?edit={$this->head->id}")->assertDontSee('Print head 203 dpi');

        $viewer = User::factory()->role(Role::VIEWER)->create(['holding_id' => $this->owner->holding_id]);
        $this->actingAs($viewer)->get("/stock/{$this->device->id}/replace")->assertForbidden();
        $this->actingAs($viewer)->get("/stock/{$this->device->id}")->assertOk()->assertDontSee(route('parts.create', $this->device), false);
        $tech = User::factory()->role(Role::TECHNICIAN)->create(['holding_id' => $this->owner->holding_id]);
        $this->actingAs($tech)->get("/stock/{$this->device->id}/replace")->assertOk();

        // A spare part unit is not a device to fit parts into.
        $this->actingAs($this->owner);
        $this->heads('S-1');
        $this->get('/stock/'.$this->part('S-1')->id.'/replace')->assertNotFound();
    }

    public function test_service_center_uses_the_chains_parts_only_when_allowed(): void
    {
        $this->heads('C-1');
        $center = User::factory()->create();
        Holding::whereKey($center->holding_id)->update(['types' => ['supplier']]);
        $link = Tenant::asSystem(fn () => ServiceLink::create([
            'holding_id' => $this->owner->holding_id, 'center_holding_id' => $center->holding_id, 'status' => 'active', 'user_id' => $this->owner->id,
        ]));
        $service = app(SparePartService::class);
        $unit = $this->part('C-1');

        $this->actingAs($center);
        try {
            $service->replace($this->device, ['new_part_id' => $unit->id, 'reason' => 'failure'], $center, $link->fresh());
            $this->fail('Parts were used without permission.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('new_part_id', $e->errors());
        }

        $this->actingAs($this->owner)->put("/service-links/{$link->id}/parts", ['parts' => 1])->assertSessionHasNoErrors();
        $this->actingAs($center);
        $r = $service->replace($this->device, ['new_part_id' => $unit->id, 'old_serial' => 'worn', 'removed' => 'faulty', 'reason' => 'failure'], $center, $link->fresh());
        $this->assertSame($center->holding_id, $r->performer_holding_id);
        $this->actingAs($this->owner);
        $this->assertSame(Asset::FITTED, $unit->fresh()->status);
        // The removed part goes back to the warehouse the new one came from.
        $this->assertSame([Asset::FAULTY, $this->central->id], [$this->part('WORN')->status, $this->part('WORN')->warehouse_id]);
    }
}

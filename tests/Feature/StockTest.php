<?php

namespace Tests\Feature;

use App\Models\Asset;
use App\Models\AssetMovement;
use App\Models\Branch;
use App\Models\Brand;
use App\Models\Category;
use App\Models\Product;
use App\Models\Region;
use App\Models\Role;
use App\Models\StockReceipt;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\StockService;
use Database\Seeders\DirectorySeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use LogicException;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Writer\XLSX\Writer;
use Tests\TestCase;

class StockTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private Product $model;

    private Warehouse $central;

    private Warehouse $samarkand;

    private Branch $branch;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DirectorySeeder::class);

        $this->owner = User::factory()->create();
        $this->actingAs($this->owner);
        $region = Region::value('id');

        $this->model = Product::create(['name' => 'ATOL 30F', 'part_number' => '30F', 'category_id' => Category::where('en', 'Cash register')->value('id')]);
        $this->central = Warehouse::create(['name' => 'Central', 'region_id' => $region]);
        $this->samarkand = Warehouse::create(['name' => 'Samarkand', 'region_id' => $region]);
        $this->branch = Branch::create(['name' => 'Chilonzor', 'region_id' => $region]);
    }

    /** Save a receipt document into Central: one line per serial (or [serial, inventory number, price]). */
    private function receive(array $serials, array $extra = []): void
    {
        $this->post('/stock/receive', $extra + [
            'date' => today()->toDateString(), 'supplier_inn' => '305123456', 'invoice_number' => 'INV-1',
            'warehouse_id' => $this->central->id,
            'lines' => $this->lines($serials),
            'confirm' => 1,
        ])->assertSessionHasNoErrors()->assertRedirect();
    }

    /** Document lines: serial, or [serial, inventory number, price]; model = $product or the test model. */
    private function lines(array $units, ?Product $product = null): array
    {
        return array_map(fn ($u) => ['product_id' => ($product ?? $this->model)->id] + (is_array($u)
            ? ['serial' => $u[0], 'inventory' => $u[1] ?? null, 'price' => $u[2] ?? null]
            : ['serial' => $u]), $units);
    }

    private function doc(array $lines, array $extra = []): array
    {
        return $extra + ['date' => today()->toDateString(), 'warehouse_id' => $this->central->id, 'supplier_inn' => '305123456', 'invoice_number' => 'INV-1', 'lines' => $lines];
    }

    private function unit(string $serial): Asset
    {
        return Asset::where('serial', $serial)->sole();
    }

    private function move(array $serials, string $action, array $data = [])
    {
        return $this->from('/stock')->post('/stock/move', $data + [
            'assets' => array_map(fn ($s) => $this->unit($s)->id, $serials),
            'action' => $action,
        ]);
    }

    public function test_preview_marks_duplicates_and_existing_serials(): void
    {
        $this->receive(['A1']);

        $response = $this->post('/stock/receive', $this->doc($this->lines([' a2 ', 'A2', 'a1', 'A3'])))->assertOk()
            ->assertDontSee(__('Post: :count devices', ['count' => 4]));
        $lines = $this->formLines($response);
        $this->assertSame(['A2', 'A2', 'A1', 'A3'], array_column($lines, 'serial'));
        $this->assertSame(['', __('serial.duplicate'), __('serial.exists'), ''], array_column($lines, 'problem'));

        $this->assertSame(1, Asset::count());
    }

    public function test_receipt_document_with_header_and_lines(): void
    {
        $this->receive(['sn-1', 'SN-2', 'SN-3'], [
            'date' => '2026-12-01', 'warranty_until' => '2028-12-01', 'supplier_inn' => '305123456', 'invoice_number' => 'F-15',
        ]);

        $receipt = StockReceipt::sole();
        $this->assertSame([1, '2026-12-01', '305123456', 'F-15'], [$receipt->number, $receipt->date->toDateString(), $receipt->supplier_inn, $receipt->invoice_number]);
        $units = Asset::orderBy('serial')->get();
        $this->assertSame(['SN-1', 'SN-2', 'SN-3'], $units->pluck('serial')->all());
        // Inventory number = the unit's system ULID unless an ERP number was typed.
        $this->assertTrue($units->every(fn ($u) => $u->inventory_number === strtoupper($u->id) && Str::isUlid($u->id)));
        $this->assertTrue($units->every(fn ($u) => $u->status === Asset::IN_WH && $u->warehouse_id === $this->central->id && $u->receipt_id === $receipt->id));
        $this->assertNull($units[0]->purchase_price); // price is optional
        $this->assertSame('2026-12-01', $units[0]->purchase_date->toDateString());
        $this->assertSame('2028-12-01', $units[0]->warranty_until->toDateString());
        $this->assertSame(3, AssetMovement::where('type', 'receive')->count());
        $this->assertSame($this->owner->id, AssetMovement::value('user_id'));

        // The document page and the list.
        $this->get('/receipts')->assertOk()->assertSee('RC-000001')->assertSee('F-15');
        $this->get('/receipts/'.$receipt->id)->assertOk()->assertSee('SN-2')->assertSee(strtoupper($units[0]->id));
        $this->get('/stock/'.$units[0]->id)->assertSee('RC-000001');
    }

    public function test_erp_numbers_are_matched_by_serial_or_id(): void
    {
        $this->receive(['E1', 'E2']);
        $one = $this->unit('E1');
        $two = $this->unit('E2');

        $this->get('/stock/erp')->assertOk()->assertSee(__('Recently matched'));
        $this->get('/stock/erp?q=e1')->assertOk()->assertSee($one->inventory_number)->assertDontSee($two->inventory_number);
        $this->get('/stock/erp?q='.$two->id)->assertOk()->assertSee($two->inventory_number);
        $this->get('/stock/erp?q=NOPE')->assertOk()->assertSee(__('No device found for :code.', ['code' => 'NOPE']));

        $this->put('/stock/erp/'.$one->id, ['erp_number' => ' 0001234 '])->assertRedirect('/stock/erp');
        $this->assertSame('0001234', $one->fresh()->erp_number);
        $this->assertSame($one->inventory_number, $one->fresh()->inventory_number); // kept next to it, not replaced
        $this->assertSame('— → 0001234', AssetMovement::where('asset_id', $one->id)->where('type', AssetMovement::ERP)->sole()->comment);

        // Unique per company; found by it everywhere; can be cleared.
        $this->from('/stock/erp?q=E2')->put('/stock/erp/'.$two->id, ['erp_number' => '0001234'])->assertSessionHasErrors('erp_number');
        $this->assertSame($one->id, Asset::identifiedBy('0001234')->sole()->id);
        $this->get('/stock?q=0001234')->assertOk()->assertSee($one->inventory_number)->assertDontSee($two->inventory_number);
        $this->get('/stock/'.$one->id)->assertOk()->assertSee('0001234');
        $this->get('/stock/erp')->assertSee('0001234');
        $this->put('/stock/erp/'.$one->id, ['erp_number' => '']);
        $this->assertNull($one->fresh()->erp_number);

        // Viewers can't; other companies' devices are 404.
        $viewer = User::factory()->role(Role::VIEWER)->create(['holding_id' => $this->owner->holding_id]);
        $this->actingAs($viewer)->get('/stock/erp')->assertForbidden();
        $this->actingAs($viewer)->put('/stock/erp/'.$two->id, ['erp_number' => 'X'])->assertForbidden();
        $this->actingAs(User::factory()->create())->put('/stock/erp/'.$two->id, ['erp_number' => 'X'])->assertNotFound();
        $this->assertNull($two->fresh()->erp_number);
    }

    public function test_receipt_is_a_draft_until_posted_and_locked_after(): void
    {
        $id = strtolower((string) Str::ulid());
        $lines = [['product_id' => $this->model->id, 'id' => $id, 'serial' => 'd1', 'price' => 100], ...$this->lines(['D2'])];

        // Save draft: a document without devices, editable.
        $this->post('/stock/receive', $this->doc($lines, ['save' => 'draft']))->assertSessionHasNoErrors()->assertRedirect();
        $receipt = StockReceipt::sole();
        $this->assertSame([StockReceipt::DRAFT, 2, 0], [$receipt->status, count($receipt->lines), Asset::count()]);
        $this->get('/receipts')->assertOk()->assertSee(__('receipt.draft'))->assertSee(route('receipts.edit', $receipt), false);
        $this->get('/receipts/'.$receipt->id)->assertOk()->assertSee('D1')->assertSee(__('Post'));
        $this->get('/receipts/'.$receipt->id.'/edit')->assertOk()->assertSee($receipt->code())->assertSee('"serial":"D1"', false);

        // Edit the draft: one line less, a new invoice.
        $this->put('/receipts/'.$receipt->id, $this->doc([$lines[0]], ['save' => 'draft', 'invoice_number' => 'INV-9']))->assertSessionHasNoErrors();
        $this->assertSame(['INV-9', 1], [$receipt->fresh()->invoice_number, count($receipt->fresh()->lines)]);

        // Without the supplier INN and invoice number a receipt can only be a draft.
        $this->put('/receipts/'.$receipt->id, $this->doc([$lines[0]], ['save' => 'post', 'invoice_number' => '']))->assertSessionHasErrors('invoice_number');
        $this->put('/receipts/'.$receipt->id, $this->doc([$lines[0]], ['save' => 'draft', 'supplier_inn' => '']))->assertSessionHasNoErrors();
        $this->post('/receipts/'.$receipt->id.'/post')->assertSessionHasErrors('supplier_inn');
        $this->assertSame([StockReceipt::DRAFT, 0], [$receipt->fresh()->status, Asset::count()]);
        $this->put('/receipts/'.$receipt->id, $this->doc([$lines[0]], ['save' => 'draft', 'invoice_number' => 'INV-9']))->assertSessionHasNoErrors();

        // Post: devices in stock with the draft's ids; then locked.
        $this->post('/receipts/'.$receipt->id.'/post')->assertSessionHasNoErrors()->assertRedirect();
        $this->assertSame(StockReceipt::POSTED, $receipt->fresh()->status);
        $this->assertSame(['D1', '100.00', 'INV-9'], [Asset::find($id)->serial, Asset::find($id)->purchase_price, Asset::find($id)->invoice_number]);
        $this->get('/receipts/'.$receipt->id.'/edit')->assertRedirect('/receipts/'.$receipt->id);
        $this->put('/receipts/'.$receipt->id, $this->doc($lines, ['save' => 'draft']))->assertSessionHasErrors('receipt');
        $this->delete('/receipts/'.$receipt->id)->assertForbidden();
        $this->get('/receipts')->assertDontSee(route('receipts.edit', $receipt), false)->assertSee('name="receipts[]" value="'.$receipt->id.'"', false);

        // Back to draft while untouched: the devices leave stock; posting again gives the same device.
        $this->post('/receipts/'.$receipt->id.'/unpost')->assertSessionHasNoErrors();
        $this->assertSame([StockReceipt::DRAFT, 0], [$receipt->fresh()->status, Asset::count()]);
        $this->assertSame([$id, 'D1', '100'], [$receipt->fresh()->lines[0]['id'], $receipt->fresh()->lines[0]['serial'], $receipt->fresh()->lines[0]['price']]);
        $this->post('/receipts/'.$receipt->id.'/post')->assertSessionHasNoErrors();
        $this->assertSame($receipt->id, Asset::find($id)->receipt_id);

        // Once a device was moved, the receipt stays posted: later changes are new documents.
        app(StockService::class)->move(collect([Asset::find($id)]), 'issue', ['branch_id' => $this->branch->id], $this->owner);
        $this->from('/receipts/'.$receipt->id)->post('/receipts/'.$receipt->id.'/unpost')->assertSessionHasErrors('receipt');
        $this->assertSame(StockReceipt::POSTED, $receipt->fresh()->status);

        // A draft can be deleted; viewers can't change receipts.
        $this->post('/stock/receive', $this->doc($this->lines(['D9']), ['save' => 'draft']));
        $draft = StockReceipt::where('status', 'draft')->sole();
        $viewer = User::factory()->role(Role::VIEWER)->create(['holding_id' => $this->owner->holding_id]);
        $this->actingAs($viewer)->post('/receipts/'.$draft->id.'/post')->assertForbidden();
        $this->actingAs($this->owner)->delete('/receipts/'.$draft->id)->assertRedirect('/receipts');
        $this->assertNull(StockReceipt::find($draft->id));
    }

    public function test_one_document_holds_several_models_with_own_numbers_and_prices(): void
    {
        $other = Product::create(['name' => 'CAS PR-15', 'category_id' => Category::value('id')]);
        $id = strtolower((string) Str::ulid());
        $lines = array_merge(
            $this->lines([['X1', 'SM-0001', 2500000], ['', null, 2500000]]),
            [['product_id' => $other->id, 'id' => $id, 'serial' => null]],
        );
        $this->post('/stock/receive', $this->doc($lines, ['confirm' => 1]))->assertSessionHasNoErrors()->assertRedirect();

        $this->assertSame(3, StockReceipt::sole()->assets()->count());
        $this->assertSame('SM-0001', $this->unit('X1')->inventory_number);
        $this->assertSame('2500000.00', $this->unit('X1')->purchase_price);
        $this->assertSame($other->id, Asset::find($id)->product_id); // the ULID from the form is the unit's id
        $this->assertSame(strtoupper($id), Asset::find($id)->inventory_number);
        $this->assertSame(2, Asset::whereNull('serial')->count());

        // A used number or system ID refuses the whole document; numbers go on per company.
        $this->post('/stock/receive', $this->doc($this->lines([['X2', 'SM-0001']]), ['confirm' => 1]))->assertSessionHasErrors('lines');
        $this->post('/stock/receive', $this->doc([['product_id' => $this->model->id, 'id' => $id]], ['confirm' => 1]))->assertSessionHasErrors('lines');
        $this->post('/stock/receive', $this->doc([], ['confirm' => 1]))->assertSessionHasErrors('lines');
        $this->assertSame(1, StockReceipt::count());
        $this->receive(['X3']);
        $this->assertSame(2, StockReceipt::max('number'));
    }

    public function test_receive_form_adds_lines_per_model(): void
    {
        $this->get('/stock/receive')->assertOk()->assertSee('id="add-lines"', false)->assertSee('name="date" value="'.today()->toDateString().'"', false);
        // The model is a text field with suggestions from the catalog; a chosen model is filled in.
        $this->get('/stock/receive?product_id='.$this->model->id)->assertOk()
            ->assertSee('list="add-product-list"', false)
            ->assertSee('value="'.e($this->model->name).'" data-id="'.$this->model->id.'"', false)
            ->assertSee('value="'.e($this->model->name).'">', false);
    }

    public function test_catalog_list_opens_a_new_receive_for_the_model(): void
    {
        // Models are ticked on the list; the button on top opens a receipt with one line per ticked model.
        $this->get('/catalog')->assertOk()->assertSee('name="products[]" value="'.$this->model->id.'"', false)
            ->assertSee('formaction="'.route('stock.create').'"', false)->assertSee('data-needs-pick disabled', false);
        $this->receive(['CT1']);
        $this->get('/catalog')->assertSee(route('stock.index', ['product' => $this->model->id, 'status' => 'in_wh']));
        $this->get('/stock/receive?products[]='.$this->model->id)->assertOk()->assertSee('["'.$this->model->id.'"]', false);

        // Add and edit use one modal; editing opens it filled in, closing goes back to the list.
        $this->get('/catalog')->assertSee('data-open-modal="model-modal"', false)->assertSee('id="model-modal"  hidden', false);
        $this->get('/catalog?edit='.$this->model->id)->assertSee('data-close-href="'.route('catalog.index').'"', false)
            ->assertSee('value="'.$this->model->name.'"', false)->assertSee(__('Edit model'));

        $viewer = User::factory()->staff()->create(['holding_id' => $this->owner->holding_id]);
        $this->actingAs($viewer)->get('/catalog')->assertOk()->assertDontSee(route('stock.create'), false)->assertDontSee('id="model-modal"', false);
    }

    public function test_catalog_filters_by_category_and_brand(): void
    {
        $parent = Category::whereNull('parent_id')->whereHas('children')->first();
        $sub = $parent->children()->first();
        $brand = Brand::first();
        Product::create(['name' => 'Sub model', 'category_id' => $sub->id, 'brand_id' => $brand->id]);
        Product::create(['name' => 'Other model', 'category_id' => Category::whereKeyNot([$parent->id, $sub->id])->whereNull('parent_id')->value('id')]);
        $this->receive(['FL1']);

        $this->get('/catalog?category='.$parent->id)->assertOk()->assertSee('Sub model')->assertDontSee('Other model'); // includes subcategories
        $this->get('/catalog?brand='.$brand->id)->assertSee('Sub model')->assertDontSee('Other model')->assertDontSee($this->model->name);
    }

    public function test_erp_inventory_numbers_per_line_and_the_check(): void
    {
        $lines = $this->lines([['p1', '0004512'], ['P2', '0004513'], ['P3']]);

        $response = $this->post('/stock/receive', $this->doc($lines))->assertOk()->assertSee(__('Post: :count devices', ['count' => 3]));
        $this->assertSame(['0004512', '0004513'], array_slice(array_column($this->formLines($response), 'inventory'), 0, 2));

        // The same number twice is flagged in the check and refused on save.
        $twice = $this->lines([['P1', '77'], ['P2', '77']]);
        $this->assertContains(__('serial.inv_duplicate'), array_column($this->formLines($this->post('/stock/receive', $this->doc($twice))->assertOk()), 'problem'));
        $this->post('/stock/receive', $this->doc($twice, ['confirm' => 1]))->assertSessionHasErrors('lines');

        $this->post('/stock/receive', $this->doc($lines, ['confirm' => 1]))->assertSessionHasNoErrors();
        $this->assertSame('0004512', $this->unit('P1')->inventory_number);
        $this->assertSame('0004513', $this->unit('P2')->inventory_number);
        $this->assertSame(strtoupper($this->unit('P3')->id), $this->unit('P3')->inventory_number);
    }

    public function test_supplier_inn_is_saved_on_receive(): void
    {
        $this->receive(['I1'], ['supplier_inn' => '305123456']);
        $this->assertSame('305123456', $this->unit('I1')->supplier_inn);
        $this->get('/stock/'.$this->unit('I1')->id)->assertSee('305123456');

        $this->post('/stock/receive', $this->doc($this->lines(['I2']), ['supplier_inn' => '12345', 'confirm' => 1]))->assertSessionHasErrors('supplier_inn');
        $this->post('/stock/receive', $this->doc($this->lines(['I2']), ['supplier_inn' => '12345678901234', 'confirm' => 1]))->assertSessionHasNoErrors();
    }

    public function test_receipts_follow_tenancy_and_warehouse_visibility(): void
    {
        $this->receive(['T1']);
        $receipt = StockReceipt::sole();

        $this->actingAs(User::factory()->create())->get('/receipts/'.$receipt->id)->assertNotFound();

        $staff = User::factory()->role(Role::BRANCH)->create(['holding_id' => $this->owner->holding_id]);
        $staff->branches()->attach($this->branch);
        $this->actingAs($staff)->get('/receipts')->assertOk()->assertDontSee('RC-000001');
        $this->actingAs($staff)->get('/receipts/'.$receipt->id)->assertNotFound();
    }

    public function test_inventory_number_can_be_changed_later_and_is_logged(): void
    {
        $this->receive(['E1', 'E2']);
        $unit = $this->unit('E1');
        $this->from("/stock/{$unit->id}")->put("/stock/{$unit->id}/inventory", ['inventory_number' => '0009001'])->assertSessionHasNoErrors();
        $this->assertSame('0009001', $unit->fresh()->inventory_number);
        $this->assertSame(strtoupper($unit->id).' → 0009001', AssetMovement::where('type', 'renumber')->value('comment'));

        $this->put("/stock/{$this->unit('E2')->id}/inventory", ['inventory_number' => '0009001'])->assertSessionHasErrors('inventory_number');
    }

    public function test_same_serial_is_allowed_for_another_model(): void
    {
        $other = Product::create(['name' => 'CAS PR-15', 'category_id' => Category::value('id')]);
        $this->receive(['S1']);
        $this->receive([], ['lines' => $this->lines(['S1'], $other)]);
        $this->assertSame(2, Asset::where('serial', 'S1')->count());
    }

    public function test_full_life_of_a_unit(): void
    {
        $this->receive(['U1', 'U2']);

        $this->move(['U1', 'U2'], 'transfer', ['warehouse_id' => $this->samarkand->id])->assertSessionHasNoErrors();
        $this->assertSame($this->samarkand->id, $this->unit('U1')->warehouse_id);

        $this->move(['U1'], 'issue', ['branch_id' => $this->branch->id])->assertSessionHasNoErrors();
        $u1 = $this->unit('U1');
        $this->assertSame([Asset::INSTALLED, $this->branch->id, null], [$u1->status, $u1->branch_id, $u1->warehouse_id]);

        $this->move(['U1'], 'return', ['warehouse_id' => $this->central->id, 'reason' => 'faulty'])->assertSessionHasNoErrors();
        $this->assertSame(Asset::FAULTY, $this->unit('U1')->status);

        $this->move(['U1'], 'to_supplier', ['comment' => 'Warranty'])->assertSessionHasNoErrors();
        $this->assertSame([Asset::RETURNED, null], [$this->unit('U1')->status, $this->unit('U1')->warehouse_id]);

        $this->move(['U2'], 'writeoff', ['comment' => 'Stolen'])->assertSessionHasNoErrors();
        $this->assertSame(Asset::WRITTEN_OFF, $this->unit('U2')->status);

        $types = AssetMovement::where('asset_id', $this->unit('U1')->id)->orderBy('id')->pluck('type')->all();
        $this->assertSame(['receive', 'transfer', 'issue', 'return', 'to_supplier'], $types);
        $this->get('/stock/'.$this->unit('U1')->id)->assertOk()->assertSee(__('return.faulty'))->assertSee('Warranty');
        $this->get('/movements')->assertOk()->assertSee('U2')->assertSee('Stolen');
    }

    public function test_impossible_moves_are_refused_and_nothing_changes(): void
    {
        $this->receive(['R1', 'R2']);
        $this->move(['R1'], 'issue', ['branch_id' => $this->branch->id]);

        // R1 is at a branch: it can't be issued or sent to the supplier; the whole batch is refused.
        $this->move(['R1', 'R2'], 'issue', ['branch_id' => $this->branch->id])->assertSessionHasErrors('assets');
        $this->assertSame(Asset::IN_WH, $this->unit('R2')->status);
        $this->move(['R1'], 'to_supplier', ['comment' => 'x'])->assertSessionHasErrors('assets');

        $this->move(['R2'], 'transfer', ['warehouse_id' => $this->central->id])->assertSessionHasErrors('warehouse_id');
        $this->move(['R2'], 'issue')->assertSessionHasErrors('branch_id');
        $this->move(['R1'], 'return', ['warehouse_id' => $this->central->id])->assertSessionHasErrors('reason');
        $this->move(['R2'], 'writeoff')->assertSessionHasErrors('comment');

        $this->assertSame(3, AssetMovement::count()); // 2 receives + 1 issue
    }

    public function test_stock_levels_are_counted_from_serials(): void
    {
        $this->receive(['L1', 'L2', 'L3']);
        $this->move(['L1'], 'issue', ['branch_id' => $this->branch->id]);
        $this->move(['L2'], 'transfer', ['warehouse_id' => $this->samarkand->id]);

        $levels = app(StockService::class)->levels()->mapWithKeys(fn ($r) => [$r->warehouse_id => $r->total]);
        $this->assertEquals([$this->central->id => 1, $this->samarkand->id => 1], $levels->all());

        $this->get('/locations')->assertOk()->assertSee('Central')->assertSee('ATOL 30F');
        $this->get('/catalog')->assertOk()->assertSee('ATOL 30F');
    }

    public function test_movements_are_append_only(): void
    {
        $this->receive(['M1']);
        $this->expectException(LogicException::class);
        AssetMovement::first()->update(['comment' => 'changed']);
    }

    public function test_viewers_see_stock_but_cannot_change_it(): void
    {
        $this->receive(['V1']);
        $viewer = User::factory()->role(Role::VIEWER)->create(['holding_id' => $this->owner->holding_id]);

        $this->actingAs($viewer)->get('/stock')->assertOk()->assertSee('V1')->assertDontSee(route('stock.create'));
        $this->get('/stock/receive')->assertForbidden();
        $this->post('/stock/move', ['assets' => [$this->unit('V1')->id], 'action' => 'writeoff', 'comment' => 'x'])->assertForbidden();
        $this->post('/catalog', ['name' => 'X', 'category_id' => Category::value('id')])->assertForbidden();
        $this->post('/locations', ['type' => 'warehouse', 'name' => 'X', 'region_id' => Region::value('id')])->assertForbidden();

        $keeper = User::factory()->role(Role::WAREHOUSE)->create(['holding_id' => $this->owner->holding_id]);
        $this->actingAs($keeper)->get('/stock/receive')->assertOk();
        $this->post('/locations', ['type' => 'warehouse', 'name' => 'X', 'region_id' => Region::value('id')])->assertForbidden(); // admins only
    }

    public function test_branch_staff_see_only_units_at_their_branches(): void
    {
        $this->receive(['BS1', 'BS2']);
        $this->move(['BS1'], 'issue', ['branch_id' => $this->branch->id]);
        $staff = User::factory()->role(Role::BRANCH)->create(['holding_id' => $this->owner->holding_id]);
        $staff->branches()->attach($this->branch);

        $this->actingAs($staff)->get('/stock')->assertOk()->assertSee('BS1')->assertDontSee('BS2');
        $this->get('/stock/'.$this->unit('BS2')->id)->assertNotFound();
        $this->get('/movements')->assertOk()->assertSee('BS1')->assertDontSee('BS2');
    }

    public function test_other_companies_cannot_see_or_move_units(): void
    {
        $this->receive(['T1']);
        $unit = $this->unit('T1');
        $stranger = User::factory()->create();

        $this->actingAs($stranger)->get('/stock')->assertOk()->assertDontSee('>T1<', false);
        $this->get("/stock/{$unit->id}")->assertNotFound();
        $this->post('/stock/move', ['assets' => [$unit->id], 'action' => 'writeoff', 'comment' => 'x'])->assertNotFound();
        $this->post('/stock/receive', $this->doc($this->lines(['Z']), ['confirm' => 1]))
            ->assertSessionHasErrors(['lines.0.product_id', 'warehouse_id']);
        $this->put("/catalog/{$this->model->id}", ['name' => 'Hacked', 'category_id' => Category::value('id')])->assertNotFound();

        $this->assertSame(Asset::IN_WH, $unit->fresh()->status);
    }

    public function test_csv_import_preview_then_commit(): void
    {
        $this->receive(['EXISTS']);
        $csv = "model;serial;inventory_number;purchase_date;purchase_price;warranty_until;supplier;invoice_number\n"
            ."ATOL 30F;C-1;;15.03.2026;2 500 000;15.03.2028;POS Market;F-1\n"
            ."30f;c-2;SM-7;;;;;\n"
            ."Unknown;C-3;;;;;;\n"
            ."ATOL 30F;C-1;;;;;;\n"
            ."ATOL 30F;exists;;;;;;\n"
            ."ATOL 30F;C-4;;32.01.2026;abc;;;\n";

        $file = UploadedFile::fake()->createWithContent('stock.csv', $csv);
        $this->post('/stock/import', ['warehouse_id' => $this->central->id, 'file' => $file])
            ->assertOk()->assertSee('C-1')->assertSee(__('Already registered.'))
            ->assertSee(__('Model not found in the catalog: :name', ['name' => 'Unknown']));
        $this->assertSame(1, Asset::count()); // nothing saved yet

        $token = array_key_first(session('stock-import'));
        $this->post('/stock/import/confirm', ['token' => $token])->assertRedirect('/stock');

        $this->assertSame(['C-1', 'C-2', 'EXISTS'], Asset::orderBy('serial')->pluck('serial')->all());
        $this->assertSame('2500000.00', $this->unit('C-1')->purchase_price);
        $this->assertSame('2028-03-15', $this->unit('C-1')->warranty_until->toDateString());
        $this->assertSame('SM-7', $this->unit('C-2')->inventory_number);

        // The preview can be used once.
        $this->post('/stock/import/confirm', ['token' => $token])->assertStatus(410);
    }

    public function test_excel_import(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'xlsx').'.xlsx';
        $writer = new Writer;
        $writer->openToFile($path);
        $writer->addRow(Row::fromValues(['Model', 'Serial', 'Warranty until']));
        $writer->addRow(Row::fromValues(['ATOL 30F', 'XL-1', new \DateTimeImmutable('2027-05-01')]));
        $writer->addRow(Row::fromValues(['ATOL 30F', 'XL-2', '01.06.2027']));
        $writer->close();

        $file = new UploadedFile($path, 'stock.xlsx', null, null, true);
        $this->post('/stock/import', ['warehouse_id' => $this->central->id, 'file' => $file])->assertOk()->assertSee('XL-2');
        $this->post('/stock/import/confirm', ['token' => array_key_first(session('stock-import'))])->assertRedirect('/stock');

        $this->assertSame('2027-05-01', $this->unit('XL-1')->warranty_until->toDateString());
        $this->assertSame('2027-06-01', $this->unit('XL-2')->warranty_until->toDateString());
        $this->get('/stock/import/template')->assertOk()->assertDownload('ventory-import.csv');
    }

    public function test_catalog_and_warehouse_cannot_be_deleted_while_used(): void
    {
        $this->receive(['D1']);

        $this->delete("/catalog/{$this->model->id}")->assertSessionHas('error');
        $this->delete("/locations/{$this->central->id}")->assertSessionHas('error');
        $this->delete("/locations/{$this->samarkand->id}")->assertRedirect('/locations');
        $this->assertModelMissing($this->samarkand);

        $this->post('/catalog', ['name' => 'ATOL 30F', 'category_id' => Category::value('id')])->assertSessionHasErrors('name');
        $this->post('/catalog', ['name' => 'Sunmi V2', 'category_id' => Category::value('id'), 'gtin' => '4600000000001'])->assertRedirect('/catalog');
        $this->get('/catalog')->assertSee('Sunmi V2');
    }

    public function test_dashboard_counts_and_alerts(): void
    {
        $this->receive(['H1', 'H2'], ['warranty_until' => today()->addDays(10)->toDateString()]);
        $this->move(['H1'], 'issue', ['branch_id' => $this->branch->id]);

        $this->withSession(['locale' => 'en'])->get('/home')->assertOk()
            ->assertSee('Warranty ends within 30 days for 2 devices.')
            ->assertSee('H1');
    }

    /** The lines the receipt form draws (one row per model, devices in the IDs modal), read from its JSON. */
    private function formLines($response): array
    {
        preg_match('/const initial = (\[.*?\]);/s', $response->getContent(), $m);

        return json_decode($m[1] ?? '[]', true);
    }

    public function test_model_codes_and_tashkent_time(): void
    {
        $this->assertSame('+05:00', now()->format('P'));

        $owner = User::factory()->create();
        $data = ['name' => 'Coded model', 'category_id' => Category::value('id'), 'official_name' => 'Register, official', 'erp_code' => 'M-77', 'accounting_code' => '01.05', 'class_code' => '08470001001000000', 'package_code' => '1495342'];
        $this->actingAs($owner)->withSession(['locale' => 'en'])->get('/catalog')->assertOk()->assertSee('name="erp_code"', false)->assertDontSee('name="class_code"', false);
        $this->post('/catalog', $data)->assertSessionHasNoErrors();
        $model = Product::where('name', 'Coded model')->sole();
        $this->assertSame(['M-77', '01.05', null, null], [$model->erp_code, $model->accounting_code, $model->class_code, $model->package_code]);
        $this->get('/catalog?q=m-77')->assertSee('Coded model')->assertSee('01.05')->assertSee('Register, official');
        $this->get('/catalog?q=register, off')->assertSee('Coded model');
        $this->post('/catalog', ['name' => 'Second'] + $data)->assertSessionHasErrors('erp_code');

        // Only suppliers describe technical parameters; anyone else's input is dropped.
        $this->assertNull($model->description);
        $this->post('/catalog', ['name' => 'Described', 'category_id' => Category::value('id'), 'description' => 'Width 80 mm'])->assertSessionHasNoErrors();
        $this->assertNull(Product::where('name', 'Described')->sole()->description);
        $this->get('/catalog')->assertDontSee('name="description"', false);

        $supplier = User::factory()->create();
        $supplier->holding->update(['types' => ['supplier']]);
        $this->actingAs($supplier->fresh())->get('/catalog')->assertOk()->assertSee('name="class_code"', false);
        $this->post('/catalog', $data + ['description' => "Print width 80 mm\nUSB, Ethernet"])->assertSessionHasNoErrors();
        $this->assertSame('08470001001000000', Product::where('name', 'Coded model')->sole()->class_code);
        $this->assertSame('Register, official', Product::where('name', 'Coded model')->sole()->official_name);
        $this->get('/catalog')->assertSee('name="description"', false)->assertSee('Technical parameters')->assertSee('USB, Ethernet');
    }
}

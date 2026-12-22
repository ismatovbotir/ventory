<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Category;
use App\Models\Consumable;
use App\Models\ConsumableMovement;
use App\Models\ConsumableReceipt;
use App\Models\LabelTemplate;
use App\Models\Product;
use App\Models\Region;
use App\Models\Role;
use App\Models\Unit;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\ConsumableService;
use App\Services\StockService;
use Database\Seeders\DirectorySeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use LogicException;
use Tests\TestCase;

class ConsumablesTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private Warehouse $central;

    private Warehouse $north;

    private Branch $branch;

    private Consumable $paper;

    private Product $atol;

    /**
     * A consumable form: the category follows the type (receipt paper by default), and without a size the first
     * directory size of the type is chosen (sizes come only from "Consumable sizes").
     */
    private function item(array $data): array
    {
        $type = $data['type'] ?? 'receipt';
        $data += ['consumable_category_id' => Category::where('consumable_type', $type)->whereNull('parent_id')->value('id')];
        if (! isset($data['width_mm']) && ($size = LabelTemplate::where('type', $type)->where('columns', 1)->orderBy('id')->first())) {
            $data += $size->only(['width_mm', 'height_mm', 'length_m', 'mark', 'mark_mm']);
        }

        return $data;
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DirectorySeeder::class);
        $this->owner = User::factory()->create();
        $this->actingAs($this->owner)->withSession(['locale' => 'en']);

        $regions = Region::orderBy('id')->take(2)->pluck('id');
        $this->central = Warehouse::create(['name' => 'Central', 'region_id' => $regions[0]]);
        $this->north = Warehouse::create(['name' => 'North', 'region_id' => $regions[1]]);
        $this->branch = Branch::create(['name' => 'Chilonzor', 'region_id' => $regions[0]]);
        $this->atol = Product::create(['name' => 'ATOL 30F', 'category_id' => Category::where('en', 'Cash register')->value('id')]);

        $this->post('/consumables', $this->item(['name' => 'Thermal paper 57 mm', 'unit_id' => Unit::where('en', 'roll')->value('id'), 'min_stock' => 50, 'category_id' => $this->atol->category_id]))->assertRedirect('/consumables');
        $this->paper = Consumable::where('name', 'Thermal paper 57 mm')->sole();
    }

    private function move(array $data)
    {
        if (($data['action'] ?? null) === 'receive') { // deliveries come in with a consumable receipt
            return $this->receipt($data['quantity'], $data['warehouse_id'] ?? $this->central->id);
        }

        return $this->from('/consumables')->post('/consumables/move', $data + ['consumable_id' => $this->paper->id, 'warehouse_id' => $this->central->id]);
    }

    private function receipt(float $qty, string $warehouse, array $extra = [])
    {
        return $this->from('/consumable-receipts/create')->post('/consumable-receipts', $extra + [
            'date' => today()->toDateString(), 'warehouse_id' => $warehouse, 'supplier_inn' => '305123456', 'invoice_number' => 'INV-7',
            'lines' => [['consumable_id' => $this->paper->id, 'quantity' => $qty, 'price' => 12000]], 'save' => 'post',
        ]);
    }

    private function total(): float
    {
        return array_sum(app(ConsumableService::class)->levels(collect([$this->paper->id]))[$this->paper->id] ?? []);
    }

    public function test_units_are_a_super_admin_directory(): void
    {
        $admin = User::factory()->superAdmin()->create();
        $this->actingAs($admin)->get('/admin/directories/units')->assertOk()->assertSee('roll');
        $this->post('/admin/directories/units', ['uz' => 'juft', 'ru' => 'пара', 'en' => 'pair'])->assertRedirect();
        $this->assertTrue(Unit::where('en', 'pair')->exists());

        // A unit in use can't be deleted.
        $this->delete('/admin/directories/units/'.$this->paper->unit_id)->assertSessionHas('error');
    }

    public function test_receive_transfer_issue_and_write_off_keep_stock_from_the_log(): void
    {
        $this->move(['action' => 'receive', 'quantity' => 120, 'supplier_inn' => '305123456', 'invoice_number' => 'INV-7'])->assertSessionHasNoErrors();
        $this->assertSame('305123456', ConsumableMovement::where('type', 'receive')->value('supplier_inn'));
        $this->move(['action' => 'transfer', 'to_warehouse_id' => $this->north->id, 'quantity' => 20])->assertSessionHasNoErrors();
        $this->move(['action' => 'issue', 'branch_id' => $this->branch->id, 'quantity' => 30])->assertSessionHasNoErrors();
        $this->move(['action' => 'writeoff', 'quantity' => 2.5, 'comment' => 'Wet'])->assertSessionHasNoErrors();

        $levels = app(ConsumableService::class)->levels(collect([$this->paper->id]))[$this->paper->id];
        $this->assertEquals(67.5, $levels[$this->central->id]);
        $this->assertEquals(20, $levels[$this->north->id]);
        $this->assertEquals(87.5, $this->total());

        // Not more than in the warehouse; no write-off without a reason; no transfer to the same warehouse.
        $this->move(['action' => 'issue', 'branch_id' => $this->branch->id, 'quantity' => 68])->assertSessionHasErrors('quantity');
        $this->move(['action' => 'writeoff', 'quantity' => 1])->assertSessionHasErrors('comment');
        $this->move(['action' => 'transfer', 'to_warehouse_id' => $this->central->id, 'quantity' => 1])->assertSessionHasErrors('to_warehouse_id');
        $this->move(['action' => 'issue', 'branch_id' => $this->branch->id, 'quantity' => 0])->assertSessionHasErrors('quantity');
        $this->move(['action' => 'receive', 'quantity' => 0])->assertSessionHasErrors('lines.0.quantity');
        $this->from('/consumables')->post('/consumables/move', ['action' => 'receive', 'consumable_id' => $this->paper->id, 'warehouse_id' => $this->central->id, 'quantity' => 5])->assertSessionHasErrors('action');
        $this->assertSame(4, ConsumableMovement::count());

        $this->get('/consumables')->assertOk()->assertSee('87.5 roll')->assertSee('Chilonzor');
        $this->get('/consumables/'.$this->paper->id)->assertOk()->assertSee('INV-7', false)->assertSee('Wet');

        $this->expectException(LogicException::class);
        ConsumableMovement::first()->update(['quantity' => 1]);
    }

    public function test_low_stock_alert_and_monthly_estimate(): void
    {
        $this->move(['action' => 'receive', 'quantity' => 60]);
        $this->move(['action' => 'issue', 'branch_id' => $this->branch->id, 'quantity' => 15])->assertSessionHas('error'); // 45 < 50

        $this->get('/consumables')->assertSee('Low stock: 1 items are below the minimum.');
        $this->get('/home')->assertSee('Low stock: 1 items are below the minimum.');
        $this->assertEquals(15, app(ConsumableService::class)->perMonth()[$this->paper->id]); // at least 30 days

        $this->move(['action' => 'receive', 'quantity' => 10]);
        $this->get('/home')->assertDontSee('Low stock');
    }

    public function test_issue_for_a_device_must_be_installed_there_and_fit_the_model(): void
    {
        $stock = app(StockService::class);
        $unit = $stock->receive($this->central, $this->atol, ['ATL1'], [], $this->owner)->first();
        // Another main category: the paper doesn't fit it.
        $other = Product::create(['name' => 'Zebra GK420', 'category_id' => Category::whereNull('parent_id')->orderByDesc('id')->value('id')]);
        $zebra = $stock->receive($this->central, $other, ['ZB1'], [], $this->owner)->first();
        $this->move(['action' => 'receive', 'quantity' => 50]);

        $this->move(['action' => 'issue', 'branch_id' => $this->branch->id, 'serial' => 'atl1', 'quantity' => 2])->assertSessionHasErrors('serial'); // still in the warehouse
        $stock->move(collect([$unit, $zebra]), 'issue', ['branch_id' => $this->branch->id], $this->owner);

        $this->move(['action' => 'issue', 'branch_id' => $this->branch->id, 'serial' => 'ZB1', 'quantity' => 2])->assertSessionHasErrors('serial'); // doesn't fit
        $this->move(['action' => 'issue', 'branch_id' => $this->branch->id, 'serial' => 'NOPE', 'quantity' => 2])->assertSessionHasErrors('serial');
        $this->move(['action' => 'issue', 'branch_id' => $this->branch->id, 'serial' => 'atl1', 'quantity' => 2])->assertSessionHasNoErrors();
        $this->assertSame($unit->id, ConsumableMovement::where('type', 'issue')->value('asset_id'));

        $this->get('/stock/'.$unit->id)->assertSee('Thermal paper 57 mm');
        $this->get('/stock?place=br:'.$this->branch->id)->assertSee('Thermal paper 57 mm');
    }

    public function test_list_works_like_the_model_catalog(): void
    {
        $this->post('/consumables', $this->item(['name' => 'Ribbon 110 mm', 'unit_id' => Unit::value('id')]));
        $this->post('/consumables', $this->item(['name' => 'Price tag 40 × 65', 'type' => 'price_tag', 'per_roll' => 1000, 'unit_id' => Unit::value('id')]) + ['length_m' => 9])->assertSessionHasNoErrors();
        $tag = Consumable::where('type', 'price_tag')->sole();
        $this->assertSame([40.0, 65.0, 1000, null], [$tag->width_mm, $tag->height_mm, $tag->per_roll, $tag->length_m]); // length is for strips only
        // The category comes from the master list and must be a consumable one; it decides the type.
        $this->post('/consumables', $this->item(['name' => 'Bad', 'type' => 'paper', 'unit_id' => Unit::value('id')]))->assertSessionHasErrors('consumable_category_id');
        $this->post('/consumables', ['consumable_category_id' => $this->atol->category_id] + $this->item(['name' => 'Bad', 'unit_id' => Unit::value('id')]))->assertSessionHasErrors('consumable_category_id');
        $paper = Category::where('consumable_type', 'receipt')->sole();
        $this->assertSame([$paper->id, 'receipt'], [Consumable::where('name', 'Ribbon 110 mm')->sole()->consumable_category_id, Consumable::where('name', 'Ribbon 110 mm')->sole()->type]);
        $this->get('/consumables')->assertSee('data-type="ribbon"', false)->assertSee($paper->label());

        // Forms are modals; the move button acts on the ticked item.
        $this->get('/consumables')->assertOk()->assertSee('id="item-modal"', false)->assertSee('id="move-modal"', false)
            ->assertSee('name="items[]" value="'.$this->paper->id.'"', false)->assertSee('data-needs-pick disabled', false)
            ->assertDontSee('id="item-form" method="POST" action="'.route('consumables.update', $this->paper).'"', false);
        $this->get('/consumables?edit='.$this->paper->id)->assertSee('action="'.route('consumables.update', $this->paper).'"', false)
            ->assertSee('data-close-href="'.route('consumables.index').'"', false);

        // Filters: search, type, fits model.
        $row = fn (string $name) => '>'.$name.'</a>';
        $this->get('/consumables?q=ribbon')->assertSee($row('Ribbon 110 mm'), false)->assertDontSee($row('Thermal paper 57 mm'), false);
        $this->get('/consumables?type=price_tag')->assertSee($row('Price tag 40 × 65'), false)->assertSee('40 × 65 mm')->assertSee('1000 pcs/roll')->assertDontSee($row('Ribbon 110 mm'), false);
        $this->get('/consumables')->assertDontSee(__('Recent movements'));
        // A new item is counted in rolls by default.
        $roll = Unit::where('en', 'roll')->value('id');
        $this->assertMatchesRegularExpression('/<option value="'.$roll.'"\s+selected/', $this->get('/consumables?edit=new')->getContent());
        $this->get('/consumables?category='.$this->atol->category_id)->assertSee($row('Thermal paper 57 mm'), false)->assertDontSee($row('Ribbon 110 mm'), false);
        // A main category also lists items for its subcategories.
        $this->get('/consumables?category='.Category::find($this->atol->category_id)->parent_id)->assertSee($row('Thermal paper 57 mm'), false);
        $this->get('/consumables')->assertSee(__('Any device'));
    }

    public function test_only_categories_marked_by_the_super_admin_are_offered(): void
    {
        $tv = Category::where('en', 'TV')->sole();
        $this->assertFalse($tv->uses_consumables);
        $this->assertTrue(Category::where('en', 'Receipt printer')->value('uses_consumables'));

        $this->get('/consumables?edit=new')->assertSee('Receipt printer')->assertDontSee('└ TV<', false);
        $this->post('/consumables', $this->item(['name' => 'TV paper', 'unit_id' => Unit::value('id'), 'category_id' => $tv->id]))->assertSessionHasErrors('category_id');

        // The super admin ticks "Uses consumables" on the category.
        $admin = User::factory()->superAdmin()->create();
        $this->actingAs($admin)->put('/admin/directories/categories/'.$tv->id, ['uz' => $tv->uz, 'ru' => $tv->ru, 'en' => 'TV', 'parent_id' => $tv->parent_id, 'uses_consumables' => 1])
            ->assertSessionHasNoErrors();
        $this->assertTrue($tv->fresh()->uses_consumables);
        $this->get('/admin/directories/categories')->assertSee(__('Uses consumables'));

        $this->actingAs($this->owner)->get('/consumables?edit=new')->assertSee('└ TV<', false);
        $this->post('/consumables', $this->item(['name' => 'TV paper', 'unit_id' => Unit::value('id'), 'category_id' => $tv->id]))->assertSessionHasNoErrors();

        // Unticking it again: an unticked box sends nothing.
        $this->actingAs($admin)->put('/admin/directories/categories/'.$tv->id, ['uz' => $tv->uz, 'ru' => $tv->ru, 'en' => 'TV', 'parent_id' => $tv->parent_id]);
        $this->assertFalse($tv->fresh()->uses_consumables);
    }

    public function test_consumable_receipt_is_a_draft_until_posted(): void
    {
        $this->get('/consumables')->assertOk()->assertSee(route('consumable-receipts.create'), false);
        $this->get('/consumable-receipts/create?items[]='.$this->paper->id)->assertOk()->assertSee('value="'.$this->paper->id.'" selected', false);

        // A draft doesn't change stock and may lack the supplier's documents; posting needs them.
        $this->receipt(100, $this->central->id, ['save' => 'draft', 'supplier_inn' => '', 'invoice_number' => ''])->assertSessionHasNoErrors();
        $receipt = ConsumableReceipt::sole();
        $this->assertSame(['CN-000001', 'draft', 0.0], [$receipt->code(), $receipt->status, $this->total()]);
        $this->get('/consumable-receipts')->assertOk()->assertSee('CN-000001')->assertSee(route('consumable-receipts.edit', $receipt), false);
        $this->post("/consumable-receipts/{$receipt->id}/post")->assertSessionHasErrors(['supplier_inn', 'invoice_number']);
        $this->put("/consumable-receipts/{$receipt->id}", ['date' => today()->toDateString(), 'warehouse_id' => $this->central->id, 'supplier_inn' => '305123456',
            'invoice_number' => 'INV-8', 'lines' => [['consumable_id' => $this->paper->id, 'quantity' => 80, 'price' => 1500]], 'save' => 'post'])->assertSessionHasNoErrors();

        $receipt->refresh();
        $this->assertSame(['posted', 80.0, 120000.0], [$receipt->status, $this->total(), $receipt->total()]);
        $this->assertSame([$receipt->id, 'INV-8'], [ConsumableMovement::value('consumable_receipt_id'), ConsumableMovement::value('invoice_number')]);
        $this->get("/consumable-receipts/{$receipt->id}")->assertOk()->assertSee('120 000');
        $this->get("/consumable-receipts/{$receipt->id}/edit")->assertRedirect("/consumable-receipts/{$receipt->id}");
        $this->delete("/consumable-receipts/{$receipt->id}")->assertForbidden();

        // Back to draft only while the delivered quantity is still there.
        $this->post("/consumable-receipts/{$receipt->id}/unpost")->assertSessionHasNoErrors();
        $this->assertSame(['draft', 0.0], [$receipt->fresh()->status, $this->total()]);
        $this->post("/consumable-receipts/{$receipt->id}/post")->assertSessionHasNoErrors();
        $this->move(['action' => 'issue', 'branch_id' => $this->branch->id, 'quantity' => 1])->assertSessionHasNoErrors();
        $this->from("/consumable-receipts/{$receipt->id}")->post("/consumable-receipts/{$receipt->id}/unpost")->assertSessionHasErrors('receipt');
        $this->assertSame('posted', $receipt->fresh()->status);

        // Other companies get 404; viewers can't receive.
        $this->actingAs(User::factory()->create())->get("/consumable-receipts/{$receipt->id}")->assertNotFound();
        $this->actingAs(User::factory()->role(Role::VIEWER)->create(['holding_id' => $this->owner->holding_id]))->get('/consumable-receipts/create')->assertForbidden();
    }

    public function test_permissions_and_regions(): void
    {
        $this->move(['action' => 'receive', 'quantity' => 30]);
        $this->move(['action' => 'receive', 'quantity' => 30, 'warehouse_id' => $this->north->id]);

        $viewer = User::factory()->role(Role::VIEWER)->create(['holding_id' => $this->owner->holding_id]);
        $this->actingAs($viewer)->get('/consumables')->assertOk();
        $this->move(['action' => 'receive', 'quantity' => 1])->assertForbidden();
        $this->move(['action' => 'issue', 'branch_id' => $this->branch->id, 'quantity' => 1])->assertForbidden();
        $this->post('/consumables', $this->item(['name' => 'X', 'unit_id' => Unit::value('id')]))->assertForbidden();

        $manager = User::factory()->role(Role::REGIONAL)->create(['holding_id' => $this->owner->holding_id]);
        $manager->regions()->attach($this->north->region_id);
        $this->actingAs($manager)->get('/consumables')->assertOk()->assertSee('North')->assertDontSee('>Central<', false);
        $this->move(['action' => 'issue', 'branch_id' => $this->branch->id, 'quantity' => 1])->assertForbidden(); // Central and Chilonzor are outside
        $this->move(['action' => 'writeoff', 'warehouse_id' => $this->north->id, 'quantity' => 1, 'comment' => 'Broken'])->assertSessionHasNoErrors();

        // Another company can't see or use the item.
        $stranger = User::factory()->create();
        $this->actingAs($stranger)->get('/consumables/'.$this->paper->id)->assertNotFound();
        $this->move(['action' => 'issue', 'branch_id' => $this->branch->id, 'quantity' => 1])->assertSessionHasErrors(['consumable_id', 'warehouse_id']);
        $this->move(['action' => 'receive', 'quantity' => 1])->assertSessionHasErrors(['warehouse_id', 'lines.0.consumable_id']);
    }

    public function test_item_with_movements_cannot_be_deleted(): void
    {
        $this->post('/consumables', $this->item(['name' => 'Thermal paper 57 mm', 'unit_id' => Unit::value('id')]))->assertSessionHasErrors('name');
        $this->move(['action' => 'receive', 'quantity' => 5]);
        $this->delete('/consumables/'.$this->paper->id)->assertSessionHas('error');

        $this->post('/consumables', $this->item(['name' => 'Ribbon', 'unit_id' => Unit::value('id')]));
        $ribbon = Consumable::where('name', 'Ribbon')->sole();
        $this->delete('/consumables/'.$ribbon->id)->assertRedirect('/consumables');
        $this->assertModelMissing($ribbon);
    }

    public function test_label_sizes_are_drawn_and_chosen_from_the_list(): void
    {
        $unit = Unit::value('id');
        $html = $this->get('/consumables')->assertOk()->getContent();
        foreach (DirectorySeeder::LABEL_SIZES as [$w, $h, $columns]) {
            $this->assertStringContainsString("data-for=\"label\" data-w=\"{$w}\" data-h=\"{$h}\" data-c=\"{$columns}\"", $html);
        }
        $this->assertStringContainsString('fill="#fdf0b3"', $html); // light yellow liner

        // 80 × 40 is four 20 × 40 labels side by side.
        $this->post('/consumables', $this->item(['name' => 'Labels 80', 'type' => 'label', 'width_mm' => 80, 'height_mm' => 40, 'columns' => 4, 'unit_id' => $unit]))->assertSessionHasNoErrors();
        $item = Consumable::where('name', 'Labels 80')->sole();
        $this->assertSame(4, $item->columns);
        $html = $this->get('/consumables/'.$item->id)->assertOk()->assertSee(__(':n columns of :size', ['n' => 4, 'size' => '20 × 40']))->getContent();
        $this->assertSame(4, substr_count($html, '>20×40</text>'));

        // Only sizes of the directory: another one is asked for with Write to Ventory. Only labels have columns.
        $this->post('/consumables', $this->item(['name' => 'Labels 45', 'type' => 'label', 'width_mm' => 45, 'height_mm' => 25, 'unit_id' => $unit]))->assertSessionHasErrors('size');
        $this->assertSame(0, Consumable::where('name', 'Labels 45')->count());
        $this->get('/consumables')->assertSee('Need another size or type? Write to Ventory.');
        $this->post('/consumables', $this->item(['name' => 'Tags', 'type' => 'price_tag', 'width_mm' => 80, 'height_mm' => 40, 'columns' => 4, 'unit_id' => $unit]))->assertSessionHasErrors('size');

        // An item keeps the size it already had when it is edited.
        $old = Consumable::create(['name' => 'Old size', 'type' => 'label', 'width_mm' => 45, 'height_mm' => 25, 'unit_id' => $unit]);
        $this->put("/consumables/{$old->id}", $this->item(['name' => 'Old size, renamed', 'type' => 'label', 'width_mm' => 45, 'height_mm' => 25, 'unit_id' => $unit]))->assertSessionHasNoErrors();
        $this->assertSame('Old size, renamed', $old->fresh()->name);
    }

    public function test_price_tags_have_a_mark_between_them(): void
    {
        $unit = Unit::value('id');
        $html = $this->get('/consumables')->assertOk()->getContent();
        foreach (DirectorySeeder::PRICE_TAG_SIZES as [$w, $h, $mark, $mm]) {
            $this->assertStringContainsString("data-for=\"price_tag\" data-w=\"{$w}\" data-h=\"{$h}\" data-c=\"1\" data-mark=\"{$mark}\" data-mm=\"{$mm}\"", $html);
        }

        $tag = ['type' => 'price_tag', 'width_mm' => 65, 'height_mm' => 40, 'unit_id' => $unit];
        $this->post('/consumables', $this->item($tag + ['name' => 'Notch', 'mark' => 'notch_center', 'mark_mm' => 10]))->assertSessionHasNoErrors();
        $this->post('/consumables', $this->item($tag + ['name' => 'Black', 'mark' => 'black_mark', 'mark_mm' => 10]))->assertSessionHasNoErrors();
        $notch = Consumable::where('name', 'Notch')->sole();
        $black = Consumable::where('name', 'Black')->sole();
        $this->assertSame(['notch_center', 10, 'black_mark', null], [$notch->mark, $notch->mark_mm, $black->mark, $black->mark_mm]);
        $this->get('/consumables/'.$notch->id)->assertOk()->assertSee(__('mark.notch_center').', 10 '.__('mm'))->assertSee('>65×40</text>', false);
        $this->get('/consumables/'.$black->id)->assertOk()->assertSee(__('mark.black_mark'))->assertSee('stroke-dasharray', false);

        $this->post('/consumables', $this->item($tag + ['name' => 'Bad', 'mark' => 'hole']))->assertSessionHasErrors('mark');
        // Labels have no mark.
        $this->post('/consumables', $this->item(['type' => 'label', 'name' => 'L', 'mark' => 'black_mark', 'width_mm' => 58, 'height_mm' => 40, 'unit_id' => $unit]))->assertSessionHasNoErrors();
        $this->assertNull(Consumable::where('name', 'L')->sole()->mark);
    }

    public function test_receipt_paper_is_drawn_as_a_roll(): void
    {
        $html = $this->get('/consumables')->assertOk()->getContent();
        foreach (DirectorySeeder::RECEIPT_SIZES as [$w, $length]) {
            $this->assertMatchesRegularExpression("/data-for=\"receipt\" data-w=\"{$w}\"[^>]* data-l=\"{$length}\"/", $html);
            $this->assertMatchesRegularExpression("/>{$w} ".__('mm')."<\/text>\s*<text[^>]*>{$length} ".__('m')."<\/text>/", $html);
        }
        $this->post('/consumables', $this->item(['name' => 'Paper', 'type' => 'receipt', 'width_mm' => 80, 'length_m' => 80, 'unit_id' => Unit::value('id')]))->assertSessionHasNoErrors();
        $this->get('/consumables/'.Consumable::where('name', 'Paper')->value('id'))->assertOk()->assertSee('>80 '.__('m').'</text>', false);

        // Super admin: receipt paper needs a length, labels a height.
        $this->actingAs(User::factory()->superAdmin()->create())->withSession(['locale' => 'en']);
        $this->get('/admin/directories/labels')->assertOk()->assertSee('>100 m</text>', false)->assertSee('stroke-dasharray', false);
        $this->post('/admin/directories/labels', ['name' => 'R', 'type' => 'receipt', 'width_mm' => 57])->assertSessionHasErrors('length_m')->assertSessionDoesntHaveErrors('height_mm');
        $this->post('/admin/directories/labels', ['name' => 'L', 'type' => 'label', 'width_mm' => 57])->assertSessionHasErrors('height_mm')->assertSessionDoesntHaveErrors('length_m');
        $this->post('/admin/directories/labels', ['name' => 'R', 'type' => 'receipt', 'width_mm' => 57, 'length_m' => 200])->assertSessionHasNoErrors();
    }

    public function test_every_ribbon_has_the_same_drawing_with_its_size(): void
    {
        $draw = [];
        foreach ([[110, 74], [60, 300]] as [$w, $length]) {
            $this->post('/consumables', $this->item(['name' => "Ribbon {$w}", 'type' => 'ribbon', 'width_mm' => $w, 'length_m' => $length, 'unit_id' => Unit::value('id')]))->assertSessionHasNoErrors();
            $html = $this->get('/consumables/'.Consumable::where('name', "Ribbon {$w}")->value('id'))->assertOk()
                ->assertSee(">{$w} ".__('mm').'</text>', false)->assertSee(">{$length} ".__('m').'</text>', false)->getContent();
            preg_match('/<svg class="label-view".*?<\/svg>/s', $html, $m);
            $draw[] = preg_replace(['/aria-label="[^"]*"/', '/>[^<]*<\/text>/'], '', $m[0]);
        }
        $this->assertSame($draw[0], $draw[1]);
        // Ribbon sizes are chosen from the directory too.
        $this->get('/consumables')->assertOk()->assertSee('data-for="ribbon" data-w="110"', false);
    }

    public function test_item_codes_and_who_may_enter_the_class_code(): void
    {
        $unit = Unit::where('en', 'roll')->value('id');
        $codes = ['official_name' => 'Thermal paper, official', 'erp_code' => 'ERP-77', 'accounting_code' => '10.09', 'class_code' => '04811001001000000', 'package_code' => '1495342'];

        // A client: its own two codes; the class and package codes are not offered and not saved.
        $this->get('/consumables')->assertSee('name="erp_code"', false)->assertSee('name="accounting_code"', false)
            ->assertDontSee('name="class_code"', false)->assertDontSee('name="package_code"', false);
        $this->post('/consumables', $this->item(['name' => 'Ribbon', 'type' => 'ribbon', 'unit_id' => $unit] + $codes))->assertSessionHasNoErrors();
        $item = Consumable::where('name', 'Ribbon')->sole();
        $this->assertSame(['ERP-77', '10.09', null, null], [$item->erp_code, $item->accounting_code, $item->class_code, $item->package_code]);
        $this->get('/consumables?q=erp-77')->assertSee('Ribbon')->assertDontSee(route('consumables.show', $this->paper), false);
        $this->get("/consumables/{$item->id}")->assertSee('ERP-77')->assertSee('10.09')->assertSee('Thermal paper, official');
        $this->get('/consumables?q=paper, off')->assertSee(route('consumables.show', $item), false)->assertDontSee(route('consumables.show', $this->paper), false);
        // One ERP code, one item; saving the item itself again is fine.
        $this->post('/consumables', $this->item(['name' => 'Ribbon 2', 'type' => 'ribbon', 'unit_id' => $unit, 'erp_code' => 'ERP-77']))->assertSessionHasErrors('erp_code');
        $this->put("/consumables/{$item->id}", $this->item(['name' => 'Ribbon', 'type' => 'ribbon', 'unit_id' => $unit, 'erp_code' => 'ERP-77']))->assertSessionHasNoErrors();

        // A supplier: all four, and the same ERP code as in another company.
        $supplier = User::factory()->create();
        $supplier->holding->update(['types' => ['supplier']]);
        $this->actingAs($supplier->fresh())->get('/consumables')->assertSee('name="class_code"', false)->assertSee('name="package_code"', false);
        $this->post('/consumables', $this->item(['name' => 'Ribbon', 'type' => 'ribbon', 'unit_id' => $unit] + $codes))->assertSessionHasNoErrors();
        $this->assertSame($codes, Consumable::where('name', 'Ribbon')->sole()->only(array_keys($codes)));
        $this->post('/consumables', $this->item(['name' => 'Bad', 'type' => 'ribbon', 'unit_id' => $unit, 'class_code' => '123', 'package_code' => 'abc']))->assertSessionHasErrors(['class_code', 'package_code']);
        $this->post('/consumables', $this->item(['name' => 'Without codes', 'type' => 'ribbon', 'unit_id' => $unit]))->assertSessionHasNoErrors();
    }
}

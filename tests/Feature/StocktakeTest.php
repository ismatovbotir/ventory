<?php

namespace Tests\Feature;

use App\Models\Area;
use App\Models\Asset;
use App\Models\AssetMovement;
use App\Models\Branch;
use App\Models\Category;
use App\Models\Product;
use App\Models\Region;
use App\Models\Role;
use App\Models\Spot;
use App\Models\StockCorrection;
use App\Models\Stocktake;
use App\Models\StocktakeItem;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\LabelService;
use App\Services\StockService;
use App\Services\StocktakeService;
use App\Support\PlaceCode;
use Database\Seeders\DirectorySeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class StocktakeTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private Warehouse $central;

    private Branch $branch;

    private Branch $other;

    private Product $atol;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DirectorySeeder::class);
        $this->owner = User::factory()->create();
        $this->actingAs($this->owner)->withSession(['locale' => 'en']);
        $region = Region::value('id');
        $this->central = Warehouse::create(['name' => 'Central', 'region_id' => $region, 'is_central' => true]);
        $this->branch = Branch::create(['name' => 'Chilonzor', 'region_id' => $region]);
        $this->other = Branch::create(['name' => 'Yunusobod', 'region_id' => $region]);
        $this->atol = Product::create(['name' => 'ATOL 30F', 'category_id' => Category::value('id')]);
    }

    /** Receive devices with these serials and issue them to a branch if given. */
    private function devices(array $serials, ?Branch $branch = null)
    {
        $stock = app(StockService::class);
        $units = $stock->receive($this->central, $this->atol, $serials, [], $this->owner);
        if ($branch) {
            $stock->move($units, AssetMovement::ISSUE, ['branch_id' => $branch->id], $this->owner);
        }

        return $units;
    }

    private function start(string $locationId): Stocktake
    {
        $this->post('/stocktakes', ['location_id' => $locationId, 'date' => today()->toDateString()])->assertSessionHasNoErrors()->assertRedirect();

        return Stocktake::latest('number')->first();
    }

    private function scan(Stocktake $doc, string $code)
    {
        return $this->postJson("/stocktakes/{$doc->id}/scan", ['code' => $code]);
    }

    private function serial(string $serial): Asset
    {
        return Asset::where('serial', $serial)->sole();
    }

    public function test_count_a_branch_from_start_to_draft_write_off(): void
    {
        $this->devices(['A1', 'A2', 'A3'], $this->branch);
        $this->devices(['B1'], $this->other);
        $this->devices(['W1', 'W2']);
        $before = AssetMovement::count();

        $doc = $this->start($this->branch->id);
        $this->assertSame('IC-000001', $doc->code());
        $this->assertSame(3, $doc->items()->where('expected', true)->count());

        // By serial (any case), by the QR label's link, and by hand.
        $this->scan($doc, ' a1 ')->assertOk()->assertJson(['state' => 'found', 'message' => 'Found: ATOL 30F A1']);
        $this->scan($doc, 'A1')->assertOk()->assertJson(['state' => 'again']);
        app(LabelService::class)->tokens(Asset::where('serial', 'A2')->get());
        $this->scan($doc, 'https://any.host/d/'.$this->serial('A2')->label_token)->assertOk()->assertJson(['state' => 'found']);
        // Registered elsewhere, and unknown.
        $this->scan($doc, 'B1')->assertOk()->assertJson(['state' => 'elsewhere']);
        $this->scan($doc, 'W1')->assertOk()->assertJson(['state' => 'elsewhere']);
        $this->scan($doc, 'W2')->assertOk()->assertJson(['state' => 'elsewhere']);
        $this->scan($doc, 'NOPE')->assertOk()->assertJson(['state' => 'unknown']);
        $this->scan($doc, 'NOPE')->assertOk()->assertJson(['state' => 'again']);
        $this->scan($doc, '')->assertUnprocessable();
        $this->assertSame($before, AssetMovement::count()); // nothing changes while counting

        $this->get("/stocktakes/{$doc->id}")->assertOk()->assertSee('Registered elsewhere')->assertSee('NOPE')->assertSee('Not counted yet');
        $this->get('/stocktakes')->assertOk()->assertSee('IC-000001')->assertSee('Chilonzor');

        $move = $doc->items()->whereIn('asset_id', [$this->serial('B1')->id, $this->serial('W1')->id])->pluck('id')->all();
        $this->post("/stocktakes/{$doc->id}/finish", ['move' => $move])->assertSessionHasNoErrors()->assertRedirect();

        // Found: verified. Ticked: moved here with one direct movement. Not ticked: stays.
        $this->assertNotNull($this->serial('A1')->verified_at);
        foreach (['B1' => $this->other->id, 'W1' => null] as $serial => $from) {
            $asset = $this->serial($serial);
            $this->assertSame([Asset::INSTALLED, $this->branch->id, null], [$asset->status, $asset->branch_id, $asset->warehouse_id]);
            $movement = AssetMovement::where('asset_id', $asset->id)->where('type', 'count')->sole();
            $this->assertSame([$from, $this->branch->id, 'IC-000001'], [$movement->from_branch_id, $movement->to_branch_id, $movement->comment]);
        }
        $this->assertSame($this->central->id, $this->serial('W2')->warehouse_id);

        // Missing: only a draft write-off; the device is untouched until it is posted.
        $doc->refresh();
        $correction = StockCorrection::sole();
        $this->assertSame([$correction->id, 'finished'], [$doc->correction_id, $doc->status]);
        $this->assertTrue($correction->isDraft());
        $this->assertSame([$this->serial('A3')->id], array_column($correction->lines, 'asset_id'));
        $this->assertSame(Asset::INSTALLED, $this->serial('A3')->status);
        $this->post("/corrections/{$correction->id}/post")->assertSessionHasNoErrors();
        $this->assertSame(Asset::WRITTEN_OFF, $this->serial('A3')->status);

        // The results are fixed: later moves do not change them.
        $results = $doc->items()->get()->countBy('result')->sortKeys()->all();
        $this->assertSame(['elsewhere' => 1, 'found' => 2, 'missing' => 1, 'moved' => 2, 'unknown' => 1], $results);
        $this->get("/stocktakes/{$doc->id}")->assertOk()->assertSee('Moved here')->assertSee($correction->code())->assertDontSee('id="code"', false);
        $this->scan($doc, 'A3')->assertUnprocessable();
        $this->delete("/stocktakes/{$doc->id}")->assertSessionHasErrors('finish');
        $this->assertModelExists($doc);
        $this->get('/movements?type=count')->assertOk()->assertSee('IC-000001');
    }

    public function test_warehouse_count_without_differences_makes_no_write_off(): void
    {
        $this->devices(['W1', 'W2']);
        app(StockService::class)->move($this->devices(['F1'], $this->branch), AssetMovement::RETURN, ['warehouse_id' => $this->central->id, 'reason' => 'faulty'], $this->owner);
        $this->devices(['A1'], $this->branch);
        $doc = $this->start($this->central->id);
        $this->assertSame(3, $doc->items()->count());

        $this->post("/stocktakes/{$doc->id}/finish")->assertSessionHasErrors('finish'); // nothing counted

        // Undo: an expected device is missing again, an extra row disappears.
        $this->scan($doc, 'W1');
        $this->scan($doc, 'A1');
        foreach (['W1', 'A1'] as $serial) {
            $this->deleteJson("/stocktakes/{$doc->id}/items/".$doc->items()->where('asset_id', $this->serial($serial)->id)->value('id'))->assertOk();
        }
        $this->assertSame([3, 0], [$doc->items()->count(), $doc->items()->whereNotNull('scanned_at')->count()]);

        foreach (['W1', 'F1'] as $serial) {
            $this->scan($doc, $serial)->assertJson(['state' => 'found']);
        }
        // An unreadable label is marked by hand; the plain form works without the script.
        $this->post("/stocktakes/{$doc->id}/scan", ['item' => $doc->items()->where('asset_id', $this->serial('W2')->id)->value('id')])->assertRedirect("/stocktakes/{$doc->id}");
        $this->post("/stocktakes/{$doc->id}/finish")->assertSessionHasNoErrors();
        $this->assertSame(0, StockCorrection::count());
        $this->assertSame(['found' => 3], $doc->items()->get()->countBy('result')->all());
        $this->assertSame(Asset::FAULTY, $this->serial('F1')->status);
    }

    public function test_moving_to_a_warehouse_keeps_faulty_and_refuses_devices_not_in_use(): void
    {
        $north = Warehouse::create(['name' => 'North', 'region_id' => Region::value('id')]);
        $stock = app(StockService::class);
        $stock->move($this->devices(['F1'], $this->branch), AssetMovement::RETURN, ['warehouse_id' => $this->central->id, 'reason' => 'faulty'], $this->owner);
        $this->devices(['A1'], $this->branch);
        $stock->move($this->devices(['X1']), AssetMovement::WRITE_OFF, ['comment' => 'Lost'], $this->owner);

        $doc = $this->start($north->id);
        foreach (['F1', 'A1', 'X1'] as $serial) {
            $this->scan($doc, $serial)->assertJson(['state' => 'elsewhere']);
        }
        $ids = fn (array $serials) => $doc->items()->whereIn('asset_id', Asset::whereIn('serial', $serials)->pluck('id'))->pluck('id')->all();
        // All or nothing: a written-off device can't come back this way.
        $this->post("/stocktakes/{$doc->id}/finish", ['move' => $ids(['F1', 'A1', 'X1'])])->assertSessionHasErrors('finish');
        $this->assertSame($this->branch->id, $this->serial('A1')->branch_id);
        $this->post("/stocktakes/{$doc->id}/finish", ['move' => $ids(['F1', 'A1'])])->assertSessionHasNoErrors();
        $this->assertSame([Asset::FAULTY, $north->id], [$this->serial('F1')->status, $this->serial('F1')->warehouse_id]);
        $this->assertSame([Asset::IN_WH, $north->id, null], [$this->serial('A1')->status, $this->serial('A1')->warehouse_id, $this->serial('A1')->branch_id]);
        $this->assertSame(Asset::WRITTEN_OFF, $this->serial('X1')->status);
    }

    public function test_devices_moved_during_the_count_are_not_missing(): void
    {
        $units = $this->devices(['W1', 'W2']);
        $doc = $this->start($this->central->id);
        $this->post('/stocktakes', ['location_id' => $this->central->id, 'date' => today()->toDateString()])->assertSessionHasErrors('location_id'); // one at a time
        app(StockService::class)->move($units->where('serial', 'W2'), AssetMovement::ISSUE, ['branch_id' => $this->branch->id], $this->owner);
        $this->scan($doc, 'W1');
        $this->post("/stocktakes/{$doc->id}/finish")->assertSessionHasNoErrors();
        $this->assertSame(StocktakeItem::LEFT, $doc->items()->where('asset_id', $this->serial('W2')->id)->value('result'));
        $this->assertSame(0, StockCorrection::count());
        $this->start($this->central->id); // the next one may start
    }

    public function test_same_serial_of_two_models_needs_a_clear_number(): void
    {
        $scanner = Product::create(['name' => 'Voyager', 'category_id' => Category::value('id')]);
        $stock = app(StockService::class);
        $this->devices(['S1'], $this->other);
        $stock->receive($this->central, $scanner, ['S1'], [], $this->owner);

        $doc = $this->start($this->branch->id);
        $this->scan($doc, 'S1')->assertUnprocessable()->assertJsonValidationErrors('code');
        $doc = $this->start($this->central->id); // the one registered here wins
        $this->scan($doc, 'S1')->assertOk()->assertJson(['state' => 'found', 'message' => 'Found: Voyager S1']);
    }

    public function test_staff_count_their_own_locations_and_admin_finishes(): void
    {
        $this->devices(['A1'], $this->branch);
        $holding = ['holding_id' => $this->owner->holding_id];
        $staff = User::factory()->role(Role::BRANCH)->create($holding);
        $staff->branches()->attach($this->branch->id);
        $foreign = $this->start($this->other->id);

        $this->actingAs($staff);
        $this->post('/stocktakes', ['location_id' => $this->other->id, 'date' => today()->toDateString()])->assertForbidden();
        $this->get("/stocktakes/{$foreign->id}")->assertNotFound();
        $this->scan($foreign, 'A1')->assertNotFound();
        $this->get('/stocktakes')->assertOk()->assertDontSee('Yunusobod');

        $doc = $this->start($this->branch->id);
        $this->get("/stocktakes/{$doc->id}")->assertOk()->assertDontSee('id="finish-form"', false);
        $this->scan($doc, 'A1')->assertOk();
        $this->post("/stocktakes/{$doc->id}/finish")->assertForbidden();
        $this->post("/stocktakes/{$doc->id}/submit")->assertSessionHasNoErrors();
        $this->scan($doc, 'A1')->assertUnprocessable(); // closed for counting
        $this->post("/stocktakes/{$doc->id}/reopen")->assertForbidden();
        $this->delete("/stocktakes/{$doc->id}")->assertForbidden();

        $this->actingAs(User::factory()->role(Role::ADMIN)->create($holding));
        $this->post("/stocktakes/{$doc->id}/reopen")->assertSessionHasNoErrors();
        $this->assertTrue($doc->fresh()->isCounting());
        $this->post("/stocktakes/{$doc->id}/finish")->assertSessionHasNoErrors();
        $this->delete("/stocktakes/{$foreign->id}")->assertRedirect('/stocktakes');
        $this->assertModelMissing($foreign);

        // Viewers look only.
        $this->actingAs(User::factory()->staff()->create($holding));
        $this->get("/stocktakes/{$doc->id}")->assertOk();
        $this->post('/stocktakes', ['location_id' => $this->branch->id, 'date' => today()->toDateString()])->assertForbidden();
    }

    public function test_other_companies_counts_and_devices_are_out_of_reach(): void
    {
        $this->devices(['A1'], $this->branch);
        $doc = $this->start($this->branch->id);

        $this->actingAs(User::factory()->create());
        $this->get("/stocktakes/{$doc->id}")->assertNotFound();
        $this->scan($doc, 'A1')->assertNotFound();
        $this->post("/stocktakes/{$doc->id}/finish")->assertNotFound();
        $this->post('/stocktakes', ['location_id' => $this->branch->id, 'date' => today()->toDateString()])->assertSessionHasErrors('location_id');
        $own = Warehouse::create(['name' => 'Own', 'region_id' => Region::value('id')]);
        $mine = $this->start($own->id);
        $this->assertSame('IC-000001', $mine->code()); // numbered per company
        $this->scan($mine, 'A1')->assertJson(['state' => 'unknown']);
        $this->delete("/stocktakes/{$mine->id}/items/".StocktakeItem::where('stocktake_id', $doc->id)->value('id'))->assertNotFound();
    }

    public function test_a_counted_device_keeps_its_opening_balance_posted(): void
    {
        $service = app(StockService::class);
        $correction = $service->postCorrection($service->saveCorrection(null, 'opening', [], [
            ['product_id' => $this->atol->id, 'serial' => 'O1', 'place' => 'w:'.$this->central->id],
        ], $this->owner), $this->owner);
        app(StocktakeService::class)->start($this->central, [], $this->owner);

        $this->post("/corrections/{$correction->id}/unpost")->assertSessionHasErrors('lines');
    }

    public function test_place_codes_show_and_correct_the_area_or_spot(): void
    {
        $main = Area::where('branch_id', $this->branch->id)->where('is_main', true)->sole();
        $office = Area::create(['branch_id' => $this->branch->id, 'name' => 'Office']);
        [$one, $two] = [Spot::create(['branch_id' => $this->branch->id, 'name' => 'Lane 1']), Spot::create(['branch_id' => $this->branch->id, 'name' => 'Lane 2'])];
        $foreign = Spot::create(['branch_id' => $this->other->id, 'name' => 'Far lane']);
        $stock = app(StockService::class);
        foreach (['A1' => $one, 'A2' => $one, 'A3' => $one, 'A4' => $two] as $serial => $spot) {
            $stock->move($this->devices([$serial]), AssetMovement::ISSUE, ['branch_id' => $this->branch->id, 'spot_id' => $spot->id], $this->owner);
        }
        $this->devices(['B1'], $this->other);
        $doc = $this->start($this->branch->id);
        $at = fn (string $serial, ?string $place) => $this->postJson("/stocktakes/{$doc->id}/scan", ['code' => $serial, 'place' => $place]);

        // A place code chooses the place and counts nothing; one of another branch is refused.
        $this->scan($doc, PlaceCode::of($two))->assertOk()->assertJson(['state' => 'place', 'place' => ['value' => 's:'.$two->id, 'name' => 'Lane 2']]);
        $this->scan($doc, PlaceCode::of($foreign))->assertUnprocessable()->assertJsonValidationErrors('code');
        $this->assertSame([4, 0], [$doc->items()->count(), $doc->items()->whereNotNull('scanned_at')->count()]);
        $this->post("/stocktakes/{$doc->id}/scan", ['code' => PlaceCode::of($two)])->assertRedirect("/stocktakes/{$doc->id}?place=s%3A{$two->id}"); // without the script

        $at('A1', 's:'.$two->id)->assertJson(['state' => 'misplaced']);
        $at('A2', 's:'.$two->id)->assertJson(['state' => 'misplaced']);
        $at('A4', 's:'.$two->id)->assertJson(['state' => 'found']);
        $at('A3', 'a:'.$main->id)->assertJson(['state' => 'found']); // Lane 1 is in the main area
        $at('A3', 'a:'.$office->id)->assertJson(['state' => 'misplaced']); // scanned again elsewhere: the last place counts
        $at('A3', null)->assertJson(['state' => 'again']);
        $at('A3', 's:'.$one->id)->assertJson(['state' => 'found']);
        $at('B1', 's:'.$two->id)->assertJson(['state' => 'elsewhere']);
        $at('A1', 's:'.$foreign->id)->assertUnprocessable();
        $this->assertSame($one->id, $this->serial('A1')->spot_id); // nothing changes while counting
        $this->get("/stocktakes/{$doc->id}?place=s:{$two->id}")->assertOk()->assertSee('At another area or spot')->assertSee('Seen at')->assertSee('id="place"', false);

        // Ticked: corrected. Not ticked: stays where it is registered. Both were seen. From elsewhere: straight to the spot.
        $id = fn (string $serial) => $doc->items()->where('asset_id', $this->serial($serial)->id)->value('id');
        $this->post("/stocktakes/{$doc->id}/finish", ['relocate' => [$id('A1'), $id('A4')], 'move' => [$id('B1')]])->assertSessionHasNoErrors();
        $this->assertSame([$two->id, $one->id, $two->id], [$this->serial('A1')->spot_id, $this->serial('A2')->spot_id, $this->serial('B1')->spot_id]);
        $this->assertNotNull($this->serial('A1')->verified_at);
        $this->assertNotNull($this->serial('A2')->verified_at);
        $this->assertSame('IC-000001', AssetMovement::where('type', 'relocate')->sole()->comment);
        $this->assertSame(['found' => 2, 'misplaced' => 1, 'moved' => 1, 'relocated' => 1], $doc->items()->get()->countBy('result')->sortKeys()->all());
        $this->assertStringContainsString('Lane 1', $doc->items()->where('result', 'relocated')->value('place'));
        $this->assertSame(0, StockCorrection::count());
        $this->get("/stocktakes/{$doc->id}")->assertOk()->assertSee('Area or spot corrected');

        // Undo forgets the place; a warehouse has no places.
        $doc = $this->start($this->branch->id);
        $item = $doc->items()->where('asset_id', $this->serial('A1')->id)->sole();
        $this->postJson("/stocktakes/{$doc->id}/scan", ['code' => 'A1', 'place' => 's:'.$two->id])->assertJson(['state' => 'found']);
        $this->assertSame($two->id, $item->fresh()->spot_id);
        $this->deleteJson("/stocktakes/{$doc->id}/items/{$item->id}")->assertOk();
        $this->assertSame([null, null], [$item->fresh()->area_id, $item->fresh()->spot_id]);
        $doc = $this->start($this->central->id);
        $this->get("/stocktakes/{$doc->id}")->assertOk()->assertDontSee('id="place"', false);
        $this->scan($doc, PlaceCode::of($two))->assertUnprocessable();
    }
}

<?php

namespace Tests\Feature;

use App\Models\Asset;
use App\Models\AssetMovement;
use App\Models\Branch;
use App\Models\Category;
use App\Models\Employee;
use App\Models\Product;
use App\Models\Region;
use App\Models\Role;
use App\Models\StockCorrection;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\StockService;
use Database\Seeders\DirectorySeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use Tests\TestCase;

class CorrectionTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private Warehouse $central;

    private Branch $branch;

    private Product $atol;

    private Employee $aziz;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DirectorySeeder::class);
        $this->owner = User::factory()->create();
        $this->actingAs($this->owner)->withSession(['locale' => 'en']);
        $region = Region::value('id');
        $this->central = Warehouse::create(['name' => 'Central', 'region_id' => $region]);
        $this->branch = Branch::create(['name' => 'Chilonzor', 'region_id' => $region]);
        $this->aziz = Employee::create(['name' => 'Aziz']);
        $this->atol = Product::create(['name' => 'ATOL 30F', 'category_id' => Category::value('id')]);
    }

    /** Save (and by default post) a correction of the given type. */
    private function save(string $type, array $lines, string $action = 'post', array $extra = [])
    {
        return $this->from('/corrections/create?type='.$type)->post('/corrections', ['type' => $type, 'save' => $action, 'lines' => $lines, 'date' => today()->toDateString()] + $extra);
    }

    public function test_opening_balance_places_devices_at_warehouses_and_branches(): void
    {
        $id = strtolower((string) Str::ulid());
        $this->save('opening', [
            ['product_id' => $this->atol->id, 'id' => $id, 'serial' => 'a1', 'place' => 'b:'.$this->branch->id, 'employee_id' => $this->aziz->id, 'price' => 3500000],
            ['product_id' => $this->atol->id, 'inventory' => 'ERP-1', 'place' => 'w:'.$this->central->id, 'faulty' => 1],
            ['product_id' => $this->atol->id, 'place' => 'w:'.$this->central->id],
        ], extra: ['comment' => 'Initial balance'])->assertSessionHasNoErrors()->assertRedirect();

        $doc = StockCorrection::sole();
        $this->assertSame(['CR-000001', 'opening', 'posted'], [$doc->code(), $doc->type, $doc->status]);
        $a = Asset::find($id);
        $this->assertSame([Asset::INSTALLED, $this->branch->id, 'A1', 'Aziz', strtoupper($id)], [$a->status, $a->branch_id, $a->serial, $a->responsible->name, $a->inventory_number]);
        $this->assertSame(Asset::FAULTY, Asset::where('inventory_number', 'ERP-1')->value('status'));
        $this->assertSame(3, AssetMovement::where('type', 'correction')->count());
        $this->get('/corrections')->assertOk()->assertSee('CR-000001')->assertSee(__('correction.opening'));
        $this->get('/corrections/'.$doc->id)->assertOk()->assertSee('ERP-1')->assertSee('Chilonzor');
        $this->get('/corrections/create?type=opening')->assertOk();

        // All or nothing: a used number or no place refuses the whole document, and nothing is kept.
        $this->save('opening', [['product_id' => $this->atol->id, 'inventory' => 'ERP-1', 'place' => 'w:'.$this->central->id], ['product_id' => $this->atol->id, 'serial' => 'Z1']])
            ->assertSessionHasErrors('lines');
        $this->save('opening', [])->assertSessionHasErrors('lines');
        $this->assertSame([3, 1], [Asset::count(), StockCorrection::count()]);
    }

    public function test_draft_post_and_return_to_draft(): void
    {
        // A draft changes nothing and can be edited; a place is only needed to post.
        $this->save('opening', [['product_id' => $this->atol->id, 'serial' => 'D1']], 'draft')->assertSessionHasNoErrors();
        $doc = StockCorrection::sole();
        $this->assertSame([StockCorrection::DRAFT, 0], [$doc->status, Asset::count()]);
        $this->post('/corrections/'.$doc->id.'/post')->assertSessionHasErrors('lines');
        $line = $doc->lines[0];
        $this->get('/corrections/'.$doc->id.'/edit')->assertOk()->assertSee('D1');
        $this->put('/corrections/'.$doc->id, ['date' => today()->toDateString(), 'save' => 'post', 'lines' => [['place' => 'w:'.$this->central->id] + $line]])
            ->assertSessionHasNoErrors();
        $asset = Asset::sole();
        $this->assertSame([$line['id'], Asset::IN_WH], [$asset->id, $asset->status]);
        $this->get('/corrections/'.$doc->id.'/edit')->assertRedirect('/corrections/'.$doc->id); // locked
        $this->delete('/corrections/'.$doc->id)->assertSessionHasErrors('lines');

        // Back to draft while untouched: the device goes away, the line keeps its id.
        $this->post('/corrections/'.$doc->id.'/unpost')->assertSessionHasNoErrors();
        $this->assertSame([StockCorrection::DRAFT, 0, 0], [$doc->fresh()->status, Asset::count(), AssetMovement::count()]);
        $this->assertSame([$line['id'], 'w:'.$this->central->id], [$doc->fresh()->lines[0]['id'], $doc->fresh()->lines[0]['place']]);
        $this->post('/corrections/'.$doc->id.'/post')->assertSessionHasNoErrors();

        // A moved device keeps it posted.
        app(StockService::class)->move(Asset::all(), 'issue', ['branch_id' => $this->branch->id], $this->owner);
        $this->post('/corrections/'.$doc->id.'/unpost')->assertSessionHasErrors('lines');
        $this->assertSame(StockCorrection::POSTED, $doc->fresh()->status);

        // Drafts can be deleted.
        $this->save('opening', [['product_id' => $this->atol->id]], 'draft');
        $draft = StockCorrection::where('status', 'draft')->sole();
        $this->delete('/corrections/'.$draft->id)->assertRedirect('/corrections');
        $this->assertSame(1, StockCorrection::count());
    }

    public function test_write_off_needs_a_reason_and_can_be_undone(): void
    {
        $this->save('opening', [
            ['product_id' => $this->atol->id, 'serial' => 'W1', 'place' => 'b:'.$this->branch->id, 'employee_id' => $this->aziz->id],
            ['product_id' => $this->atol->id, 'serial' => 'W2', 'place' => 'w:'.$this->central->id],
        ]);
        $w1 = Asset::where('serial', 'W1')->sole();
        $w2 = Asset::where('serial', 'W2')->sole();

        $this->getJson('/corrections/lookup?code=w1')->assertOk()->assertJsonPath('0.id', $w1->id);
        $this->getJson('/corrections/lookup?code='.$w2->inventory_number)->assertJsonPath('0.serial', 'W2');

        $this->save('writeoff', [['asset_id' => $w1->id]])->assertSessionHasErrors('lines'); // reason required
        $this->save('writeoff', [['asset_id' => $w1->id, 'reason' => 'Not found at the stock count']])->assertSessionHasNoErrors();
        $doc = StockCorrection::where('type', 'writeoff')->sole();
        $this->assertSame([Asset::WRITTEN_OFF, null], [$w1->fresh()->status, $w1->fresh()->branch_id]);
        $this->get('/corrections/'.$doc->id)->assertOk()->assertSee('Chilonzor')->assertSee('Not found at the stock count');

        // Already written off: refused.
        $this->save('writeoff', [['asset_id' => $w1->id, 'reason' => 'x']])->assertSessionHasErrors('lines');

        // Return to draft puts the device back where it was.
        $this->post('/corrections/'.$doc->id.'/unpost')->assertSessionHasNoErrors();
        $w1 = $w1->fresh();
        $this->assertSame([Asset::INSTALLED, $this->branch->id, 'Aziz'], [$w1->status, $w1->branch_id, $w1->responsible->name]);
        $this->assertSame(1, AssetMovement::where('asset_id', $w1->id)->count());
        $this->get('/corrections/'.$doc->id.'/edit')->assertOk()->assertSee('Not found at the stock count');
        $this->assertSame(Asset::INSTALLED, $w1->fresh()->status);
    }

    public function test_lines_come_from_an_excel_or_csv_file(): void
    {
        $csv = "model;serial;inventory_number;place;responsible;price;faulty\nATOL 30F;IMP1;;Chilonzor;Aziz;100;\nUnknown;IMP2;INV-9;Central;;;да\nATOL 30F;IMP3;INV-9;Nowhere;Somebody Else;;да\n";
        $this->post('/corrections/import', ['file' => UploadedFile::fake()->createWithContent('old.csv', $csv)])
            ->assertRedirect('/corrections/create?type=opening')->assertSessionHasInput('lines')->assertSessionHasErrors('file');
        $lines = session()->getOldInput('lines');
        $this->assertCount(2, $lines); // the unknown model is skipped
        $this->assertNull($lines[1]['employee_id']); // unknown person: chosen by hand
        $this->assertStringContainsString('Somebody Else', session('errors')->first('file'));
        $this->assertSame([$this->atol->id, 'IMP1', 'b:'.$this->branch->id, $this->aziz->id], [$lines[0]['product_id'], $lines[0]['serial'], $lines[0]['place'], $lines[0]['employee_id']]);
        $this->assertSame(['INV-9', '', 1], [$lines[1]['inventory'], $lines[1]['place'], $lines[1]['faulty']]);
        $this->get('/corrections/create?type=opening')->assertOk()->assertSee('IMP1');
        $this->get('/corrections/template')->assertOk();
    }

    public function test_permissions_and_tenancy(): void
    {
        $this->save('opening', [['product_id' => $this->atol->id, 'serial' => 'P1', 'place' => 'w:'.$this->central->id]]);
        $doc = StockCorrection::sole();
        $keeper = User::factory()->role(Role::WAREHOUSE)->create(['holding_id' => $this->owner->holding_id]);
        $this->actingAs($keeper)->get('/corrections')->assertOk();
        $this->actingAs($keeper)->get('/corrections/create')->assertForbidden();
        $this->actingAs($keeper)->post('/corrections', ['date' => today()->toDateString(), 'type' => 'opening'])->assertForbidden();
        $this->actingAs($keeper)->post('/corrections/'.$doc->id.'/unpost')->assertForbidden();

        $other = User::factory()->create();
        $this->actingAs($other)->get('/corrections/'.$doc->id)->assertNotFound();
        $this->actingAs($other)->getJson('/corrections/lookup?code=P1')->assertExactJson([]);
        // Another company's warehouse is not a place.
        $foreign = Warehouse::withoutGlobalScope('tenant')->where('id', $this->central->id)->value('id');
        $this->actingAs($other)->post('/corrections', ['date' => today()->toDateString(), 'type' => 'opening', 'save' => 'post', 'lines' => [['product_id' => $this->atol->id, 'place' => 'w:'.$foreign]]])->assertSessionHasErrors('lines');
        $this->actingAs($other)->post('/corrections/'.$doc->id.'/unpost')->assertNotFound();
    }
}

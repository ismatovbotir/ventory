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

    public function test_opening_balance_is_loaded_from_a_file_with_matching_and_a_preview(): void
    {
        $file = fn (string $csv) => ['file' => UploadedFile::fake()->createWithContent('old.csv', $csv)];
        $this->get('/corrections/import')->assertOk()->assertSee('Opening balance from Excel')->assertSee('Check file');
        $this->get('/corrections/template')->assertOk();

        // One device per row, several by quantity, Russian headers, unknown names and plain mistakes.
        $csv = "Модель;Количество;Серийный номер;inventory_number;place;responsible;price;faulty\n"
            ."ATOL 30F;;IMP1;;Chilonzor;Aziz;100;\n"           // 2 ready: one device at a branch with its person
            ."atol 30f;3;;;Central;;1 500,50;\n"               // 3 ready: three devices by quantity
            ."Old scale;2;;;Central;;;\n"                      // 4 unknown model
            ."ATOL 30F;;IMP2;INV-9;Shop on the corner;;;да\n"  // 5 unknown place
            ."ATOL 30F;;IMP3;;Central;Somebody Else;;\n"       // 6 unknown person
            ."ATOL 30F;2;IMP4;;Central;;;\n"                   // 7 quantity with a serial
            ."ATOL 30F;;IMP1;;Central;;abc;\n"                 // 8 repeated serial, bad price
            ."ATOL 30F;0;;;;;;\n";                             // 9 bad quantity, no place
        $this->post('/corrections/import', $file($csv))->assertRedirect('/corrections/import');
        $this->assertSame(0, StockCorrection::count()); // nothing is saved by the upload
        $page = $this->get('/corrections/import')->assertOk();
        $page->assertSee('Ready: 2')->assertSee('Devices: 4')->assertSee('With errors: 6')
            ->assertSee('Match the names')->assertSee('Old scale')->assertSee('Shop on the corner')->assertSee('Somebody Else')->assertSee('(empty)')
            ->assertSee('Model not found in the catalog: Old scale')->assertSee('leave the quantity empty')->assertSee('Repeated in the file (line 2).')
            ->assertSee('Price must be a number.')->assertSee('The quantity must be a whole number from 1 to 500.')
            ->assertSee('Make a draft with 4 devices');

        // One answer per name: the model, the place, nobody for the unknown person, and the empty place left out.
        $this->post('/corrections/import/match', [
            'model' => [['name' => 'Old scale', 'to' => $this->atol->id]],
            'place' => [['name' => 'Shop on the corner', 'to' => 'w:'.$this->central->id], ['name' => '', 'to' => 'skip']],
            'responsible' => [['name' => 'Somebody Else', 'to' => 'none']],
        ])->assertRedirect('/corrections/import');
        $this->post('/corrections/import/match', ['place' => [['name' => 'x', 'to' => 'w:01nope']]])->assertSessionHasErrors('place.0.to');
        $this->get('/corrections/import')->assertSee('Ready: 5')->assertSee('Devices: 8')->assertSee('With errors: 2')->assertSee('Left out: 1')
            ->assertDontSee('Model not found')->assertSee('Make a draft with 8 devices');

        // The draft holds one line per device; rows with errors stay out; posting puts them in stock.
        $this->post('/corrections/import/load')->assertRedirect();
        $doc = StockCorrection::sole();
        $this->assertSame([StockCorrection::OPENING, StockCorrection::DRAFT, 8], [$doc->type, $doc->status, count($doc->lines)]);
        $lines = collect($doc->lines);
        $this->assertSame(['b:'.$this->branch->id, $this->aziz->id, 100.0], [$lines->firstWhere('serial', 'IMP1')['place'], $lines->firstWhere('serial', 'IMP1')['employee_id'], (float) $lines->firstWhere('serial', 'IMP1')['price']]);
        $this->assertSame(5, $lines->whereNull('serial')->count()); // 3 + 2 by quantity
        $this->assertSame(1500.5, (float) $lines->whereNull('serial')->first()['price']);
        $this->assertSame(['INV-9', 1, 'w:'.$this->central->id], [$lines->firstWhere('serial', 'IMP2')['inventory'], $lines->firstWhere('serial', 'IMP2')['faulty'], $lines->firstWhere('serial', 'IMP2')['place']]);
        $this->assertNull($lines->firstWhere('serial', 'IMP3')['employee_id']);
        $this->assertNull($lines->firstWhere('serial', 'IMP4'));
        $this->get('/corrections/import')->assertSee('Check file'); // the file is forgotten
        $this->post('/corrections/import/load')->assertNotFound();
        $this->post("/corrections/{$doc->id}/post")->assertSessionHasNoErrors();
        $this->assertSame(8, Asset::count());
        $this->assertSame(Asset::INSTALLED, Asset::where('serial', 'IMP1')->value('status'));

        // A second file: what is registered now is caught in the preview; another file can be uploaded instead.
        $this->post('/corrections/import', $file("model;serial;inventory_number;place\nATOL 30F;IMP1;;Central\nATOL 30F;NEW1;INV-9;Central\n"))->assertRedirect();
        $this->get('/corrections/import')->assertSee('Already registered.')->assertSee('This inventory number is already used.')->assertSee('Ready: 0');
        $this->post('/corrections/import/load')->assertSessionHas('error');
        $this->post('/corrections/import/forget')->assertRedirect('/corrections/import');
        $this->post('/corrections/import', $file("model;serial\n"))->assertSessionHasErrors('file');

        // Only who may correct stock; another company never sees this one's file.
        $keeper = User::factory()->role(Role::WAREHOUSE)->create(['holding_id' => $this->owner->holding_id]);
        $this->actingAs($keeper)->get('/corrections/import')->assertForbidden();
        $this->actingAs($keeper)->post('/corrections/import', $file($csv))->assertForbidden();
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

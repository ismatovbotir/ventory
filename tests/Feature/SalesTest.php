<?php

namespace Tests\Feature;

use App\Models\Asset;
use App\Models\Category;
use App\Models\Company;
use App\Models\Consumable;
use App\Models\ConsumableReceipt;
use App\Models\Holding;
use App\Models\Product;
use App\Models\Region;
use App\Models\Role;
use App\Models\Sale;
use App\Models\StockReceipt;
use App\Models\Unit;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\ConsumableService;
use App\Support\Tenant;
use Database\Seeders\DirectorySeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Sale documents between a seller and its client, both on Ventory. */
class SalesTest extends TestCase
{
    use RefreshDatabase;

    private const SELLER_INN = '300000003';

    private const CLIENT_INN = '300000001';

    private User $seller;

    private User $client;

    private Product $atol;

    private Consumable $paper;

    private Warehouse $warehouse;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DirectorySeeder::class);
        $this->withSession(['locale' => 'en']);
        $this->seller = $this->company(['seller'], self::SELLER_INN, 'POS Market');
        $this->client = $this->company(['retail'], self::CLIENT_INN, 'SavdoMart');

        $this->actingAs($this->client);
        $this->warehouse = Warehouse::create(['name' => 'Central', 'region_id' => Region::value('id'), 'is_central' => true]);
        $this->actingAs($this->seller);
        $this->atol = Product::create(['name' => 'ATOL 30F', 'official_name' => 'Fiscal cash register ATOL 30F', 'category_id' => Category::value('id'), 'class_code' => '08471001001000000']);
        $this->paper = Consumable::create(['name' => 'Paper 57', 'type' => 'receipt', 'unit_id' => Unit::value('id'), 'width_mm' => 57, 'length_m' => 25]);
    }

    private function company(array $types, string $inn, string $name, string $status = Holding::ACTIVE): User
    {
        $holding = Holding::create(['name' => $name, 'types' => $types, 'status' => $status]);
        $user = User::factory()->create(['holding_id' => $holding->id]);
        Tenant::asSystem(fn () => Company::create(['holding_id' => $holding->id, 'user_id' => $user->id, 'name' => $name, 'tax_id' => $inn, 'phone' => '+998901234567']));

        return $user;
    }

    private function data(array $serials = ['S1', 'S2'], array $more = []): array
    {
        return $more + ['buyer_inn' => self::CLIENT_INN, 'date' => today()->toDateString(), 'save' => 'send',
            'lines' => array_map(fn ($s) => ['product_id' => $this->atol->id, 'serial' => $s, 'price' => 1000], $serials),
            'goods' => [['consumable_id' => $this->paper->id, 'quantity' => 10, 'price' => 5]]];
    }

    private function sent(array $serials = ['S1', 'S2']): Sale
    {
        $this->actingAs($this->seller)->post('/sales', $this->data($serials))->assertSessionHasNoErrors();

        return Sale::latest('number')->first();
    }

    private function accept(Sale $sale, array $more = [])
    {
        return $this->actingAs($this->client)->post("/purchases/{$sale->id}/accept", $more + ['version' => $sale->version, 'warehouse_id' => $this->warehouse->id,
            'products' => [$this->atol->id => 'new'], 'goods' => [$this->paper->id => 'new']]);
    }

    public function test_client_accepts_and_gets_posted_receipts(): void
    {
        $this->get('/sales/create')->assertOk()->assertSee('ATOL 30F')->assertSee('Client INN');
        $sale = $this->sent([' s1 ', 'S2']);
        $this->assertSame(['SL-000001', 'sent', 1, 2050.0], [$sale->code(), $sale->status, $sale->version, $sale->total()]);
        $this->get("/sales/{$sale->id}")->assertOk()->assertSee('SavdoMart')->assertSee('S1, S2');

        $this->actingAs($this->client)->get('/home')->assertSee('<span class="cnt">1</span>', false);
        $this->get('/purchases')->assertOk()->assertSee('SL-000001')->assertSee('POS Market');
        $this->get("/purchases/{$sale->id}")->assertOk()->assertSee('S1, S2')->assertSee(self::SELLER_INN)->assertSee('08471001001000000')->assertSee('Fiscal cash register ATOL 30F')->assertSee('Add to the Model catalog');
        $this->assertSame(0, Asset::count());

        $this->accept($sale)->assertSessionHasNoErrors();
        $asset = Asset::where('serial', 'S1')->sole();
        $this->assertSame([$this->client->holding_id, $this->warehouse->id, Asset::IN_WH, self::SELLER_INN, 'SL-000001', 'ATOL 30F'],
            [$asset->holding_id, $asset->warehouse_id, $asset->status, $asset->supplier_inn, $asset->invoice_number, $asset->product->name]);
        $this->assertSame($this->client->holding_id, $asset->product->holding_id);
        $this->assertNull($asset->product->class_code);
        $this->assertSame('Fiscal cash register ATOL 30F', $asset->product->official_name);
        $paper = Consumable::sole();
        $this->assertSame(10.0, (float) app(ConsumableService::class)->levels(collect([$paper->id]), [$this->warehouse->id])[$paper->id][$this->warehouse->id]);
        $this->assertSame(['posted', 'posted', $sale->id, $sale->id], [StockReceipt::sole()->status, ConsumableReceipt::sole()->status, StockReceipt::sole()->sale_id, ConsumableReceipt::sole()->sale_id]);
        $this->get("/purchases/{$sale->id}")->assertOk()->assertDontSee('name="warehouse_id"', false);

        // Final for both sides, and the receipts are locked.
        $this->accept($sale)->assertSessionHasErrors('sale');
        $receipt = StockReceipt::sole();
        $this->get("/receipts/{$receipt->id}")->assertOk()->assertSee('Incoming sale SL-000001')->assertDontSee('Return to draft');
        $this->post("/receipts/{$receipt->id}/unpost")->assertSessionHasErrors('receipt');
        $this->get('/consumable-receipts/'.ConsumableReceipt::sole()->id)->assertOk();
        $this->post('/consumable-receipts/'.ConsumableReceipt::sole()->id.'/unpost')->assertSessionHasErrors('receipt');
        $this->actingAs($this->seller)->post("/sales/{$sale->id}/withdraw")->assertSessionHasErrors('sale');
        $this->delete("/sales/{$sale->id}")->assertSessionHasErrors('sale');
        $this->assertSame('accepted', $sale->fresh()->status);
    }

    public function test_the_clients_choice_of_items_is_remembered(): void
    {
        $sale = $this->sent(['S1']);
        $this->actingAs($this->client);
        $mine = Product::create(['name' => 'Kassa ATOL', 'category_id' => Category::value('id')]);
        $part = Product::create(['name' => 'Print head', 'type' => 'part', 'category_id' => Category::value('id')]);
        $this->accept($sale, ['products' => []])->assertSessionHasErrors('match');
        $this->accept($sale, ['products' => [$this->atol->id => $part->id]])->assertSessionHasErrors('match');
        $this->accept($sale, ['products' => [$this->atol->id => $this->atol->id]])->assertSessionHasErrors('match'); // the seller's own item
        $this->assertSame([0, 0, 'sent'], [Asset::count(), Consumable::count(), $sale->fresh()->status]);
        $this->accept($sale, ['products' => [$this->atol->id => $mine->id]])->assertSessionHasNoErrors();
        $this->assertSame($mine->id, Asset::sole()->product_id);

        $next = $this->sent(['S9']);
        $this->actingAs($this->client)->get("/purchases/{$next->id}")->assertOk()->assertSee('value="'.$mine->id.'" selected', false);
        // A serial the client already has: nothing is accepted.
        $again = $this->sent(['S1']);
        $this->accept($again, ['products' => [$this->atol->id => $mine->id], 'goods' => [$this->paper->id => Consumable::where('holding_id', $this->client->holding_id)->withoutGlobalScope('tenant')->value('id')]])->assertSessionHasErrors('units');
        $this->assertSame([1, 'sent'], [Asset::count(), $again->fresh()->status]);
    }

    public function test_reject_correct_and_send_again(): void
    {
        $sale = $this->sent(['S1']);
        $this->actingAs($this->client)->post("/purchases/{$sale->id}/reject", ['version' => 1])->assertSessionHasErrors('reason');
        $this->post("/purchases/{$sale->id}/reject", ['version' => 1, 'reason' => 'Wrong serial'])->assertSessionHasNoErrors();
        $this->actingAs($this->seller)->get("/sales/{$sale->id}")->assertOk()->assertSee('Wrong serial');
        $this->get("/sales/{$sale->id}/edit")->assertOk()->assertSee('S1');
        $this->put("/sales/{$sale->id}", $this->data(['S5']))->assertSessionHasNoErrors();
        $this->assertSame(['sent', 2, null], [$sale->fresh()->status, $sale->fresh()->version, $sale->fresh()->reject_reason]);

        // The client's page still showed the first version: nothing is accepted unseen.
        $this->accept($sale)->assertSessionHasErrors('sale');
        $this->accept($sale->fresh())->assertSessionHasNoErrors();
        $this->assertSame('S5', Asset::sole()->serial);
    }

    public function test_sending_needs_serials_and_a_client(): void
    {
        $this->post('/sales', $this->data(['S1', '']))->assertSessionHasErrors('lines');
        $this->post('/sales', $this->data(['S1', 's1']))->assertSessionHasErrors('lines');
        $this->post('/sales', $this->data(['S1'], ['buyer_inn' => '']))->assertSessionHasErrors('buyer_inn');
        $this->post('/sales', $this->data(['S1'], ['buyer_inn' => '999999999']))->assertSessionHasErrors('buyer_inn');
        $this->post('/sales', $this->data([], ['goods' => []]))->assertSessionHasErrors('lines');
        $this->assertSame(0, Sale::count());

        // A draft may still miss them; the client doesn't see it.
        $this->post('/sales', $this->data([''], ['save' => 'draft']))->assertSessionHasNoErrors();
        $draft = Sale::sole();
        $this->get("/sales/{$draft->id}")->assertOk();
        $this->post("/sales/{$draft->id}/send")->assertSessionHasErrors('lines');
        $this->actingAs($this->client)->get("/purchases/{$draft->id}")->assertNotFound();
        $this->get('/purchases')->assertOk()->assertDontSee('SL-000001');

        // One device can't wait in two sales; taking one back frees it.
        $first = $this->sent(['S7']);
        $this->post('/sales', $this->data(['S7']))->assertSessionHasErrors('lines');
        $this->post("/sales/{$first->id}/withdraw")->assertSessionHasNoErrors();
        $this->actingAs($this->client)->get("/purchases/{$first->id}")->assertNotFound();
        $this->actingAs($this->seller)->delete("/sales/{$first->id}")->assertSessionHasNoErrors();
        $this->sent(['S7']);
    }

    public function test_a_draft_can_wait_until_the_client_joins(): void
    {
        $inn = '300000055';
        $this->post('/sales', $this->data(['S1'], ['buyer_inn' => $inn, 'save' => 'draft']))->assertSessionHasNoErrors();
        $sale = Sale::sole();
        $this->assertSame([null, $inn], [$sale->buyer_holding_id, $sale->buyer_inn]);
        $this->post("/sales/{$sale->id}/send")->assertSessionHasErrors('buyer_inn');

        $joined = $this->company(['retail'], $inn, 'New Chain');
        $this->post("/sales/{$sale->id}/send")->assertSessionHasNoErrors();
        $this->assertSame($joined->holding_id, $sale->fresh()->buyer_holding_id);
        $this->actingAs($joined)->get('/purchases')->assertOk()->assertSee('SL-000001')->assertSee('Incoming sales');
    }

    public function test_client_is_found_by_exact_inn_only(): void
    {
        $this->getJson('/sales/client?inn='.self::CLIENT_INN)->assertOk()->assertExactJson(['clients' => [['id' => $this->client->holding_id, 'name' => 'SavdoMart']]]);
        $this->getJson('/sales/client?inn=3000')->assertExactJson(['clients' => []]);
        $this->getJson('/sales/client?inn='.self::SELLER_INN)->assertExactJson(['clients' => []]); // itself
        $this->company(['retail'], '300000009', 'Not approved', Holding::PENDING);
        $this->company(['seller'], '300000008', 'Only sells');
        $this->getJson('/sales/client?inn=300000009')->assertExactJson(['clients' => []]);
        $this->getJson('/sales/client?inn=300000008')->assertExactJson(['clients' => []]);

        // The same INN twice: the seller has to choose.
        $second = $this->company(['service'], self::CLIENT_INN, 'SavdoMart Service');
        $this->post('/sales', $this->data())->assertSessionHasErrors('buyer_inn');
        $this->post('/sales', $this->data(['S1'], ['buyer_id' => $second->holding_id]))->assertSessionHasNoErrors();
        $this->assertSame($second->holding_id, Sale::sole()->buyer_holding_id);
    }

    public function test_permissions_and_tenancy(): void
    {
        $sale = $this->sent();
        // Other companies see nothing on either side.
        $this->actingAs($this->company(['retail', 'seller'], '300000007', 'Other'));
        $this->get("/sales/{$sale->id}")->assertNotFound();
        $this->get("/purchases/{$sale->id}")->assertNotFound();
        $this->post("/purchases/{$sale->id}/reject", ['version' => 1, 'reason' => 'x'])->assertNotFound();
        $this->post('/sales', $this->data())->assertSessionHasErrors('lines.0.product_id'); // another seller's model
        $this->assertSame(0, Sale::count());

        // The client can't act as the seller, nor the seller as the client.
        $this->actingAs($this->client)->get('/sales')->assertForbidden();
        $this->post("/sales/{$sale->id}/withdraw")->assertForbidden();
        $this->actingAs($this->seller)->get("/purchases/{$sale->id}")->assertNotFound();
        $this->accept($sale, ['warehouse_id' => 'x'])->assertSessionHasErrors('warehouse_id');

        $this->actingAs(User::factory()->staff()->create(['holding_id' => $this->client->holding_id]))->get("/purchases/{$sale->id}")->assertForbidden();
        $this->actingAs(User::factory()->staff()->create(['holding_id' => $this->seller->holding_id]))->get('/sales')->assertForbidden();
        // A regional manager without this warehouse, and without the right to add items.
        $regional = User::factory()->role(Role::REGIONAL)->create(['holding_id' => $this->client->holding_id]);
        $this->actingAs($regional)->get("/purchases/{$sale->id}")->assertOk()->assertDontSee('Add to the Model catalog');
        $this->post("/purchases/{$sale->id}/accept", ['version' => 1, 'warehouse_id' => $this->warehouse->id, 'products' => [$this->atol->id => 'new'], 'goods' => [$this->paper->id => 'new']])->assertSessionHasErrors('match');
        $this->assertSame('sent', $sale->fresh()->status);
    }
}

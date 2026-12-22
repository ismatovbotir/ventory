<?php

namespace Tests\Feature;

use App\Models\Asset;
use App\Models\Brand;
use App\Models\Category;
use App\Models\Company;
use App\Models\Consumable;
use App\Models\ConsumableReceipt;
use App\Models\Holding;
use App\Models\Product;
use App\Models\Region;
use App\Models\Role;
use App\Models\Sale;
use App\Models\ServiceLink;
use App\Models\StockReceipt;
use App\Models\SupplierReview;
use App\Models\Unit;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\ConsumableService;
use App\Services\StockService;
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
        $this->seller = $this->company(['supplier'], self::SELLER_INN, 'POS Market');
        $this->client = $this->company(['retail'], self::CLIENT_INN, 'SavdoMart');
        $this->choose($this->client);

        $this->actingAs($this->client);
        $this->warehouse = Warehouse::create(['name' => 'Central', 'region_id' => Region::value('id'), 'is_central' => true]);
        $this->actingAs($this->seller);
        $this->atol = Product::create(['name' => 'ATOL 30F', 'official_name' => 'Fiscal cash register ATOL 30F', 'description' => 'Print width 57 mm', 'category_id' => Category::value('id'), 'class_code' => '08471001001000000']);
        $this->paper = Consumable::create(['name' => 'Paper 57', 'type' => 'receipt', 'unit_id' => Unit::value('id'), 'width_mm' => 57, 'length_m' => 25]);
    }

    private function company(array $types, string $inn, string $name, string $status = Holding::ACTIVE): User
    {
        $holding = Holding::create(['name' => $name, 'types' => $types, 'status' => $status]);
        $user = User::factory()->create(['holding_id' => $holding->id]);
        Tenant::asSystem(fn () => Company::create(['holding_id' => $holding->id, 'user_id' => $user->id, 'name' => $name, 'tax_id' => $inn, 'phone' => '+998901234567']));

        return $user;
    }

    /** The client chooses the seller; only then can it get sale documents. */
    /** The client connects to the supplier and the supplier accepts: only then can it get sale documents. */
    private function choose(User $client): void
    {
        $this->actingAs($client)->post("/suppliers/{$this->seller->holding_id}/connect")->assertSessionHasNoErrors()->assertRedirect();
        $link = Tenant::asSystem(fn () => ServiceLink::where('holding_id', $client->holding_id)->where('center_holding_id', $this->seller->holding_id)->sole());
        $this->actingAs($this->seller)->post("/repairs/links/{$link->id}", ['answer' => 'accept'])->assertSessionHasNoErrors();
    }

    private function disconnect(User $client): void
    {
        $link = Tenant::asSystem(fn () => ServiceLink::where('holding_id', $client->holding_id)->where('center_holding_id', $this->seller->holding_id)->sole());
        $this->actingAs($client)->post("/service-links/{$link->id}/end")->assertSessionHasNoErrors();
    }

    private function data(array $serials = ['S1', 'S2'], array $more = []): array
    {
        return $more + ['buyer_id' => $this->client->holding_id, 'date' => today()->toDateString(), 'save' => 'send',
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
        $this->get('/sales/create')->assertOk()->assertSee('ATOL 30F')->assertSee('SavdoMart');
        $sale = $this->sent([' s1 ', 'S2']);
        $this->assertSame(['SL-000001', 'sent', 1, 2050.0], [$sale->code(), $sale->status, $sale->version, $sale->total()]);
        $this->get("/sales/{$sale->id}")->assertOk()->assertSee('SavdoMart')->assertSee('S1, S2');

        $this->actingAs($this->client)->get('/home')->assertSee('<span class="cnt">1</span>', false);
        $this->get('/purchases')->assertOk()->assertSee('SL-000001')->assertSee('POS Market');
        $this->get("/purchases/{$sale->id}")->assertOk()->assertSee('S1, S2')->assertSee(self::SELLER_INN)->assertSee('08471001001000000')->assertSee('Fiscal cash register ATOL 30F')->assertSee('Print width 57 mm')->assertSee('Add to the Model catalog');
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
        $this->post('/sales', $this->data(['S1'], ['buyer_id' => '']))->assertSessionHasErrors('buyer_id');
        $this->post('/sales', $this->data(['S1'], ['buyer_id' => $this->company(['retail'], '300000066', 'Stranger')->holding_id]))->assertSessionHasErrors('buyer_id');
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

    public function test_only_connected_companies_are_the_suppliers_clients(): void
    {
        $chain = $this->company(['retail'], '300000055', 'New Chain');
        $this->actingAs($this->seller)->get('/sales/create')->assertOk()->assertSee('SavdoMart')->assertDontSee('New Chain');
        $this->post('/sales', $this->data(['S1'], ['buyer_id' => $chain->holding_id, 'save' => 'draft']))->assertSessionHasErrors('buyer_id');
        $this->post('/sales', $this->data(['S1'], ['buyer_id' => null, 'save' => 'draft']))->assertSessionHasNoErrors();
        $draft = Sale::sole();
        $this->post("/sales/{$draft->id}/send")->assertSessionHasErrors('buyer_id');

        $this->choose($chain);
        $this->get('/sales/create')->assertSee('New Chain');
        $this->put("/sales/{$draft->id}", $this->data(['S1'], ['buyer_id' => $chain->holding_id, 'save' => 'draft']))->assertSessionHasNoErrors();

        // Removed before the draft was sent; a sale already sent stays with the client.
        $sent = $this->sent(['S2']);
        $this->disconnect($chain);
        $this->disconnect($this->client);
        $this->actingAs($this->seller)->post("/sales/{$draft->id}/send")->assertSessionHasErrors('buyer_id');
        $this->actingAs($this->client)->get("/purchases/{$sent->id}")->assertOk();
    }

    public function test_companies_find_each_other_unless_hidden_and_see_no_devices(): void
    {
        $center = $this->company(['supplier'], '300000077', 'TexServis');
        $this->company(['retail'], '300000009', 'Not approved', Holding::PENDING);
        $this->actingAs($this->client);
        $product = Product::create(['name' => 'Secret model', 'category_id' => Category::value('id')]);
        app(StockService::class)->receive($this->warehouse, $product, ['SECRET-1'], [], $this->client);

        foreach ([$center, $this->seller] as $user) {
            $this->actingAs($user)->get('/companies')->assertOk()->assertSee('SavdoMart')->assertSee('+998901234567')->assertDontSee('Not approved')->assertDontSee('Secret')->assertDontSee('SECRET-1');
        }
        $this->get('/companies?type=retail')->assertSee('SavdoMart')->assertDontSee('TexServis');
        $this->get('/companies?q=tex')->assertSee('TexServis')->assertDontSee('SavdoMart');

        // Retail chains never see each other; a chain that is also a supplier is found as a supplier.
        $rival = $this->company(['retail'], '300000088', 'Rival Chain');
        $this->company(['retail', 'supplier'], '300000099', 'Chain That Sells');
        $this->actingAs($this->client)->get('/companies')->assertOk()->assertSee('TexServis')->assertSee('Chain That Sells')->assertDontSee('Rival Chain');
        $this->get('/companies?type=retail')->assertDontSee('Rival Chain')->assertDontSee('SavdoMart');
        $this->actingAs($rival)->get('/companies')->assertDontSee('SavdoMart');
        $this->actingAs($center)->get('/companies')->assertSee('Rival Chain')->assertSee('SavdoMart');

        // Hidden: only its partners know it, and nobody new can choose it.
        $this->client->holding->update(['hidden' => true]);
        $this->seller->holding->update(['hidden' => true]);
        $this->actingAs($center)->get('/companies')->assertDontSee('SavdoMart')->assertDontSee('POS Market');
        $this->post("/suppliers/{$this->seller->holding_id}/connect")->assertStatus(422);
        $this->actingAs($this->client)->get('/companies')->assertSee('POS Market')->assertSee(__('link.active'));
        $this->sent(['S3']); // they still work together

        // Only the owner or an administrator connects, and only to suppliers.
        $staff = User::factory()->staff()->create(['holding_id' => $this->client->holding_id]);
        $this->actingAs($staff)->post("/suppliers/{$center->holding_id}/connect")->assertForbidden();
        $this->actingAs($center)->post("/suppliers/{$rival->holding_id}/connect")->assertStatus(422);
    }

    public function test_a_client_rates_a_supplier_after_an_accepted_sale(): void
    {
        $page = "/companies/{$this->seller->holding_id}/reviews";
        $this->actingAs($this->client)->get($page)->assertOk()->assertSee('You can rate a supplier after you accept a sale from it.');
        $this->post($page, ['stars' => 5, 'comment' => 'Fast'])->assertSessionHasErrors('stars');

        $sale = $this->sent();
        $this->accept($sale)->assertSessionHasNoErrors();
        $this->actingAs($this->client)->post($page, ['stars' => 4, 'comment' => 'Fast delivery'])->assertSessionHasNoErrors();
        $this->post($page, ['stars' => 5, 'comment' => 'Fast delivery, good price'])->assertSessionHasNoErrors();
        $review = SupplierReview::sole();
        $this->assertSame([5, $this->client->holding_id], [$review->stars, $review->holding_id]);
        $this->get('/companies')->assertSee('5 (1)');

        // The supplier replies; only to its own ratings.
        $this->actingAs($this->seller)->get($page)->assertOk()->assertSee('Fast delivery, good price')->assertSee('SavdoMart');
        $this->post("/reviews/{$review->id}/reply", ['reply' => 'Thank you!'])->assertSessionHasNoErrors();
        $this->assertSame('Thank you!', $review->fresh()->reply);
        $rival = $this->company(['supplier'], '300000009', 'Rival');
        $this->actingAs($rival)->post("/reviews/{$review->id}/reply", ['reply' => 'Bad'])->assertNotFound();
        $this->actingAs($rival)->post($page, ['stars' => 1])->assertSessionHasErrors('stars');

        // A chain never rates other chains.
        $this->actingAs($this->client)->get("/companies/{$rival->holding_id}/reviews")->assertOk();
        $other = $this->company(['retail'], '300000008', 'Other chain');
        $this->actingAs($this->client)->get("/companies/{$other->holding_id}/reviews")->assertNotFound();
    }

    public function test_a_line_is_matched_only_to_an_item_of_the_same_category(): void
    {
        $sale = $this->sent(['S1']);
        $this->actingAs($this->client);
        $other = Category::where('id', '!=', $this->atol->category_id)->whereNull('consumable_type')->value('id');
        $scanner = Product::create(['name' => 'Scanner X', 'category_id' => $other]);
        $register = Product::create(['name' => 'Own register', 'category_id' => $this->atol->category_id, 'brand_id' => Brand::where('name', 'Atol')->value('id')]);

        // Only items of the same category are offered, with their brand; "create new" is the default.
        $html = $this->get("/purchases/{$sale->id}")->assertOk()->assertSee('Own register · Atol')->assertDontSee('Scanner X')->getContent();
        $this->assertMatchesRegularExpression('/<option value="new" selected/', $html);
        $this->accept($sale, ['products' => [$this->atol->id => $scanner->id], 'goods' => [$this->paper->id => 'new']])->assertSessionHasErrors('match');
        $this->assertSame(0, Asset::count());

        $this->accept($sale, ['products' => [$this->atol->id => 'new'], 'goods' => [$this->paper->id => 'new']])->assertSessionHasNoErrors();
        $this->assertSame([$this->atol->category_id, 'ATOL 30F'], [Asset::sole()->product->category_id, Asset::sole()->product->name]);
        $this->assertNotSame($register->id, Asset::sole()->product_id);
    }

    public function test_a_suppliers_models_are_products_without_devices(): void
    {
        // The catalog lists products: no device counts, receiving or labels.
        $this->actingAs($this->seller)->get('/catalog')->assertOk()->assertSee('ATOL 30F')
            ->assertSee('Serial numbers are entered in the sale document.')
            ->assertDontSee('Receive devices')->assertDontSee('Print labels')->assertDontSee('name="products[]"', false);
        $this->get('/home')->assertDontSee('href="'.route('purchases.index').'"', false);
        $this->actingAs($this->client)->get('/catalog')->assertSee('Equipment models your company uses');

        // Only chains buy: a supplier is never a client, can't connect to another supplier and can't accept a sale.
        $other = $this->company(['supplier'], '300000066', 'Other Supplier');
        $this->actingAs($other)->post("/suppliers/{$this->seller->holding_id}/connect")->assertStatus(422);
        Tenant::asSystem(fn () => ServiceLink::create(['holding_id' => $other->holding_id, 'center_holding_id' => $this->seller->holding_id, 'status' => ServiceLink::ACTIVE, 'user_id' => $other->id]));
        $this->actingAs($this->seller)->get('/sales/create')->assertSee('SavdoMart')->assertDontSee('Other Supplier');
        $this->post('/sales', $this->data(['S9'], ['buyer_id' => $other->holding_id, 'save' => 'draft']))->assertSessionHasErrors('buyer_id');
    }

    public function test_permissions_and_tenancy(): void
    {
        $sale = $this->sent();
        // Other companies see nothing on either side.
        $this->actingAs($this->company(['retail', 'supplier'], '300000007', 'Other'));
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

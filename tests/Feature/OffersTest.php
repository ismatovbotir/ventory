<?php

namespace Tests\Feature;

use App\Jobs\SendCompanyAlert;
use App\Models\Asset;
use App\Models\Branch;
use App\Models\Brand;
use App\Models\Category;
use App\Models\Company;
use App\Models\Consumable;
use App\Models\Holding;
use App\Models\Offer;
use App\Models\Product;
use App\Models\Region;
use App\Models\Sale;
use App\Models\ServiceAgreement;
use App\Models\ServiceLink;
use App\Models\Tender;
use App\Models\Unit;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\CompanyAlerts;
use App\Services\StockService;
use App\Support\Tenant;
use Database\Seeders\DirectorySeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/** Tenders to several suppliers, their offers with two prices, and picking one supplier per line. */
class OffersTest extends TestCase
{
    use RefreshDatabase;

    private User $chain;

    private User $hp;

    private User $dell;

    private int $computers;

    private int $paper;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DirectorySeeder::class);
        $this->withSession(['locale' => 'en']);
        $this->chain = $this->company(['retail'], 'SavdoMart');
        $this->hp = $this->company(['supplier'], 'HP Store');
        $this->dell = $this->company(['supplier'], 'Dell Store');
        $this->connect($this->chain, $this->hp);
        $this->connect($this->chain, $this->dell);
        $this->computers = Category::equipment()->whereNull('parent_id')->value('id');
        $this->paper = Category::consumable()->where('consumable_type', 'receipt')->whereNull('parent_id')->value('id');
    }

    private function company(array $types, string $name): User
    {
        $holding = Holding::create(['name' => $name, 'types' => $types, 'status' => Holding::ACTIVE, 'sells' => Holding::ACTIVE, 'services' => Holding::ACTIVE]);
        $user = User::factory()->create(['holding_id' => $holding->id]);
        Tenant::asSystem(fn () => Company::create(['holding_id' => $holding->id, 'user_id' => $user->id, 'name' => $name, 'tax_id' => '30000000'.random_int(1, 9)]));

        return $user;
    }

    private function connect(User $chain, User $supplier): void
    {
        $this->actingAs($chain)->post("/suppliers/{$supplier->holding_id}/connect")->assertSessionHasNoErrors();
        $link = Tenant::asSystem(fn () => ServiceLink::where('holding_id', $chain->holding_id)->where('center_holding_id', $supplier->holding_id)->sole());
        $this->actingAs($supplier)->post("/repairs/links/{$link->id}", ['answer' => 'accept'])->assertSessionHasNoErrors();
    }

    private function request(array $suppliers): TestResponse
    {
        return $this->actingAs($this->chain)->post('/tenders', ['save' => 'send', 'reply_by' => today()->addDays(3)->toDateString(), 'suppliers' => $suppliers,
            'lines' => [['description' => "Dell OptiPlex 7010\ni5, 16 GB, SSD 512", 'category_id' => $this->computers, 'brand_id' => Brand::where('name', 'Atol')->value('id'), 'quantity' => 2]],
            'goods' => [['description' => 'Receipt paper 57', 'consumable_category_id' => $this->paper, 'quantity' => 100]]]);
    }

    private function offerOf(User $supplier): Offer
    {
        return Tenant::asSystem(fn () => Offer::where('holding_id', $supplier->holding_id)->latest('number')->firstOrFail());
    }

    public function test_a_chain_compares_offers_and_picks_one_supplier_per_line(): void
    {
        $this->request([$this->hp->holding_id, $this->company(['supplier'], 'Stranger')->holding_id])->assertSessionHasErrors('suppliers');
        $this->request([$this->hp->holding_id, $this->dell->holding_id])->assertSessionHasNoErrors();
        $pr = Tender::sole();
        $this->assertSame(['TN-000001', 'sent', 2], [$pr->code(), $pr->status, $pr->offers()->count()]);
        [$l, $g] = [$pr->lines[0]['key'], $pr->goods[0]['key']];

        // HP offers another brand (a substitute) and paper; its products must be in the requested category.
        $this->actingAs($this->hp);
        $hpBrand = Brand::where('name', '!=', 'Dell')->value('id');
        $other = Product::create(['name' => 'Scanner', 'category_id' => Category::equipment()->whereNull('parent_id')->where('id', '!=', $this->computers)->value('id')]);
        $pc = Product::create(['name' => 'HP ProDesk 400', 'category_id' => $this->computers, 'brand_id' => $hpBrand, 'description' => 'i5, 16 GB']);
        $roll = Consumable::create(['name' => 'Paper 57×30', 'type' => 'receipt', 'unit_id' => Unit::value('id'), 'width_mm' => 57, 'length_m' => 30]);
        $offer = $this->offerOf($this->hp);
        $this->get('/offers')->assertOk()->assertSee('OF-000001')->assertSee('SavdoMart');
        $this->get("/offers/{$offer->id}")->assertOk()->assertSee('Dell OptiPlex 7010')->assertSee('HP ProDesk 400')->assertDontSee('>Scanner<', false);
        $this->put("/offers/{$offer->id}", ['lines' => [$l => ['product_id' => $other->id, 'price_all' => 1]]])->assertSessionHasErrors("lines.$l");
        $this->put("/offers/{$offer->id}", ['valid_until' => today()->addDays(10)->toDateString(), 'delivery_days' => 3,
            'lines' => [$l => ['product_id' => $pc->id, 'price_all' => 100, 'price_part' => 120]],
            'goods' => [$g => ['consumable_id' => $roll->id, 'price_all' => 5, 'price_part' => 6]]])->assertSessionHasNoErrors();
        $offer->refresh();
        $this->assertSame(['offered', 1, true], [$offer->status, $offer->version, $offer->lines[$l]['substitute']]);

        // Dell offers the computer only.
        $this->actingAs($this->dell);
        $dellPc = Product::create(['name' => 'Dell OptiPlex 7010', 'category_id' => $this->computers]);
        $dellOffer = $this->offerOf($this->dell);
        $this->get("/offers/{$offer->id}")->assertNotFound();
        $this->put("/offers/{$dellOffer->id}", ['lines' => [$l => ['product_id' => $dellPc->id, 'price_all' => 90, 'price_part' => 95]]])->assertSessionHasNoErrors();

        // The chain sees both columns; another chain sees nothing.
        $this->actingAs($this->company(['retail'], 'Rival'))->get("/tenders/{$pr->id}")->assertNotFound();
        $this->actingAs($this->chain)->get("/tenders/{$pr->id}")->assertOk()
            ->assertSee('HP Store')->assertSee('Dell Store')->assertSee('HP ProDesk 400')->assertSee('i5, 16 GB')->assertSee('★');
        $this->assertSame(1, Offer::where('status', 'offered')->where('holding_id', $this->dell->holding_id)->count());

        // A changed offer must be seen again before accepting.
        $versions = [$offer->id => 0, $dellOffer->id => 1];
        $this->post("/tenders/{$pr->id}/accept", ['pick' => ["p:$l" => $dellOffer->id, "g:$g" => $offer->id], 'versions' => $versions])->assertSessionHasErrors('pick');
        $this->post("/tenders/{$pr->id}/accept", ['pick' => ["p:$l" => $dellOffer->id, "g:$g" => $offer->id], 'versions' => [$offer->id => 1, $dellOffer->id => 1]])
            ->assertSessionHasNoErrors();

        // Dell took all its lines: the "all" price. HP only some: the "part" price.
        $this->assertSame('closed', $pr->fresh()->status);
        $this->assertEquals(["p:$l" => 90], $dellOffer->fresh()->chosen);
        $this->assertEquals(["g:$g" => 6], $offer->fresh()->chosen);
        $this->assertEquals(600.0, $offer->fresh()->chosenTotal());

        // Each supplier turns its accepted offer into a draft sale.
        $this->actingAs($this->dell)->post("/offers/{$dellOffer->id}/sale")->assertRedirect();
        $sale = Sale::where('holding_id', $this->dell->holding_id)->sole();
        $this->assertSame([2, null, 90.0, 'draft'], [count($sale->lines), $sale->lines[0]['serial'], (float) $sale->lines[0]['price'], $sale->status]);
        $this->assertSame($sale->id, $dellOffer->fresh()->sale_id);
        $this->actingAs($this->hp)->post("/offers/{$offer->id}/sale")->assertRedirect();
        $this->assertEquals([['consumable_id' => $roll->id, 'quantity' => 100, 'price' => 6]], Sale::where('holding_id', $this->hp->holding_id)->sole()->goods);
        $this->put("/offers/{$offer->id}", ['save' => 'send', 'lines' => []])->assertSessionHasErrors('offer');
    }

    public function test_telegram_tells_both_sides_about_tenders_and_offers(): void
    {
        config(['services.telegram.bot_token' => 'TOKEN']);
        Queue::fake();
        foreach ([$this->chain, $this->hp, $this->dell] as $i => $owner) {
            $owner->forceFill(['telegram_chat_id' => (string) ($i + 1), 'locale' => 'en'])->save();
        }
        $jobs = fn (string $type) => Queue::pushed(SendCompanyAlert::class)->where('type', $type)->values();
        $text = fn (SendCompanyAlert $job) => app(CompanyAlerts::class)->text($job->type, Holding::find($job->holdingId), User::find($job->to), $job->subjectId, $job->state, 'en');

        // Sending the tender invites each supplier.
        $this->request([$this->hp->holding_id, $this->dell->holding_id])->assertSessionHasNoErrors();
        $invites = $jobs('tender');
        $this->assertEqualsCanonicalizing([$this->hp->id, $this->dell->id], $invites->pluck('to')->all());
        $this->assertStringContainsString('New tender for you OF-000001', $text($invites[0]));
        $this->assertStringContainsString('TN-000001', $text($invites[0]));
        $this->assertStringContainsString('SavdoMart', $text($invites[0]));

        // HP offers: the chain hears it, without prices.
        $pr = Tender::sole();
        $offer = $this->offerOf($this->hp);
        $this->actingAs($this->hp);
        $roll = Consumable::create(['name' => 'Paper 57×30', 'type' => 'receipt', 'unit_id' => Unit::value('id'), 'width_mm' => 57, 'length_m' => 30]);
        $this->put("/offers/{$offer->id}", ['goods' => [$pr->goods[0]['key'] => ['consumable_id' => $roll->id, 'price_all' => 777]]])->assertSessionHasNoErrors();
        $sent = $jobs('offer')->sole();
        $this->assertSame($this->chain->id, $sent->to);
        $message = $text($sent);
        $this->assertStringContainsString('New offer on your tender TN-000001', $message);
        $this->assertStringContainsString('HP Store', $message);
        $this->assertStringNotContainsString('777', $message);

        // Dell declines; the chain picks HP: HP chosen, Dell already out, nothing for the old invitation.
        $this->actingAs($this->dell)->post('/offers/'.$this->offerOf($this->dell)->id.'/decline')->assertSessionHasNoErrors();
        $this->assertStringContainsString('The supplier declined your tender', $text($jobs('offer')->last()));
        $this->actingAs($this->chain)->post("/tenders/{$pr->id}/accept", ['pick' => ['g:'.$pr->goods[0]['key'] => $offer->id], 'versions' => [$offer->id => 1]])->assertSessionHasNoErrors();
        $this->assertStringContainsString('Your offer was chosen', $text($jobs('tender')->last()));
        $this->assertNull($text($invites->firstWhere('to', $this->hp->id)), 'An old message is not sent once the offer has moved on.');
        $this->assertCount(3, $jobs('tender'));
    }

    public function test_an_open_tender_is_published_and_any_supplier_may_answer(): void
    {
        $this->actingAs($this->chain)->post('/tenders', ['save' => 'send', 'open' => '1', 'suppliers' => [$this->hp->holding_id],
            'lines' => [['description' => 'Barcode scanners, 2D', 'category_id' => $this->computers, 'quantity' => 5]]])->assertSessionHasNoErrors();
        $tender = Tender::sole();
        $this->assertSame([true, [], 'sent', 0], [$tender->open, $tender->suppliers, $tender->status, $tender->offers()->count()]);

        // The public page: anyone reads it, without the chain's name.
        auth()->logout();
        $this->get('/open-tenders')->assertOk()->assertSee('TN-000001')->assertDontSee('SavdoMart');
        $this->get("/open-tenders/{$tender->id}")->assertOk()->assertSee('Barcode scanners, 2D')->assertDontSee('SavdoMart')->assertSee('Register your company');
        $this->post("/open-tenders/{$tender->id}/answer")->assertRedirect('/login');

        // A stranger (not connected) answers; any company may, but not on its own tender.
        $stranger = $this->company(['supplier'], 'Stranger');
        $this->actingAs($this->company(['retail'], 'Rival'))->get("/open-tenders/{$tender->id}")->assertSee('Make an offer');
        $this->actingAs($this->chain)->get("/open-tenders/{$tender->id}")->assertDontSee('Make an offer');
        $this->actingAs($stranger)->get('/offers')->assertOk()->assertSee('TN-000001');
        $this->post("/open-tenders/{$tender->id}/answer")->assertRedirect();
        $offer = $this->offerOf($stranger);
        $this->assertSame([$tender->id, 'requested', 'SavdoMart'], [$offer->tender_id, $offer->status, $offer->request['buyer']['name']]);
        $this->post("/open-tenders/{$tender->id}/answer")->assertRedirect(route('offers.show', $offer));
        $this->assertSame(1, Offer::where('holding_id', $stranger->holding_id)->count());
        $this->get('/offers')->assertDontSee('Make an offer');
        $pc = Product::create(['name' => 'Zebra DS2208', 'category_id' => $this->computers]);
        $l = $tender->lines[0]['key'];
        $this->put("/offers/{$offer->id}", ['lines' => [$l => ['product_id' => $pc->id, 'price_all' => 50]]])->assertSessionHasNoErrors();

        // The chain picks it: the stranger becomes connected and can make the sale.
        $this->actingAs($this->chain)->get("/tenders/{$tender->id}")->assertOk()->assertSee('Stranger')->assertSee('Open tender');
        $this->post("/tenders/{$tender->id}/accept", ['pick' => ["p:$l" => $offer->id], 'versions' => [$offer->id => 1]])->assertSessionHasNoErrors();
        $this->assertSame(ServiceLink::ACTIVE, Tenant::asSystem(fn () => ServiceLink::where('holding_id', $this->chain->holding_id)->where('center_holding_id', $stranger->holding_id)->value('status')));
        $this->actingAs($stranger)->post("/offers/{$offer->id}/sale")->assertRedirect();
        $this->assertSame(5, count(Sale::where('holding_id', $stranger->holding_id)->sole()->lines));

        // Closed: gone from the public list, no more answers.
        auth()->logout();
        $this->get('/open-tenders')->assertDontSee('TN-000001');
        $this->get("/open-tenders/{$tender->id}")->assertNotFound();
        $this->actingAs($this->dell)->post("/open-tenders/{$tender->id}/answer")->assertNotFound();
    }

    public function test_services_in_a_tender_become_a_service_agreement(): void
    {
        // The chain has an installed device: it may ask for its repair.
        $this->actingAs($this->chain);
        $region = Region::value('id');
        $warehouse = Warehouse::create(['name' => 'Central', 'region_id' => $region, 'is_central' => true]);
        $branch = Branch::create(['name' => 'Chilonzor', 'region_id' => $region, 'warehouse_id' => $warehouse->id]);
        $model = Product::create(['name' => 'ATOL 30F', 'category_id' => $this->computers]);
        app(StockService::class)->receive($warehouse, $model, [['serial' => 'A1']], [], $this->chain);
        app(StockService::class)->move(Asset::all(), 'issue', ['branch_id' => $branch->id], $this->chain);

        $this->get('/tenders/create')->assertOk()->assertSee('ATOL 30F')->assertSee('Terms of the tender');
        // "Create tender" on the Model catalog: the ticked models are the first rows.
        $this->get('/catalog')->assertSee('Create tender');
        $this->get('/tenders/create?products[]='.$model->id)->assertOk()->assertSee('"description":"ATOL 30F"', false)
            ->assertSee('value="'.today()->addDays(10)->toDateString().'"', false);
        $this->post('/tenders', ['save' => 'send', 'suppliers' => [$this->hp->holding_id], 'comment' => "Payment in 10 days\nDelivery to Chilonzor",
            'services' => [$model->id.'|repair']])->assertSessionHasErrors('service_from');
        $this->post('/tenders', ['save' => 'send', 'suppliers' => [$this->hp->holding_id], 'comment' => "Payment in 10 days\nDelivery to Chilonzor",
            'services' => [$model->id.'|repair'], 'service_from' => today()->toDateString(), 'service_to' => today()->addYear()->toDateString()])->assertSessionHasNoErrors();
        $tender = Tender::sole();
        $s = $tender->services[0]['key'];
        $this->assertSame(['TN-000001', 'repair', 1], [$tender->code(), $tender->services[0]['service'], $tender->services[0]['quantity']]);

        $offer = $this->offerOf($this->hp);
        $this->actingAs($this->hp)->get("/offers/{$offer->id}")->assertOk()->assertSee('Payment in 10 days')->assertSee('ATOL 30F');
        $this->put("/offers/{$offer->id}", ['services' => [$s => ['price_all' => 50000]]])->assertSessionHasNoErrors();

        $this->actingAs($this->chain)->post("/tenders/{$tender->id}/accept", ['pick' => ["s:$s" => $offer->id], 'versions' => [$offer->id => 1]])->assertSessionHasNoErrors();
        $agreement = ServiceAgreement::sole();
        $this->assertSame(['accepted', $this->hp->holding_id, $offer->fresh()->code()], [$agreement->state, $agreement->center_holding_id, $agreement->number]);
        $this->assertEquals([50000.0, 'repair', true], [(float) $agreement->lines[0]->price, $agreement->lines[0]->service, $agreement->lines[0]->offered]);
        $this->assertSame($agreement->id, $offer->fresh()->service_agreement_id);

        // Only services were chosen: there is nothing to sell.
        $this->actingAs($this->hp)->get("/offers/{$offer->id}")->assertOk()->assertDontSee('Make a sale');
        $this->post("/offers/{$offer->id}/sale")->assertSessionHasErrors('offer');
    }

    public function test_drafts_closing_and_declining(): void
    {
        $this->actingAs($this->chain)->post('/tenders', ['save' => 'draft', 'suppliers' => [$this->hp->holding_id],
            'lines' => [['description' => 'PC', 'category_id' => $this->computers, 'quantity' => 1]]])->assertSessionHasNoErrors();
        $draft = Tender::sole();
        $this->assertSame(0, Tenant::asSystem(fn () => Offer::count()));
        $this->get("/tenders/{$draft->id}/edit")->assertOk()->assertSee('HP Store');
        $this->delete("/tenders/{$draft->id}")->assertRedirect();
        $this->assertSame(0, Tender::count());

        $this->request([$this->hp->holding_id, $this->dell->holding_id])->assertSessionHasNoErrors();
        $pr = Tender::sole();
        $this->actingAs($this->dell)->post('/offers/'.$this->offerOf($this->dell)->id.'/decline')->assertSessionHasNoErrors();
        $this->actingAs($this->chain)->post("/tenders/{$pr->id}/close")->assertSessionHasNoErrors();
        $this->assertSame(['declined', 'not_chosen'], [$this->offerOf($this->dell)->status, $this->offerOf($this->hp)->status]);
        $this->actingAs($this->hp)->put('/offers/'.$this->offerOf($this->hp)->id, ['save' => 'send'])->assertSessionHasErrors('offer');

        // One kind of company: every company both runs tenders and answers others'.
        $this->actingAs($this->chain)->get('/offers')->assertOk();
        $this->actingAs($this->hp)->get('/tenders')->assertOk();
    }
}

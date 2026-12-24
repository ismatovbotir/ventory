<?php

namespace Tests\Feature;

use App\Models\Brand;
use App\Models\Category;
use App\Models\Company;
use App\Models\Consumable;
use App\Models\Holding;
use App\Models\MarketPayment;
use App\Models\Offer;
use App\Models\Product;
use App\Models\Tender;
use App\Models\Unit;
use App\Models\User;
use App\Support\Tenant;
use Database\Seeders\DirectorySeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Marketplace: listed items by category, the free and paid period, and asking for a quote. */
class MarketplaceTest extends TestCase
{
    use RefreshDatabase;

    private User $seller;

    private User $buyer;

    private Category $main;

    private Category $sub;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DirectorySeeder::class);
        $this->withSession(['locale' => 'en']);
        $this->seller = $this->company('POS Market');
        $this->buyer = $this->company('SavdoMart');
        $this->sub = Category::equipment()->whereNotNull('parent_id')->firstOrFail();
        $this->main = $this->sub->parent;
    }

    private function company(string $name): User
    {
        $holding = Holding::create(['name' => $name, 'types' => ['retail', 'supplier'], 'status' => Holding::ACTIVE, 'sells' => Holding::ACTIVE, 'services' => Holding::ACTIVE]);
        $user = User::factory()->create(['holding_id' => $holding->id]);
        Tenant::asSystem(fn () => Company::create(['holding_id' => $holding->id, 'user_id' => $user->id, 'name' => $name, 'tax_id' => '30000000'.random_int(1, 9), 'phone' => '+998 71 200-00-00']));

        return $user;
    }

    /** The seller ticks "Show on Marketplace" on a new model. */
    private function list(string $name, array $extra = []): Product
    {
        $this->actingAs($this->seller)->post('/catalog', ['name' => $name, 'category_id' => $this->sub->id, 'on_market' => 1] + $extra)->assertSessionHasNoErrors();

        return Tenant::asSystem(fn () => Product::where('name', $name)->sole());
    }

    public function test_listed_items_are_found_by_category_and_only_ticked_ones(): void
    {
        $this->travelTo(today()->setDate(2027, 1, 10));
        $pos = $this->list('Atol Sigma 10', ['description' => 'Screen 10"']);
        $this->assertTrue($pos->on_market);
        $this->assertSame('2027-01-10', $this->seller->holding->fresh()->market_from->toDateString());
        $this->actingAs($this->seller)->post('/catalog', ['name' => 'Internal model', 'category_id' => $this->sub->id])->assertSessionHasNoErrors();
        Tenant::asSystem(fn () => Consumable::create(['holding_id' => $this->seller->holding_id, 'name' => 'Paper 57', 'type' => 'receipt', 'unit_id' => Unit::value('id'),
            'consumable_category_id' => Category::consumable()->where('consumable_type', 'receipt')->value('id'), 'width_mm' => 57, 'length_m' => 30, 'on_market' => true]));

        $this->get('/catalog'); // the seller's "saved" notice is shown once

        // The buyer finds the model under its main category (subcategories included), never the unticked one.
        $this->actingAs($this->buyer)->get('/market?category='.$this->main->id)->assertOk()
            ->assertSee('Atol Sigma 10')->assertSee('Screen 10')->assertSee('POS Market')->assertDontSee('Internal model')->assertSee('Ask for a quote');
        $this->get('/market?category='.Category::equipment()->whereNull('parent_id')->whereKeyNot($this->main->id)->value('id'))->assertOk()->assertDontSee('Atol Sigma 10');
        $this->get('/market?kind=g')->assertOk()->assertSee('Paper 57')->assertDontSee('Atol Sigma 10');
        $this->get('/market?q=sigma')->assertOk()->assertSee('Atol Sigma 10');

        // A company doesn't see its own items there; a hidden company is not listed.
        $this->actingAs($this->seller)->get('/market')->assertOk()->assertDontSee('Atol Sigma 10')->assertSee('Free until 09.07.2027');
        $this->seller->holding->update(['hidden' => true]);
        $this->actingAs($this->buyer)->get('/market')->assertOk()->assertDontSee('Atol Sigma 10');
    }

    public function test_free_for_six_months_then_shown_only_while_paid(): void
    {
        $this->travelTo(today()->setDate(2027, 1, 10));
        $this->list('Atol Sigma 10');
        $this->travelTo(today()->setDate(2027, 7, 9));
        $this->actingAs($this->buyer)->get('/market')->assertSee('Atol Sigma 10');

        // The free period is over: hidden, not unticked.
        $this->travelTo(today()->setDate(2027, 7, 10));
        $this->get('/market')->assertDontSee('Atol Sigma 10');
        $this->actingAs($this->seller)->get('/market')->assertSee('Ended on 09.07.2027');
        $this->assertTrue(Tenant::asSystem(fn () => Product::sole()->on_market));

        // Only the super admin records a payment; the period goes on from today.
        $this->post("/admin/market/{$this->seller->holding_id}/pay", ['months' => 3])->assertForbidden();
        $admin = User::factory()->superAdmin()->create();
        $this->actingAs($admin)->get('/admin/market')->assertOk()->assertSee('POS Market')->assertSee('09.07.2027');
        $this->post("/admin/market/{$this->seller->holding_id}/pay", ['months' => 30])->assertSessionHasErrors('months');
        $this->post("/admin/market/{$this->seller->holding_id}/pay", ['months' => 3, 'comment' => 'Invoice 12'])->assertSessionHasNoErrors();
        $payment = MarketPayment::sole();
        $this->assertSame([3, 1500000.0, '2027-10-09'], [$payment->months, (float) $payment->amount, $payment->paid_until->toDateString()]);
        $this->actingAs($this->buyer)->get('/market')->assertSee('Atol Sigma 10');

        // Paying again before the end adds to it.
        $this->actingAs($admin)->post("/admin/market/{$this->seller->holding_id}/pay", ['months' => 1])->assertSessionHasNoErrors();
        $this->assertSame('2027-11-09', $this->seller->holding->fresh()->market_paid_until->toDateString());
        $this->actingAs($admin)->get('/admin/market')->assertSee('Invoice 12');

        // The guide states the terms from the config.
        $this->actingAs($this->seller)->get('/help')->assertOk()->assertSee('The first 6 months from your first item are free, then 500 000 UZS per month.');
    }

    public function test_ask_for_a_quote_opens_a_tender_to_the_seller(): void
    {
        $brand = Brand::for($this->sub->id)->first();
        $pos = $this->list('Atol Sigma 10', ['brand_id' => $brand?->id, 'description' => 'Screen 10"']);

        // Not connected, yet the seller is offered, chosen, with the model as the line.
        $this->actingAs($this->buyer)->get('/tenders/create?market=p:'.$pos->id)->assertOk()
            ->assertSee('POS Market')->assertSee('name="suppliers[]" value="'.$this->seller->holding_id.'"', false)->assertSee('Atol Sigma 10');
        // An unlisted or own item gives an empty form.
        $this->actingAs($this->seller)->get('/tenders/create?market=p:'.$pos->id)->assertOk()->assertDontSee('name="suppliers[]" value="'.$this->seller->holding_id.'"', false);

        $this->actingAs($this->buyer)->post('/tenders', ['save' => 'send', 'reply_by' => today()->addDays(5)->toDateString(), 'suppliers' => [$this->seller->holding_id],
            'lines' => [['description' => "Atol Sigma 10\nScreen 10\"", 'category_id' => $this->sub->id, 'brand_id' => $brand?->id, 'quantity' => 4]]])->assertSessionHasNoErrors();
        $this->assertSame('sent', Tender::sole()->status);
        $this->assertSame(1, Tenant::asSystem(fn () => Offer::where('holding_id', $this->seller->holding_id)->count()));
    }
}

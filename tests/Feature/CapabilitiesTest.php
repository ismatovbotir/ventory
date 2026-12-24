<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Company;
use App\Models\Holding;
use App\Models\Product;
use App\Models\Role;
use App\Models\ServiceLink;
use App\Models\User;
use App\Services\Marketplace;
use App\Services\OfferService;
use App\Support\Tenant;
use Database\Seeders\DirectorySeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** A company sells or gives service to others only after the super admin approves "We sell" / "We provide service". */
class CapabilitiesTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private User $admin;

    private Category $category;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DirectorySeeder::class);
        $this->withSession(['locale' => 'en']);
        $this->owner = User::factory()->notApprovedToSupply()->create();
        Tenant::asSystem(fn () => Company::create(['holding_id' => $this->owner->holding_id, 'user_id' => $this->owner->id, 'name' => 'NewSeller', 'tax_id' => '300000009']));
        $this->admin = User::factory()->superAdmin()->create();
        $this->category = Category::equipment()->whereNotNull('parent_id')->firstOrFail();
    }

    private function holding(): Holding
    {
        return $this->owner->holding->fresh();
    }

    public function test_not_approved_company_buys_but_does_not_sell(): void
    {
        $buyer = User::factory()->create(); // approved for both, connected to the new company
        ServiceLink::withoutGlobalScopes()->create(['holding_id' => $buyer->holding_id, 'center_holding_id' => $this->owner->holding_id, 'status' => ServiceLink::ACTIVE, 'user_id' => $buyer->id]);

        $this->assertFalse($this->holding()->sells());
        $this->actingAs($this->owner)->get('/offers')->assertOk()->assertSee('Only companies approved to sell')->assertSee('Ask on Company profile');
        $this->get('/sales')->assertOk()->assertSee('Only companies approved to sell');
        $this->get('/sales/create')->assertForbidden();
        $this->get('/repairs')->assertOk()->assertSee('Only companies approved to give service');
        $this->get('/tenders')->assertOk(); // buying works

        // The Marketplace tick is shown disabled and ignored.
        $this->get('/catalog')->assertOk()->assertSee('Only companies approved to sell list items.');
        $this->post('/catalog', ['name' => 'Atol 1', 'category_id' => $this->category->id, 'on_market' => 1])->assertSessionHasNoErrors();
        $this->assertFalse(Tenant::asSystem(fn () => Product::where('name', 'Atol 1')->sole()->on_market));
        $this->assertNull($this->holding()->market_from);

        // Not offered as a supplier in a tender, though connected.
        $this->assertArrayNotHasKey($this->owner->holding_id, app(OfferService::class)->suppliers($buyer)->all());
    }

    public function test_owner_asks_and_the_super_admin_approves_or_rejects(): void
    {
        // Ticks go to Ventory as requests; only the owner asks.
        $staff = User::factory()->role(Role::ADMIN)->create(['holding_id' => $this->owner->holding_id]);
        $this->actingAs($staff)->put('/company/capabilities', ['sells' => 1])->assertForbidden();
        $this->actingAs($this->owner)->put('/company/capabilities', ['sells' => 1, 'services' => 1])->assertSessionHasNoErrors();
        $this->assertSame(['pending', 'pending'], [$this->holding()->sells, $this->holding()->services]);
        $this->get('/company')->assertOk()->assertSee('Waiting for approval');
        $this->get('/offers')->assertSee('waiting for Ventory');

        // Only the super admin decides; the menu counts the requests.
        $this->post("/admin/tenants/{$this->owner->holding_id}/sells/approve")->assertForbidden();
        $this->actingAs($this->admin)->get('/admin/tenants?status=requests')->assertOk()->assertSee('NewSeller')->assertSee('Selling and service requests (1)');
        $this->post("/admin/tenants/{$this->owner->holding_id}/sells/approve")->assertSessionHasNoErrors();
        $this->post("/admin/tenants/{$this->owner->holding_id}/services/reject", ['reason' => ''])->assertSessionHasErrors('reason');
        $this->post("/admin/tenants/{$this->owner->holding_id}/services/reject", ['reason' => 'No service address'])->assertSessionHasNoErrors();
        $this->post("/admin/tenants/{$this->owner->holding_id}/services/approve")->assertStatus(422); // not asked now
        $this->assertTrue($this->holding()->sells());
        $this->assertSame(['rejected', 'No service address'], [$this->holding()->services, $this->holding()->services_note]);

        // Approved to sell: the Marketplace tick works and Offers opens.
        $this->actingAs($this->owner->fresh())->get('/company')->assertSee('No service address');
        $this->post('/catalog', ['name' => 'Atol 2', 'category_id' => $this->category->id, 'on_market' => 1])->assertSessionHasNoErrors();
        $this->assertTrue(Tenant::asSystem(fn () => Product::where('name', 'Atol 2')->sole()->on_market));
        $this->get('/offers')->assertOk()->assertDontSee('Only companies approved to sell');
        $this->assertTrue(app(Marketplace::class)->sellers()->whereKey($this->owner->holding_id)->exists());

        // Ticking a rejected one again asks once more; unticking stops at once.
        $this->put('/company/capabilities', ['sells' => 0, 'services' => 1])->assertSessionHasNoErrors();
        $this->assertSame([null, 'pending', null], [$this->holding()->sells, $this->holding()->services, $this->holding()->services_note]);
        $this->assertFalse(app(Marketplace::class)->sellers()->whereKey($this->owner->holding_id)->exists());
    }

    public function test_a_company_not_approved_for_service_is_not_found_and_takes_no_repairs(): void
    {
        $chain = User::factory()->create();
        $this->actingAs($chain)->post("/suppliers/{$this->owner->holding_id}/connect")->assertStatus(422);

        $this->owner->holding->update(['services' => Holding::ACTIVE]);
        $this->assertTrue($this->holding()->supplies());
    }
}

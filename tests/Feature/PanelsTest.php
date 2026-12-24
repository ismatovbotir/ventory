<?php

namespace Tests\Feature;

use App\Models\Holding;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** The super admin has its own menu; every company has the same one, narrowed only by a user's role. */
class PanelsTest extends TestCase
{
    use RefreshDatabase;

    private function ownerOf(string ...$types): User
    {
        $holding = Holding::create(['name' => implode('+', $types).' Co', 'types' => $types, 'status' => Holding::ACTIVE]);

        return User::factory()->create(['holding_id' => $holding->id]);
    }

    public function test_one_kind_of_company_has_one_menu(): void
    {
        // The stored types don't matter any more: every company gets inventory and "Sales and service".
        foreach (['retail', 'supplier'] as $type) {
            $this->actingAs($this->ownerOf($type))->withSession(['locale' => 'en'])->get('/home')->assertOk()
                ->assertSee('Devices')->assertSee('Suppliers')->assertSee('Users and roles')->assertSee('Tenders')
                ->assertSee('Sales and service')->assertSee('Repair requests')->assertSee('Sales documents')->assertSee('Service area and models')
                ->assertSee('href="'.route('stock.index').'"', false);
        }

        // Exactly the same links, whatever was stored as the company's type.
        $links = fn (User $u) => preg_match_all('~<nav[^>]*>.*?</nav>~s', $this->actingAs($u)->withSession(['locale' => 'en'])->get('/home')->getContent(), $nav)
            ? (preg_match_all('~href="([^"]+)"~', implode('', $nav[0]), $m) ? $m[1] : []) : [];
        $retail = $links($this->ownerOf('retail'));
        $this->assertNotEmpty($retail);
        $this->assertSame($retail, $links($this->ownerOf('supplier')));
        $this->assertSame($retail, $links($this->ownerOf('retail', 'supplier')));
    }

    public function test_menu_is_grouped_by_job(): void
    {
        $html = $this->actingAs($this->ownerOf('retail', 'supplier'))->withSession(['locale' => 'en'])->get('/home')->assertOk()->getContent();

        $sections = ['Overview', 'Structure', 'Catalog', 'Inventory', 'Service', 'Purchasing', 'Sales and service', 'Partners'];
        preg_match_all('~<summary class="sec">([^<]+)</summary>~', $html, $found);
        $this->assertSame($sections, array_map(fn ($s) => html_entity_decode(trim($s)), $found[1]));
    }

    public function test_purchaser_buys_and_sales_manager_sells(): void
    {
        $owner = $this->ownerOf('retail', 'supplier');
        $purchaser = User::factory()->role(Role::PURCHASER)->create(['holding_id' => $owner->holding_id]);
        $sales = User::factory()->role(Role::SALES)->create(['holding_id' => $owner->holding_id]);

        foreach (['purchasing.manage', 'purchases.accept', 'catalog.manage'] as $ability) {
            $this->assertTrue($purchaser->can($ability), $ability);
        }
        foreach (['offers.manage', 'sales.manage', 'stock.manage', 'team.manage'] as $ability) {
            $this->assertFalse($purchaser->can($ability), $ability);
        }
        foreach (['offers.manage', 'sales.manage', 'service.partners', 'catalog.manage'] as $ability) {
            $this->assertTrue($sales->can($ability), $ability);
        }
        foreach (['purchasing.manage', 'purchases.accept', 'stock.manage', 'team.manage'] as $ability) {
            $this->assertFalse($sales->can($ability), $ability);
        }

        $this->actingAs($purchaser)->get('/tenders')->assertOk();
        $this->get('/purchases')->assertOk();
        $this->get('/offers')->assertForbidden();
        $this->get('/sales')->assertForbidden();

        $this->actingAs($sales)->get('/offers')->assertOk();
        $this->get('/sales')->assertOk();
        $this->get('/coverage')->assertOk();
        $this->get('/tenders')->assertForbidden();
        $this->get('/purchases')->assertForbidden();

        // The owner and admins can give both roles on Users and roles.
        $this->actingAs($owner)->withSession(['locale' => 'en'])->get('/users')->assertOk()->assertSee('Purchaser')->assertSee('Sales manager');
    }

    public function test_retail_chain_that_is_also_a_supplier_shows_shared_pages_once(): void
    {
        $html = $this->actingAs($this->ownerOf('retail', 'supplier'))->withSession(['locale' => 'en'])->get('/home')->assertOk()
            ->assertSee('Repair requests')->assertSee('Devices')->getContent();

        // Pages of both menus (consumables, maintenance) are listed once.
        $this->assertSame(1, substr_count($html, 'href="'.route('consumables.index').'"'));
        $this->assertSame(1, substr_count($html, 'href="'.route('maintenance.index').'"'));
    }

    public function test_owners_of_every_type_manage_their_team(): void
    {
        foreach (['retail', 'supplier'] as $type) {
            $owner = $this->ownerOf($type);
            $this->actingAs($owner)->get('/users')->assertOk();
            $this->get('/help')->assertOk();
        }
    }
}

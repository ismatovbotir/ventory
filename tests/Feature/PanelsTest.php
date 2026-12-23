<?php

namespace Tests\Feature;

use App\Models\Holding;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Each company type gets its own side menu. */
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

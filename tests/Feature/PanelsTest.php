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

    public function test_retail_chain_panel(): void
    {
        $this->actingAs($this->ownerOf('retail'))->withSession(['locale' => 'en'])->get('/home')->assertOk()
            ->assertSee('Devices')->assertSee('Suppliers')->assertSee('Users and roles')
            ->assertSee('Tenders')->assertDontSee('Repair requests')->assertDontSee('Sales documents');
    }

    public function test_supplier_panel(): void
    {
        $this->actingAs($this->ownerOf('supplier'))->withSession(['locale' => 'en'])->get('/home')->assertOk()
            ->assertSee('Repair requests')->assertSee('Service area and models')->assertSee('Tenders')->assertSee('Sales documents')
            ->assertSee('href="'.route('catalog.index').'"', false)->assertSee('href="'.route('consumables.index').'"', false)
            ->assertDontSee('href="'.route('stock.index').'"', false);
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

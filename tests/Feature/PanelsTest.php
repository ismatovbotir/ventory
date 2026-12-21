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
            ->assertSee('Devices')->assertSee('Service centers')->assertSee('Users and roles')
            ->assertDontSee('Repair requests')->assertDontSee('Tenders');
    }

    public function test_service_center_panel(): void
    {
        $this->actingAs($this->ownerOf('service'))->withSession(['locale' => 'en'])->get('/home')->assertOk()
            ->assertSee('Repair requests')->assertSee('Service area and models')->assertSee('Spare parts warehouse')
            ->assertSee('href="'.route('catalog.index').'"', false)
            ->assertDontSee('href="'.route('stock.index').'"', false)->assertDontSee('Tenders');
    }

    public function test_equipment_seller_panel(): void
    {
        $this->actingAs($this->ownerOf('seller'))->withSession(['locale' => 'en'])->get('/home')->assertOk()
            ->assertSee('Tenders')->assertSee('Products')->assertSee('Users and roles')
            ->assertSee('href="'.route('catalog.index').'"', false)->assertSee('href="'.route('consumables.index').'"', false)
            ->assertDontSee('href="'.route('stock.index').'"', false)->assertDontSee('Repair requests');
    }

    public function test_seller_that_also_repairs_gets_both_menus(): void
    {
        $this->actingAs($this->ownerOf('seller', 'service'))->withSession(['locale' => 'en'])->get('/home')->assertOk()
            ->assertSee('Tenders')->assertSee('Repair requests')->assertSee('Service area and models')
            ->assertDontSee('href="'.route('stock.index').'"', false);
    }

    public function test_retail_chain_with_own_service_shows_shared_pages_once(): void
    {
        $html = $this->actingAs($this->ownerOf('retail', 'service'))->withSession(['locale' => 'en'])->get('/home')->assertOk()
            ->assertSee('Repair requests')->assertSee('Devices')->getContent();

        // Consumables (retail) and the spare parts warehouse (service) are one page: listed once.
        $this->assertSame(1, substr_count($html, 'href="'.route('consumables.index').'"'));
        $this->assertSame(1, substr_count($html, 'href="'.route('maintenance.index').'"'));
    }

    public function test_owners_of_every_type_manage_their_team(): void
    {
        foreach (['retail', 'service', 'seller'] as $type) {
            $owner = $this->ownerOf($type);
            $this->actingAs($owner)->get('/users')->assertOk();
            $this->get('/help')->assertOk();
        }
    }
}

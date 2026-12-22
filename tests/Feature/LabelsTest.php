<?php

namespace Tests\Feature;

use App\Models\Asset;
use App\Models\Branch;
use App\Models\Category;
use App\Models\Company;
use App\Models\LabelTemplate;
use App\Models\Product;
use App\Models\Region;
use App\Models\Role;
use App\Models\Ticket;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\StockService;
use Database\Seeders\DirectorySeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LabelsTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private Product $atol;

    private Branch $branch;

    private Asset $installed;

    private Asset $stored;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DirectorySeeder::class);
        $this->owner = User::factory()->create();
        $this->actingAs($this->owner)->withSession(['locale' => 'en']);
        Company::create(['holding_id' => $this->owner->holding_id, 'name' => 'SavdoMart LLC', 'brand' => 'SavdoMart', 'phone' => '+998 71 200 00 00', 'user_id' => $this->owner->id]);
        $region = Region::value('id');
        $warehouse = Warehouse::create(['name' => 'Central', 'region_id' => $region, 'user_id' => $this->owner->id, 'is_central' => true]);
        $this->branch = Branch::create(['name' => 'Chilonzor', 'region_id' => $region]);
        $this->atol = Product::create(['name' => 'ATOL 30F', 'category_id' => Category::where('en', 'Cash register')->value('id')]);
        $stock = app(StockService::class);
        [$this->installed, $this->stored] = $stock->receive($warehouse, $this->atol, ['AT1', 'AT2'], [], $this->owner)->all();
        $stock->move(collect([$this->installed]), 'issue', ['branch_id' => $this->branch->id], $this->owner);
    }

    public function test_labels_are_printed_with_a_qr_for_each_device(): void
    {
        $this->assertSame(27, LabelTemplate::count()); // from the seeder: 9 labels, 3 price tags, 9 receipt papers, 6 ribbons; the 4-column 80 × 40 is not offered for device labels
        $this->get('/labels')->assertOk()->assertSee('100 × 100 mm')->assertDontSee('80 × 40 mm')->assertDontSee('65 × 40 mm');

        // ID on top, then the QR, then serial, ERP number and model.
        app(StockService::class)->setErpNumber($this->installed, 'OS-77', $this->owner);
        $this->get('/labels?assets[]='.$this->installed->id)->assertOk()
            ->assertSeeInOrder(['class="lbl-id"', $this->installed->inventory_number, 'class="lbl-qr"', '<svg', $this->installed->serial, 'OS-77', $this->atol->name], false)
            ->assertSee('58 × 40 mm')->assertSee('size:58mm 40mm', false)->assertDontSee($this->stored->inventory_number);
        $token = $this->installed->fresh()->label_token;
        $this->assertNotNull($token);
        $this->assertNull($this->stored->fresh()->label_token);

        // All devices of ticked models; A4, two copies of each.
        $this->get('/labels?products[]='.$this->atol->id.'&layout=a4&copies=2')->assertOk()
            ->assertSee($this->stored->inventory_number)->assertSee('size:A4', false)->assertSee(__('Print :count labels', ['count' => 4]));
        $this->assertSame($token, $this->installed->fresh()->label_token); // printing again keeps the QR

        // Buttons on the lists; viewers can't print.
        $this->get('/catalog')->assertSee(route('labels.index'), false);
        $this->get('/stock/'.$this->installed->id)->assertSee(__('New QR code'));
        $viewer = User::factory()->role(Role::VIEWER)->create(['holding_id' => $this->owner->holding_id]);
        $this->actingAs($viewer)->get('/labels?assets[]='.$this->installed->id)->assertForbidden();
        $this->actingAs(User::factory()->create())->get('/labels?assets[]='.$this->installed->id)->assertOk()->assertDontSee($this->installed->inventory_number);
    }

    public function test_the_qr_opens_a_public_page_that_opens_tickets(): void
    {
        $this->get('/labels?assets[]='.$this->installed->id.'&assets[]='.$this->stored->id);
        $token = $this->installed->fresh()->label_token;
        auth()->logout();

        $this->get('/d/'.$token)->assertOk()->assertSee('ATOL 30F')->assertSee($this->installed->inventory_number)->assertSee('+998 71 200 00 00');
        $this->post('/d/'.$token, ['type' => 'device', 'contact_name' => 'Dilnoza', 'contact_phone' => '+998 90 123 45 67'])->assertSessionHasErrors('description');
        $this->post('/d/'.$token, ['type' => 'device', 'contact_name' => 'Dilnoza', 'contact_phone' => 'call me'])->assertSessionHasErrors('contact_phone');
        $this->post('/d/'.$token, ['type' => 'device', 'contact_name' => 'Dilnoza', 'contact_phone' => '+998 90 123 45 67', 'description' => 'Drawer does not open'])
            ->assertRedirect('/d/'.$token)->assertSessionHas('status');
        $this->post('/d/'.$token, ['type' => 'consumables', 'contact_name' => 'Dilnoza', 'contact_phone' => '+998 90 123 45 67'])->assertSessionHasNoErrors();

        $tickets = Ticket::withoutGlobalScopes()->orderBy('number')->get();
        $this->assertSame(['qr', 'qr'], $tickets->pluck('source')->all());
        $this->assertSame([Ticket::DEVICE, Ticket::CONSUMABLES], $tickets->pluck('type')->all());
        $this->assertSame([$this->branch->id, $this->installed->id, 'Dilnoza', null, $this->owner->id],
            [$tickets[0]->branch_id, $tickets[0]->asset_id, $tickets[0]->contact_name, $tickets[0]->opened_by, $tickets[0]->assignee_id]); // the serving warehouse's person

        // A device in a warehouse can't send requests; unknown and renewed tokens are 404.
        $this->get('/d/'.$this->stored->fresh()->label_token)->assertOk()->assertSee(__('This device is not in use at a branch now, so requests cannot be sent from it.'));
        $this->post('/d/'.$this->stored->fresh()->label_token, ['type' => 'consumables', 'contact_name' => 'A', 'contact_phone' => '+998901234567'])->assertNotFound();
        $this->get('/d/nope')->assertNotFound();
        $this->actingAs($this->owner)->post('/stock/'.$this->installed->id.'/label')->assertSessionHas('status');
        auth()->logout();
        $this->get('/d/'.$token)->assertNotFound();
    }
}

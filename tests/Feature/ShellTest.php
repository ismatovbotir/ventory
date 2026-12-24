<?php

namespace Tests\Feature;

use App\Models\Asset;
use App\Models\Category;
use App\Models\Product;
use App\Models\Region;
use App\Models\StockReceipt;
use App\Models\User;
use App\Models\Warehouse;
use Database\Seeders\DirectorySeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** The app shell: breadcrumbs, the current menu item, the search box, the dashboard's work list, the confirm dialog. */
class ShellTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private Warehouse $central;

    private Product $model;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DirectorySeeder::class);
        $this->withSession(['locale' => 'en']);
        $this->owner = User::factory()->create();
        $this->actingAs($this->owner);
        $this->model = Product::create(['name' => 'ATOL 30F', 'part_number' => '30F', 'category_id' => Category::where('en', 'Cash register')->value('id')]);
        $this->central = Warehouse::create(['name' => 'Central', 'region_id' => Region::value('id')]);
    }

    private function receive(array $serials, string $save = 'post'): StockReceipt
    {
        $this->post('/stock/receive', ['date' => today()->toDateString(), 'supplier_inn' => '305123456', 'invoice_number' => 'INV-1', 'warehouse_id' => $this->central->id,
            'lines' => array_map(fn ($s) => ['product_id' => $this->model->id, 'serial' => $s], $serials), 'confirm' => 1, 'save' => $save])->assertSessionHasNoErrors();

        return StockReceipt::latest('number')->firstOrFail();
    }

    public function test_pages_show_where_you_are(): void
    {
        $receipt = $this->receive(['SN1']);

        // A list: section › group › page; the page's own name is not a link to itself.
        $this->get('/receipts')->assertOk()->assertSee('class="crumbs', false)->assertSeeInOrder(['Inventory', 'Receipts', 'Devices'])
            ->assertSee('<title>Receipts · Ventory</title>', false);
        // A document has no menu item of its own: its module's item is lit and leads back to the list.
        $this->get("/receipts/{$receipt->id}")->assertOk()->assertSee('data-fold="Inventory/Receipts" data-current open', false)
            ->assertSee('<a href="'.route('receipts.index').'">Devices</a>', false)->assertSee('class="doc-steps', false);
        // Receiving belongs to Receipts, not to Devices.
        $this->get('/stock/receive')->assertOk()->assertSee('data-fold="Inventory/Receipts" data-current open', false);
        // Every delete asks first (resources/js/app.js opens this dialog).
        $this->get('/home')->assertSee('id="confirm-modal"', false)->assertSee('Are you sure?');
    }

    public function test_search_opens_documents_and_devices_and_lists_the_rest(): void
    {
        $receipt = $this->receive(['SN100', 'SN200']);
        $device = Asset::where('serial', 'SN100')->sole();

        $this->get('/home')->assertSee('action="'.route('search').'"', false);
        $this->get('/search?q=rc-1')->assertRedirect(route('receipts.show', $receipt));
        $this->get('/search?q=RC-000001')->assertRedirect(route('receipts.show', $receipt));
        $this->get('/search?q=sn100')->assertRedirect(route('stock.show', $device));
        $this->get('/search?q=SN')->assertOk()->assertSee('SN100')->assertSee('SN200')->assertSee('Devices');
        $this->get('/search?q=atol')->assertOk()->assertSee('ATOL 30F')->assertSee('Model catalog');
        $this->get('/search?q=Central')->assertOk()->assertSee(route('locations.show', $this->central));
        $this->get('/search?q=nothing-like-this')->assertOk()->assertSee('Nothing found for');

        // Another company finds nothing of this one, by text or by number.
        $this->actingAs(User::factory()->create());
        $this->get('/search?q=SN100')->assertOk()->assertSee('Nothing found for');
        $this->get('/search?q=RC-000001')->assertOk()->assertSee('Nothing found for');
        $this->get('/search?q=atol')->assertOk()->assertDontSee('ATOL 30F');
    }

    public function test_dashboard_lists_what_needs_attention_with_links(): void
    {
        $this->get('/home')->assertOk()->assertSee('Needs attention')->assertSee('No alerts. Everything is in order.');

        $this->receive(['SN1'], 'draft');
        $this->get('/home')->assertOk()->assertSee('Draft receipts not posted: 1.')->assertSee(route('receipts.index', ['status' => 'draft']), false)
            ->assertSee('href="'.route('stock.index', ['status' => 'faulty']).'"', false); // the number cards open the filtered list

        // A line is shown only to a role that may act on it.
        $viewer = User::factory()->staff()->create(['holding_id' => $this->owner->holding_id]);
        $this->actingAs($viewer)->get('/home')->assertOk()->assertDontSee('Draft receipts not posted');
    }
}

<?php

namespace Tests\Feature;

use App\Models\Asset;
use App\Models\Branch;
use App\Models\Category;
use App\Models\Consumable;
use App\Models\ConsumableMovement;
use App\Models\Product;
use App\Models\Region;
use App\Models\Role;
use App\Models\ServiceRequest;
use App\Models\Ticket;
use App\Models\TicketEvent;
use App\Models\Unit;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\ConsumableService;
use App\Services\ServiceRequestService;
use App\Services\StockService;
use App\Services\TicketService;
use Database\Seeders\DirectorySeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use LogicException;
use Tests\TestCase;

class TicketsTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private User $keeper;

    private User $cashier;

    private Branch $branch;

    private Branch $other;

    private Warehouse $central;

    private Product $atol;

    private Asset $device;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DirectorySeeder::class);
        $this->owner = User::factory()->create();
        $this->actingAs($this->owner)->withSession(['locale' => 'en']);
        $region = Region::value('id');
        $this->central = Warehouse::create(['name' => 'Central', 'region_id' => $region]);
        $this->branch = Branch::create(['name' => 'Chilonzor', 'region_id' => $region]);
        $this->other = Branch::create(['name' => 'Yunusobod', 'region_id' => $region]);
        $this->keeper = User::factory()->role(Role::WAREHOUSE)->create(['holding_id' => $this->owner->holding_id, 'name' => 'Aziz']);
        $this->cashier = User::factory()->role(Role::BRANCH)->create(['holding_id' => $this->owner->holding_id, 'name' => 'Dilnoza']);
        $this->cashier->branches()->attach($this->branch);

        $stock = app(StockService::class);
        $this->atol = Product::create(['name' => 'ATOL 30F', 'category_id' => Category::where('en', 'Cash register')->value('id')]);
        $units = $stock->receive($this->central, $this->atol, ['AT1', 'AT2', 'AT3'], [], $this->owner);
        $stock->move(collect([$units[0]]), 'issue', ['branch_id' => $this->branch->id], $this->owner);
        $this->device = $units[0]->fresh();
    }

    public function test_branch_staff_open_a_device_ticket_and_a_handler_takes_it(): void
    {
        // Opened from the device by serial: the ticket goes to the device's branch.
        $this->actingAs($this->cashier)->get('/tickets?new=1&asset=AT1')->assertOk()->assertSee('value="AT1"', false);
        $this->actingAs($this->cashier)->post('/tickets', ['type' => 'device', 'asset' => 'at1', 'description' => 'Does not print', 'priority' => 'high'])
            ->assertSessionHasNoErrors()->assertRedirect();
        $ticket = Ticket::sole();
        $this->assertSame(['TK-000001', 'new', $this->branch->id, $this->device->id, $this->cashier->id, 'web'],
            [$ticket->code(), $ticket->status, $ticket->branch_id, $ticket->asset_id, $ticket->opened_by, $ticket->source]);

        // A problem needs a description; a device outside the cashier's branches is "not found".
        $this->actingAs($this->cashier)->post('/tickets', ['type' => 'device', 'asset' => 'AT1'])->assertSessionHasErrors('description');
        $this->actingAs($this->cashier)->post('/tickets', ['type' => 'device', 'asset' => 'AT2', 'description' => 'x'])->assertSessionHasErrors('asset');

        // Branch staff can't handle tickets; the warehouse keeper takes responsibility.
        $this->actingAs($this->cashier)->post("/tickets/{$ticket->id}/take")->assertForbidden();
        $this->actingAs($this->keeper)->get("/tickets/{$ticket->id}")->assertOk()->assertSee(__('Take responsibility'));
        $this->actingAs($this->keeper)->post("/tickets/{$ticket->id}/take")->assertSessionHasNoErrors();
        $this->assertSame([Ticket::IN_PROGRESS, $this->keeper->id], [$ticket->fresh()->status, $ticket->fresh()->assignee_id]);

        // Handed over to the owner; the history keeps every step and who did it.
        $this->actingAs($this->keeper)->post("/tickets/{$ticket->id}/assign", ['assignee_id' => $this->owner->id])->assertSessionHasNoErrors();
        $this->actingAs($this->keeper)->post("/tickets/{$ticket->id}/assign", ['assignee_id' => $this->cashier->id])->assertSessionHasErrors('assignee_id');
        $this->actingAs($this->cashier)->post("/tickets/{$ticket->id}/comment", ['comment' => 'Still broken'])->assertRedirect();
        $this->actingAs($this->owner)->post("/tickets/{$ticket->id}/status", ['status' => 'rejected'])->assertSessionHasErrors('comment');
        $this->actingAs($this->owner)->post("/tickets/{$ticket->id}/status", ['status' => 'new'])->assertSessionHasErrors('status');
        $this->actingAs($this->owner)->post("/tickets/{$ticket->id}/status", ['status' => 'done', 'comment' => 'Cleaned the head'])->assertSessionHasNoErrors();
        $this->assertNotNull($ticket->fresh()->closed_at);

        $events = TicketEvent::where('ticket_id', $ticket->id)->orderBy('created_at')->orderBy('id')->get();
        $this->assertSame(['created', 'taken', 'status', 'assigned', 'comment', 'status'], $events->pluck('type')->all());
        $this->assertSame([$this->cashier->id, $this->keeper->id, $this->keeper->id, $this->keeper->id, $this->cashier->id, $this->owner->id], $events->pluck('user_id')->all());
        $this->actingAs($this->cashier)->get("/tickets/{$ticket->id}")->assertOk()
            ->assertSee(__('Took responsibility'))->assertSee(__('Made :name responsible', ['name' => $this->owner->name]))->assertSee('Cleaned the head');
        $this->expectException(LogicException::class);
        $events->first()->update(['comment' => 'changed']);
    }

    public function test_tickets_go_to_the_warehouse_serving_the_branch(): void
    {
        $north = Warehouse::create(['name' => 'North', 'region_id' => $this->central->region_id, 'user_id' => $this->keeper->id]);
        // Two warehouses in the region and none chosen: not clear, so no warehouse.
        $this->actingAs($this->cashier)->post('/tickets', ['type' => 'device', 'asset' => 'AT1', 'description' => 'x'])->assertSessionHasNoErrors();
        $this->assertNull(Ticket::latest('number')->first()->warehouse_id);

        // The branch is served by North: its tickets go there and to its responsible person, still "new".
        $this->actingAs($this->owner)->get('/locations?edit='.$this->branch->id)->assertOk()->assertSee(__('Served by warehouse'));
        $this->actingAs($this->owner)->put('/locations/'.$this->branch->id, ['name' => 'Chilonzor', 'region_id' => $this->branch->region_id, 'warehouse_id' => $north->id])->assertSessionHasNoErrors();
        $this->assertSame($north->id, $this->branch->fresh()->warehouse_id);
        $this->actingAs($this->cashier)->post('/tickets', ['type' => 'device', 'asset' => 'AT1', 'description' => 'y'])->assertSessionHasNoErrors();
        $ticket = Ticket::latest('number')->first();
        $this->assertSame([$north->id, $this->keeper->id, Ticket::NEW], [$ticket->warehouse_id, $ticket->assignee_id, $ticket->status]);
        $this->assertSame(['created', 'assigned'], $ticket->events()->pluck('type')->all());

        $this->actingAs($this->keeper)->get('/tickets?tab=mine')->assertSee($ticket->code());
        $this->actingAs($this->keeper)->get('/tickets?warehouse='.$north->id)->assertSee($ticket->code())->assertDontSee('TK-000001');
        $this->actingAs($this->keeper)->get("/tickets/{$ticket->id}")->assertSee(__('Take responsibility'))->assertSee(__('Automatically'));
        $this->actingAs($this->keeper)->post("/tickets/{$ticket->id}/take")->assertSessionHasNoErrors();
        $this->assertSame(Ticket::IN_PROGRESS, $ticket->fresh()->status);
    }

    public function test_lists_tabs_and_visibility(): void
    {
        $service = app(TicketService::class);
        $mine = $service->open(['type' => 'equipment', 'branch_id' => $this->branch->id, 'product_id' => $this->atol->id, 'quantity' => 1], $this->owner);
        $service->take($mine, $this->keeper);
        $service->open(['type' => 'equipment', 'branch_id' => $this->other->id, 'product_id' => $this->atol->id, 'quantity' => 2, 'description' => 'Second lane'], $this->owner);

        $this->actingAs($this->keeper)->get('/tickets')->assertOk()->assertSee('TK-000001')->assertSee('TK-000002');
        $this->actingAs($this->keeper)->get('/tickets?tab=mine')->assertSee('TK-000001')->assertDontSee('TK-000002');
        $this->actingAs($this->keeper)->get('/tickets?tab=unassigned')->assertDontSee('TK-000001')->assertSee('TK-000002');
        // Branch staff see their branches only; other companies get 404.
        $this->actingAs($this->cashier)->get('/tickets')->assertSee('TK-000001')->assertDontSee('TK-000002');
        $this->actingAs($this->cashier)->post('/tickets', ['type' => 'equipment', 'branch_id' => $this->other->id, 'product_id' => $this->atol->id, 'quantity' => 1])->assertForbidden();
        $this->actingAs(User::factory()->create())->get("/tickets/{$mine->id}")->assertNotFound();
        $viewer = User::factory()->role(Role::VIEWER)->create(['holding_id' => $this->owner->holding_id]);
        $this->actingAs($viewer)->post('/tickets', ['type' => 'equipment', 'branch_id' => $this->branch->id, 'product_id' => $this->atol->id, 'quantity' => 1])->assertForbidden();
    }

    public function test_actions_issue_consumables_devices_and_send_to_service(): void
    {
        // Consumables: issued from a warehouse to the branch, the ticket is done.
        $paper = Consumable::create(['name' => 'Thermal paper 57 mm', 'type' => 'receipt', 'unit_id' => Unit::where('en', 'roll')->value('id')]);
        app(ConsumableService::class)->receive($paper, $this->central, 50, $this->owner);
        $this->actingAs($this->cashier)->post('/tickets', ['type' => 'consumables', 'branch_id' => $this->branch->id, 'consumable_id' => $paper->id, 'quantity' => 10])->assertSessionHasNoErrors();
        $rolls = Ticket::where('type', 'consumables')->sole();
        $this->actingAs($this->keeper)->get("/tickets/{$rolls->id}")->assertSee('Thermal paper 57 mm — Central · 50');
        $this->actingAs($this->keeper)->post("/tickets/{$rolls->id}/issue", ['from' => $paper->id.'|'.$this->central->id, 'quantity' => 10])->assertSessionHasNoErrors();
        $this->assertSame([Ticket::DONE, $this->keeper->id], [$rolls->fresh()->status, $rolls->fresh()->assignee_id]);
        $this->assertEquals(40, app(ConsumableService::class)->stock($paper, $this->central));

        // Scanned from a device (QR on the cash register): only the device ID and the type; the item is chosen when issuing.
        $paper->update(['category_id' => $this->atol->category_id]);
        $tape = Consumable::create(['name' => 'Label 58x40', 'type' => 'label', 'unit_id' => $paper->unit_id, 'category_id' => Category::where('en', 'Scale')->value('id')]);
        app(ConsumableService::class)->receive($tape, $this->central, 5, $this->owner);
        $this->actingAs($this->cashier)->post('/tickets', ['type' => 'consumables', 'asset' => 'AT1'])->assertSessionHasNoErrors();
        $scanned = Ticket::where('type', 'consumables')->whereNotNull('asset_id')->sole();
        $this->assertSame([$this->branch->id, null, null], [$scanned->branch_id, $scanned->consumable_id, $scanned->quantity]);
        $this->actingAs($this->keeper)->get("/tickets/{$scanned->id}")->assertOk()
            ->assertSee(__('Scanned device ID'))->assertSee($this->device->inventory_number)
            ->assertSee('Thermal paper 57 mm — Central · 40')->assertDontSee('Label 58x40 —'); // only items that fit the device
        $this->actingAs($this->keeper)->post("/tickets/{$scanned->id}/issue", ['from' => $paper->id.'|'.$this->central->id, 'quantity' => 2])->assertSessionHasNoErrors();
        $this->assertSame($this->device->id, ConsumableMovement::where('type', 'issue')->latest('created_at')->latest('id')->first()->asset_id);
        $this->actingAs($this->cashier)->post('/tickets', ['type' => 'consumables', 'branch_id' => $this->branch->id])->assertSessionHasErrors('consumable_id');

        // A problem ticket shows the device.
        $this->actingAs($this->cashier)->post('/tickets', ['type' => 'device', 'asset' => 'AT1', 'description' => 'Paper jam'])->assertSessionHasNoErrors();
        $jam = Ticket::where('type', 'device')->sole();
        $this->actingAs($this->keeper)->get("/tickets/{$jam->id}")->assertSee('ATOL 30F')->assertSee('AT1')->assertSee(__('Warranty until'));
        $jam->delete();

        // Equipment: chosen devices of the asked model are issued to the branch.
        $this->actingAs($this->cashier)->post('/tickets', ['type' => 'equipment', 'branch_id' => $this->branch->id, 'product_id' => $this->atol->id, 'quantity' => 1])->assertSessionHasNoErrors();
        $more = Ticket::where('type', 'equipment')->sole();
        $at2 = Asset::where('serial', 'AT2')->sole();
        $this->actingAs($this->keeper)->post("/tickets/{$more->id}/issue", ['assets' => [$at2->id]])->assertSessionHasNoErrors();
        $this->assertSame([Asset::INSTALLED, $this->branch->id, Ticket::DONE], [$at2->fresh()->status, $at2->fresh()->branch_id, $more->fresh()->status]);

        // Device problem: a service request is created and the ticket waits for it.
        $link = app(ServiceRequestService::class)->addOutside(['name' => 'Master Fix'], $this->owner);
        $this->actingAs($this->cashier)->post('/tickets', ['type' => 'device', 'asset' => 'AT1', 'description' => 'Display is dark'])->assertSessionHasNoErrors();
        $broken = Ticket::where('type', 'device')->sole();
        $this->actingAs($this->owner)->post("/tickets/{$broken->id}/service", ['service_link_id' => $link->id])->assertSessionHasNoErrors();
        $request = ServiceRequest::sole();
        $this->assertSame([Ticket::WAITING, $request->id, 'Display is dark'], [$broken->fresh()->status, $broken->fresh()->service_request_id, $request->fault]);
        $this->actingAs($this->owner)->get("/tickets/{$broken->id}")->assertSee($request->code());
    }
}

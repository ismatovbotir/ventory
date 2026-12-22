<?php

namespace Tests\Feature;

use App\Models\Area;
use App\Models\Asset;
use App\Models\AssetMovement;
use App\Models\Branch;
use App\Models\Category;
use App\Models\Employee;
use App\Models\Handover;
use App\Models\Product;
use App\Models\Region;
use App\Models\Role;
use App\Models\Spot;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\LabelService;
use App\Services\StockService;
use App\Support\PlaceCode;
use Database\Seeders\DirectorySeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Handover documents. With the badge setting on (setUp), devices are reserved until the badge is scanned; off, they move when saved. */
class HandoverTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private Warehouse $central;

    private Branch $branch;

    private Spot $kassa;

    private Employee $cashier;

    private Employee $guard;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DirectorySeeder::class);
        $this->owner = User::factory()->create();
        $this->owner->holding->update(['handover_badge' => true]);
        $this->actingAs($this->owner)->withSession(['locale' => 'en']);
        $region = Region::value('id');
        $this->central = Warehouse::create(['name' => 'Central', 'region_id' => $region, 'is_central' => true]);
        $this->branch = Branch::create(['name' => 'Chilonzor', 'region_id' => $region]);
        $this->kassa = Spot::create(['branch_id' => $this->branch->id, 'name' => 'Kassa 3']);
        $this->cashier = Employee::create(['name' => 'Malika', 'position' => 'Cashier']);
        $this->guard = Employee::create(['name' => 'Botir']);
        $model = Product::create(['name' => 'ATOL 30F', 'category_id' => Category::value('id')]);
        app(StockService::class)->receive($this->central, $model, ['A1', 'A2', 'A3'], [], $this->owner);
    }

    private function unit(string $serial): Asset
    {
        return Asset::where('serial', $serial)->sole();
    }

    private function make(string $type, array $serials, Employee $who, array $data = [], array $faulty = [])
    {
        return $this->from('/handovers/create?type='.$type)->post('/handovers', $data + ['type' => $type, 'employee_id' => $who->id,
            'items' => array_map(fn ($s) => ['asset_id' => $this->unit($s)->id, 'faulty' => in_array($s, $faulty, true) ? 1 : null], $serials)]);
    }

    private function scan(Handover $doc, string $code)
    {
        return $this->from('/handovers/'.$doc->id)->post("/handovers/{$doc->id}/confirm", ['code' => $code]);
    }

    private function give(array $serials, Employee $who): Handover
    {
        $this->make('give', $serials, $who, ['branch_id' => $this->branch->id, 'place' => 's:'.$this->kassa->id])->assertSessionHasNoErrors();
        $doc = Handover::latest('number')->first();
        $this->scan($doc, $who->badge_code)->assertSessionHasNoErrors();

        return $doc->fresh();
    }

    public function test_devices_move_only_after_the_receivers_badge(): void
    {
        $this->get('/handovers/create?type=give')->assertOk()->assertSee('Malika, Cashier')->assertSee('Kassa 3');
        $this->make('give', ['A1', 'A2'], $this->cashier, ['branch_id' => $this->branch->id, 'place' => 's:'.$this->kassa->id])->assertSessionHasNoErrors();
        $doc = Handover::sole();
        $this->assertSame(['HO-000001', 'waiting'], [$doc->code(), $doc->status]);
        $this->assertSame([Asset::IN_WH, null], [$this->unit('A1')->status, $this->unit('A1')->employee_id]);
        $this->get("/handovers/{$doc->id}")->assertOk()->assertSee('Scan the badge of Malika')->assertDontSee($this->cashier->badge_code);
        $this->get('/stock/'.$this->unit('A1')->id)->assertOk()->assertSee('HO-000001');

        // Reserved: no other way out, nor a second handover.
        $this->post('/stock/move', ['assets' => [$this->unit('A1')->id], 'action' => 'issue', 'branch_id' => $this->branch->id])->assertSessionHasErrors('assets');
        $this->post('/corrections', ['type' => 'writeoff', 'save' => 'post', 'date' => today()->toDateString(), 'lines' => [['asset_id' => $this->unit('A1')->id, 'reason' => 'x']]])->assertSessionHasErrors('lines');
        $this->make('give', ['A1'], $this->guard, ['branch_id' => $this->branch->id])->assertSessionHasErrors('items');

        // Unknown badge, someone else's badge.
        $this->scan($doc, 'NOBODY-1')->assertSessionHasErrors('code');
        $this->scan($doc, $this->guard->badge_code)->assertSessionHasErrors('code');
        $this->assertSame(Asset::IN_WH, $this->unit('A1')->status);

        $this->scan($doc, ' '.strtolower($this->cashier->badge_code).' ')->assertSessionHasNoErrors();
        $a1 = $this->unit('A1');
        $this->assertSame([Asset::INSTALLED, null, $this->branch->id, $this->branch->mainArea->id, $this->kassa->id, $this->cashier->id, today()->toDateString()],
            [$a1->status, $a1->warehouse_id, $a1->branch_id, $a1->area_id, $a1->spot_id, $a1->employee_id, $a1->installed_at->toDateString()]);
        $move = AssetMovement::where('asset_id', $a1->id)->where('type', 'issue')->sole();
        $this->assertSame(['HO-000001', $this->cashier->id], [$move->comment, $move->to_employee_id]);
        $this->assertSame(['confirmed', $this->owner->id], [$doc->fresh()->status, $doc->fresh()->confirmed_by]);

        // Closed: neither confirmed again nor cancelled.
        $this->scan($doc, $this->cashier->badge_code)->assertSessionHasErrors('code');
        $this->post("/handovers/{$doc->id}/cancel")->assertSessionHasErrors('code');
        $this->get('/handovers')->assertOk()->assertSee('HO-000001')->assertSee('Chilonzor · Main area · Kassa 3');
        $this->get('/stock?employee='.$this->cashier->id)->assertOk()->assertSee('A1')->assertDontSee(route('stock.show', Asset::where('serial', 'A3')->sole()), false);
    }

    public function test_pass_to_another_person_and_take_back(): void
    {
        $this->give(['A1', 'A2'], $this->cashier);
        $security = Area::create(['branch_id' => $this->branch->id, 'name' => 'Security']);

        // Assign: the new person confirms; the device stays in the branch, in another area.
        $this->make('assign', ['A1'], $this->cashier)->assertSessionHasErrors('items'); // already theirs
        $this->make('assign', ['A3'], $this->guard)->assertSessionHasErrors('items'); // still in the warehouse
        $this->make('assign', ['A1'], $this->guard, ['place' => 'a:'.$security->id])->assertSessionHasNoErrors();
        $doc = Handover::latest('number')->first();
        $this->scan($doc, $this->cashier->badge_code)->assertSessionHasErrors('code');
        $this->scan($doc, $this->guard->badge_code)->assertSessionHasNoErrors();
        $a1 = $this->unit('A1');
        $this->assertSame([$this->guard->id, $security->id, null], [$a1->employee_id, $a1->area_id, $a1->spot_id]);
        $this->assertSame('Chilonzor · Security', $a1->placeName());
        $this->assertSame($this->cashier->id, $doc->items()->sole()->from_employee_id);
        $this->assertTrue(AssetMovement::where('asset_id', $a1->id)->where('type', 'assign')->exists());

        // Return: only that person's devices, confirmed by them; a faulty one is marked.
        $this->get('/handovers/create?type=return&from='.$this->cashier->id)->assertOk()->assertSee('A2')->assertDontSee('"serial":"A1"', false);
        $this->make('return', ['A1', 'A2'], $this->cashier, ['warehouse_id' => $this->central->id])->assertSessionHasErrors('items');
        $this->make('return', ['A2'], $this->cashier)->assertSessionHasErrors('warehouse_id');
        $this->make('return', ['A2'], $this->cashier, ['warehouse_id' => $this->central->id], ['A2'])->assertSessionHasNoErrors();
        $back = Handover::latest('number')->first();
        $this->scan($back, $this->cashier->badge_code)->assertSessionHasNoErrors();
        $a2 = $this->unit('A2');
        $this->assertSame([Asset::FAULTY, $this->central->id, null, null, null], [$a2->status, $a2->warehouse_id, $a2->branch_id, $a2->area_id, $a2->employee_id]);
        $this->get("/handovers/{$back->id}")->assertOk()->assertSee('Faulty');
    }

    public function test_without_the_badge_setting_devices_move_when_saved(): void
    {
        $this->owner->holding->update(['handover_badge' => false]);
        $this->get('/handovers/create?type=give')->assertOk()->assertSee('The devices move as soon as you save.')->assertDontSee('badge');

        $this->make('give', ['A1', 'A2'], $this->cashier, ['branch_id' => $this->branch->id, 'place' => 's:'.$this->kassa->id])->assertSessionHasNoErrors();
        $doc = Handover::sole();
        $this->assertSame(['confirmed', false, $this->owner->id], [$doc->status, $doc->badge, $doc->confirmed_by]);
        $a1 = $this->unit('A1');
        $this->assertSame([Asset::INSTALLED, $this->branch->id, $this->kassa->id, $this->cashier->id], [$a1->status, $a1->branch_id, $a1->spot_id, $a1->employee_id]);
        $this->get("/handovers/{$doc->id}")->assertOk()->assertDontSee('Confirmed with the badge')->assertDontSee('Scan the badge');

        $this->make('assign', ['A1'], $this->guard)->assertSessionHasNoErrors();
        $this->assertSame($this->guard->id, $this->unit('A1')->employee_id);
        $this->make('return', ['A2'], $this->cashier, ['warehouse_id' => $this->central->id], ['A2'])->assertSessionHasNoErrors();
        $this->assertSame([Asset::FAULTY, null], [$this->unit('A2')->status, $this->unit('A2')->employee_id]);

        // The rules still hold, and a refused document leaves nothing behind.
        $this->make('return', ['A1'], $this->cashier, ['warehouse_id' => $this->central->id])->assertSessionHasErrors('items');
        $this->assertSame(3, Handover::count());
    }

    public function test_the_setting_is_off_by_default_and_only_the_owner_changes_it(): void
    {
        $owner = User::factory()->create();
        $this->assertFalse($owner->holding->fresh()->handover_badge);
        $profile = ['name' => 'Chain', 'tax_id' => '123456789', 'phone' => '+998901234567', 'region_id' => Region::value('id')];
        $this->actingAs($owner)->get('/company')->assertOk()->assertSee('Confirm handovers with a badge');
        $this->put('/company', $profile + ['handover_badge' => '1'])->assertSessionHasNoErrors();
        $this->assertTrue($owner->holding->fresh()->handover_badge);
        $this->put('/company', $profile)->assertSessionHasNoErrors(); // a form without the field changes nothing
        $this->assertTrue($owner->holding->fresh()->handover_badge);

        $admin = User::factory()->role(Role::ADMIN)->create(['holding_id' => $owner->holding_id]);
        $this->actingAs($admin)->put('/company', $profile + ['handover_badge' => '0'])->assertForbidden();
        $this->actingAs($owner->fresh())->put('/company', $profile + ['handover_badge' => '0'])->assertSessionHasNoErrors();
        $this->assertFalse($owner->holding->fresh()->handover_badge);
        $this->assertTrue($this->owner->holding->fresh()->handover_badge); // another company keeps its own
    }

    public function test_a_waiting_document_still_needs_its_badge_after_switching_off(): void
    {
        $this->make('give', ['A1'], $this->cashier, ['branch_id' => $this->branch->id])->assertSessionHasNoErrors();
        $doc = Handover::sole();
        $this->owner->holding->update(['handover_badge' => false]);
        $this->assertSame(Asset::IN_WH, $this->unit('A1')->status);
        $this->scan($doc, $this->guard->badge_code)->assertSessionHasErrors('code');
        $this->scan($doc, $this->cashier->badge_code)->assertSessionHasNoErrors();
        $this->assertSame($this->cashier->id, $this->unit('A1')->employee_id);
    }

    public function test_cancelling_frees_the_devices(): void
    {
        $this->make('give', ['A1'], $this->cashier, ['branch_id' => $this->branch->id])->assertSessionHasNoErrors();
        $doc = Handover::sole();
        $this->post("/handovers/{$doc->id}/cancel")->assertSessionHasNoErrors();
        $this->assertSame('cancelled', $doc->fresh()->status);
        $this->scan($doc, $this->cashier->badge_code)->assertSessionHasErrors('code');
        $this->post('/stock/move', ['assets' => [$this->unit('A1')->id], 'action' => 'issue', 'branch_id' => $this->branch->id])->assertSessionHasNoErrors();
    }

    public function test_devices_are_found_by_scan_and_from_the_devices_page(): void
    {
        $a1 = $this->unit('A1');
        $this->getJson('/handovers/lookup?type=give&code=a1')->assertOk()->assertJsonPath('devices.0.id', $a1->id);
        $this->getJson('/handovers/lookup?type=assign&code=a1')->assertOk()->assertJsonCount(0, 'devices'); // not at a branch
        app(LabelService::class)->tokens(collect([$a1]));
        $this->getJson('/handovers/lookup?type=give&code='.urlencode('https://ventory.test/d/'.$a1->fresh()->label_token))->assertJsonPath('devices.0.id', $a1->id);
        $this->get('/handovers/create?assets[]='.$a1->id)->assertOk()->assertSee('"serial":"A1"', false)->assertSee('name="type" value="give"', false);
    }

    public function test_deactivated_people_and_new_badges(): void
    {
        $this->make('give', ['A1'], $this->cashier, ['branch_id' => $this->branch->id]);
        $doc = Handover::sole();
        $old = $this->cashier->badge_code;
        $this->post("/employees/{$this->cashier->id}/badge")->assertSessionHasNoErrors();
        $this->scan($doc, $old)->assertSessionHasErrors('code');
        $this->delete("/employees/{$this->cashier->id}")->assertSessionHasNoErrors();
        $this->scan($doc, $this->cashier->fresh()->badge_code)->assertSessionHasErrors('code');
        $this->assertSame(Asset::IN_WH, $this->unit('A1')->status);
        $this->make('give', ['A2'], $this->cashier, ['branch_id' => $this->branch->id])->assertSessionHasErrors('employee_id');
    }

    public function test_permissions_visibility_and_tenancy(): void
    {
        $this->make('give', ['A1'], $this->cashier, ['branch_id' => $this->branch->id]);
        $doc = Handover::sole();
        $holding = ['holding_id' => $this->owner->holding_id];

        $viewer = User::factory()->staff()->create($holding);
        $this->actingAs($viewer)->get("/handovers/{$doc->id}")->assertOk();
        $this->get('/handovers/create')->assertForbidden();
        $this->scan($doc, $this->cashier->badge_code)->assertForbidden();

        // Branch staff see and confirm documents of their own branch only.
        $elsewhere = User::factory()->role(Role::BRANCH)->create($holding);
        $this->actingAs($elsewhere)->get("/handovers/{$doc->id}")->assertNotFound();
        $here = User::factory()->role(Role::BRANCH)->create($holding);
        $here->branches()->attach($this->branch->id);
        $this->actingAs($here)->post("/handovers/{$doc->id}/cancel")->assertForbidden();
        $this->scan($doc, $this->cashier->badge_code)->assertSessionHasNoErrors();
        $this->assertSame(Asset::INSTALLED, $this->unit('A1')->status);

        // Another company sees nothing, and its badge or people can't be used.
        $other = User::factory()->create();
        $this->actingAs($other)->get("/handovers/{$doc->id}")->assertNotFound();
        $this->post("/handovers/{$doc->id}/confirm", ['code' => 'x'])->assertNotFound();
        $this->getJson('/handovers/lookup?type=give&code=A2')->assertJsonCount(0, 'devices');
        $stranger = Employee::create(['name' => 'Stranger']);
        $this->actingAs($this->owner);
        $this->make('give', ['A2'], $stranger, ['branch_id' => $this->branch->id])->assertSessionHasErrors('employee_id');
    }

    public function test_passing_on_without_a_place_keeps_the_place(): void
    {
        $this->give(['A1'], $this->cashier);
        $this->make('assign', ['A1'], $this->guard)->assertSessionHasNoErrors();
        $doc = Handover::latest('number')->first();
        $this->get("/handovers/{$doc->id}")->assertOk();
        $this->scan($doc, $this->guard->badge_code)->assertSessionHasNoErrors();
        $a1 = $this->unit('A1');
        $this->assertSame([$this->guard->id, $this->branch->mainArea->id, $this->kassa->id], [$a1->employee_id, $a1->area_id, $a1->spot_id]);
    }

    public function test_qr_codes_of_areas_and_spots(): void
    {
        $area = $this->branch->mainArea;
        $this->get("/locations/{$this->branch->id}/codes")->assertOk()->assertSee(strtoupper($area->id))->assertSee(strtoupper($this->kassa->id));
        $this->get("/locations/{$this->branch->id}/codes?place=s:{$this->kassa->id}")->assertOk()->assertSee(strtoupper($this->kassa->id))->assertDontSee(strtoupper($area->id));

        // On a handover a scanned place chooses branch and spot; a device is still a device.
        $code = strtoupper($this->kassa->id);
        $this->getJson('/handovers/lookup?type=give&code='.$code)->assertOk()
            ->assertExactJson(['place' => ['branch' => $this->branch->id, 'value' => 's:'.$this->kassa->id], 'devices' => []]);
        $this->getJson('/handovers/lookup?type=give&code='.strtoupper($area->id))->assertJsonPath('place.value', 'a:'.$area->id);
        $this->getJson('/handovers/lookup?type=give&code='.$this->unit('A1')->id)->assertJsonPath('place', null)->assertJsonPath('devices.0.serial', 'A1');

        // It is not a badge.
        $this->make('give', ['A2'], $this->cashier, ['branch_id' => $this->branch->id]);
        $this->scan(Handover::latest('number')->first(), $code)->assertSessionHasErrors('code');

        // In the search on Devices it shows what is there.
        $this->give(['A1'], $this->cashier);
        $this->followingRedirects()->get('/stock?q='.$code)->assertOk()->assertSee('A1')->assertSee('Main area · Kassa 3')->assertDontSee(route('stock.show', $this->unit('A2')), false);

        // The QR holds the link to the place's page; scanners take the link too.
        $link = PlaceCode::of($this->kassa);
        $this->assertSame(route('places.show', $code), $link);
        $this->getJson('/handovers/lookup?type=give&code='.urlencode($link))->assertJsonPath('place.value', 's:'.$this->kassa->id);
        $this->get("/locations/{$this->branch->id}/codes")->assertSee(strtoupper($this->branch->id));

        // The page: the place, its responsible person, the devices there and who answers for each.
        $area->update(['employee_id' => $this->guard->id]);
        $this->get($link)->assertOk()->assertSee('Kassa 3')->assertSee($this->guard->name)->assertSee('A1')->assertSee($this->cashier->name)->assertDontSee('>A2<', false);
        $this->get(route('places.show', strtoupper($area->id)))->assertOk()->assertSee('A1');
        $this->get(route('places.show', strtoupper($this->branch->id)))->assertOk()->assertSee('A1')->assertSee($this->guard->name);
        $this->get('/p/NOTACODE')->assertNotFound();

        // Another company finds nothing.
        $this->actingAs(User::factory()->create());
        $this->getJson('/handovers/lookup?type=give&code='.$code)->assertExactJson(['place' => null, 'devices' => []]);
        $this->get("/locations/{$this->branch->id}/codes")->assertNotFound();
        $this->get($link)->assertNotFound();
        auth()->logout();
        $this->get($link)->assertRedirect('/login');
    }
}

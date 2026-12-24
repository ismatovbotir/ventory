<?php

namespace Tests\Feature;

use App\Jobs\SendCompanyAlert;
use App\Models\Asset;
use App\Models\AssetMovement;
use App\Models\Branch;
use App\Models\Brand;
use App\Models\Category;
use App\Models\Employee;
use App\Models\Holding;
use App\Models\MaintenanceReport;
use App\Models\MaintenanceTemplate;
use App\Models\PartReplacement;
use App\Models\Product;
use App\Models\Region;
use App\Models\Role;
use App\Models\ServiceAgreement;
use App\Models\ServiceCoverage;
use App\Models\ServiceLink;
use App\Models\ServiceRequest;
use App\Models\Spot;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\CompanyAlerts;
use App\Services\ServiceRequestService;
use App\Services\StockService;
use App\Support\Tenant;
use Database\Seeders\DirectorySeeder;
use Database\Seeders\MaintenanceSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\HandsOver;
use Tests\TestCase;

class ServiceTest extends TestCase
{
    use HandsOver, RefreshDatabase;

    private User $chain;

    private User $center;

    private Holding $centerHolding;

    private Warehouse $warehouse;

    private Branch $branch;

    private Spot $spot;

    private Asset $printer;

    private Asset $scale;

    private Employee $dilnoza;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
        $this->seed([DirectorySeeder::class, MaintenanceSeeder::class]);

        $this->centerHolding = Holding::create(['name' => 'TexServis', 'types' => ['supplier'], 'status' => Holding::ACTIVE, 'sells' => Holding::ACTIVE, 'services' => Holding::ACTIVE, 'approved_at' => now()]);
        $this->center = User::factory()->create(['holding_id' => $this->centerHolding->id]);
        DB::table('service_regions')->insert(['holding_id' => $this->centerHolding->id, 'region_id' => Region::value('id')]);

        $this->chain = User::factory()->create();
        $this->actingAs($this->chain)->withSession(['locale' => 'en']);
        $region = Region::value('id');
        $this->warehouse = Warehouse::create(['name' => 'Central', 'region_id' => $region]);
        $this->branch = Branch::create(['name' => 'Chilonzor', 'region_id' => $region]);
        $this->spot = Spot::create(['branch_id' => $this->branch->id, 'name' => 'Lane 2']);

        $stock = app(StockService::class);
        $atol = Product::create(['name' => 'ATOL 30F', 'category_id' => Category::where('en', 'Cash register')->value('id'), 'brand_id' => Brand::where('name', 'Atol')->value('id')]);
        $cas = Product::create(['name' => 'CAS PR-15', 'category_id' => Category::where('en', 'Scale')->value('id')]);
        [$this->printer] = $stock->receive($this->warehouse, $atol, ['PR1'], [], $this->chain)->all();
        [$this->scale] = $stock->receive($this->warehouse, $cas, ['SC1'], [], $this->chain)->all();
        $stock->move(collect([$this->printer, $this->scale]), 'issue', ['branch_id' => $this->branch->id, 'spot_id' => $this->spot->id], $this->chain);
        $this->handTo($this->dilnoza = Employee::create(['name' => 'Dilnoza']), $this->chain, $this->printer, $this->scale);
        $this->printer->refresh();
        $this->scale->refresh();
    }

    private function declare(User $center, string $category, ?string $brand = null): ServiceCoverage
    {
        $this->actingAs($center)->post('/coverage', [
            'category_id' => Category::where('en', $category)->value('id'),
            'brand_id' => $brand ? Brand::where('name', $brand)->value('id') : null,
        ])->assertSessionHasNoErrors();

        return Tenant::asSystem(fn () => ServiceCoverage::where('holding_id', $center->holding_id)->latest('id')->first());
    }

    private function connect(): ServiceLink
    {
        $this->actingAs($this->chain)->post("/suppliers/{$this->centerHolding->id}/connect")->assertSessionHasNoErrors();
        $link = ServiceLink::where('center_holding_id', $this->centerHolding->id)->sole();
        $this->actingAs($this->center)->post("/repairs/links/{$link->id}", ['answer' => 'accept'])->assertRedirect();
        $this->actingAs($this->chain);

        return $link->fresh();
    }

    private function scaleCheck(): MaintenanceTemplate
    {
        return MaintenanceTemplate::where('en', 'Scale: weekly check')->sole();
    }

    /** The chain asks for the weekly scale check and scale repairs. */
    private function request(string $to, array $more = []): ServiceAgreement
    {
        $scale = $this->scale->product_id;
        $this->actingAs($this->chain)->post('/agreements', $more + ['to' => $to, 'starts_on' => today()->toDateString(), 'ends_on' => today()->addYear()->toDateString(), 'all_branches' => 1,
            'items' => ["$scale|{$this->scaleCheck()->id}", "$scale|repair"]])->assertSessionHasNoErrors()->assertRedirect();

        return ServiceAgreement::latest('id')->first();
    }

    /** The center's answer; $prices by service, a service left out can't be done. */
    private function offer(ServiceAgreement $a, array $more = [], array $prices = ['maintenance' => 50000, 'repair' => 200000], ?User $by = null)
    {
        $lines = $a->lines()->get()->mapWithKeys(fn ($l) => [$l->id => ['offered' => isset($prices[$l->service]) ? 1 : 0, 'price' => $prices[$l->service] ?? null]])->all();

        return $this->actingAs($by ?? $this->center)->put("/agreements/{$a->id}/offer", $more + ['version' => $a->fresh()->version, 'number' => 'A-1', 'starts_on' => $a->starts_on->toDateString(),
            'ends_on' => $a->ends_on->toDateString(), 'lines' => $lines]);
    }

    private function answer(ServiceAgreement $a, string $answer, ?User $by = null, array $more = [])
    {
        return $this->actingAs($by ?? $this->chain)->post("/agreements/{$a->id}/answer", $more + ['answer' => $answer, 'version' => $a->fresh()->version]);
    }

    /** Requested, offered and accepted. */
    private function agreement(ServiceLink $link, array $more = []): ServiceAgreement
    {
        $a = $this->request($link->id, $more);
        $this->offer($a)->assertSessionHasNoErrors();
        $this->answer($a, 'accept')->assertSessionHasNoErrors();

        return $a->fresh();
    }

    private function step(ServiceRequest $sr, string $action, array $data = [], ?User $as = null)
    {
        return $this->actingAs($as ?? $this->chain)->from("/service/{$sr->id}")->post("/service/{$sr->id}/action", ['action' => $action] + $data);
    }

    private function newRequest(ServiceLink $link, Asset $asset, bool $send = true): ServiceRequest
    {
        $this->actingAs($this->chain)->post('/service', ['serial' => strtolower($asset->serial), 'service_link_id' => $link->id, 'fault' => 'Paper jams', 'send' => $send])->assertSessionHasNoErrors();

        return ServiceRequest::where('asset_id', $asset->id)->latest()->first();
    }

    public function test_super_admin_checks_and_ranks_coverage_and_chains_see_only_checked_items(): void
    {
        $item = $this->declare($this->center, 'Cash register', 'Atol');

        // Another center, checked as basic for all cash registers.
        $other = User::factory()->create(['holding_id' => Holding::create(['name' => 'KassaFix', 'types' => ['supplier'], 'status' => Holding::ACTIVE, 'sells' => Holding::ACTIVE, 'services' => Holding::ACTIVE])->id]);
        $basic = $this->declare($other, 'Cash register');

        $admin = User::factory()->superAdmin()->create();
        $this->actingAs($admin)->withSession(['locale' => 'en'])->get('/admin/centers?waiting=1')->assertOk()->assertSee('TexServis')->assertSee('KassaFix');
        $this->put("/admin/centers/coverage/{$basic->id}", ['level' => 'basic'])->assertRedirect();

        // Not checked yet: the chain sees only KassaFix.
        $this->actingAs($this->chain)->get('/suppliers?product='.$this->printer->product_id)->assertOk()->assertSee('KassaFix')->assertDontSee('TexServis');

        $this->actingAs($admin)->put("/admin/centers/coverage/{$item->id}", ['level' => 'authorized', 'note' => 'Atol partner #12'])->assertRedirect();
        $this->assertSame($admin->id, $item->fresh()->checked_by);

        // Authorized ranks above basic.
        $this->actingAs($this->chain)->get('/suppliers?product='.$this->printer->product_id)
            ->assertSeeInOrder(['TexServis', 'Authorized', 'KassaFix', 'Basic']);

        // Scales: nobody covers them.
        $this->get('/suppliers?product='.$this->scale->product_id)->assertDontSee('TexServis')->assertDontSee('KassaFix');

        // Rejected is hidden again; the center can't rank its own items.
        $this->actingAs($admin)->put("/admin/centers/coverage/{$item->id}", ['level' => 'rejected']);
        $this->actingAs($this->chain)->get('/suppliers')->assertDontSee('TexServis');
        $this->actingAs($this->center)->put("/admin/centers/coverage/{$item->id}", ['level' => 'authorized'])->assertForbidden();
    }

    public function test_connection_needs_the_center_to_accept(): void
    {
        $this->post("/suppliers/{$this->centerHolding->id}/connect")->assertRedirect();
        $link = ServiceLink::sole();
        $this->assertSame('pending', $link->status);

        // Not active yet: no requests.
        $this->post('/service', ['serial' => 'PR1', 'service_link_id' => $link->id, 'fault' => 'x'])->assertSessionHasErrors('service_link_id');

        // The center sees it; a third company does not.
        $this->actingAs($this->center)->get('/repairs')->assertOk()->assertSee($this->chain->holding->name);
        $stranger = User::factory()->create();
        $this->actingAs($stranger)->post("/repairs/links/{$link->id}", ['answer' => 'accept'])->assertNotFound();
        // The chain can't accept its own request.
        $this->actingAs($this->chain)->post("/repairs/links/{$link->id}", ['answer' => 'accept'])->assertForbidden();

        $this->actingAs($this->center)->post("/repairs/links/{$link->id}", ['answer' => 'accept']);
        $this->assertSame('active', $link->fresh()->status);
    }

    public function test_full_repair_with_quote_and_return_to_the_same_spot(): void
    {
        $link = $this->connect();
        $sr = $this->newRequest($link, $this->printer);

        $this->assertSame('sent', $sr->status);
        $this->assertSame(Asset::IN_SERVICE, $this->printer->fresh()->status);
        $this->assertNull($this->printer->fresh()->branch_id);
        $this->assertSame($this->spot->id, $sr->from_spot_id);
        $this->assertSame($this->dilnoza->id, $sr->from_employee_id);
        $this->assertTrue(AssetMovement::where('asset_id', $this->printer->id)->where('type', 'to_service')->exists());

        // The center can't take the chain's steps, and the chain can't take the center's.
        $this->step($sr, 'return', ['target' => 'writeoff'], $this->center)->assertForbidden();
        $this->step($sr, 'receive')->assertForbidden();

        $this->step($sr, 'receive', [], $this->center)->assertSessionHasNoErrors();
        $this->step($sr, 'quote', ['quote_amount' => 250000, 'comment' => 'New cutter'], $this->center)->assertSessionHasNoErrors();
        // Repair waits for approval.
        $this->step($sr, 'start', [], $this->center)->assertForbidden();
        $this->actingAs($this->chain)->get('/service?tab=waiting')->assertSee($sr->code());

        $this->step($sr, 'decide_quote', ['approve' => 1])->assertSessionHasNoErrors();
        $this->assertSame('approved', $sr->fresh()->quote_status);
        $this->step($sr, 'start', [], $this->center)->assertSessionHasNoErrors();
        $this->step($sr, 'repaired', ['repair_note' => 'Cutter replaced', 'parts' => [['name' => 'Cutter', 'qty' => 1, 'serial' => 'ct-9'], ['name' => '']]], $this->center)->assertSessionHasNoErrors();
        $this->assertEquals([['name' => 'Cutter', 'qty' => 1, 'serial' => 'CT-9']], $sr->fresh()->parts);
        // The part is also a replacement record on the chain's device, made by the center.
        $part = PartReplacement::withoutGlobalScope('tenant')->sole();
        $this->assertSame([$sr->asset_id, 'Cutter', 'CT-9', $sr->center_holding_id], [$part->asset_id, $part->part_name, $part->new_serial, $part->performer_holding_id]);

        $this->actingAs($this->center)->get("/service/{$sr->id}")->assertOk()->assertSee('Cutter replaced');

        // It comes back without a person: they take it again with their badge.
        $back = ['target' => 'branch', 'branch_id' => $this->branch->id, 'place' => 's:'.$this->spot->id];
        $this->step($sr, 'return', $back + ['employee_id' => $this->dilnoza->id])->assertSessionHasErrors('employee_id');
        $this->actingAs($this->chain)->get("/service/{$sr->id}")->assertOk()->assertSee('Before the repair: Dilnoza');
        $this->step($sr, 'return', $back)->assertSessionHasNoErrors();
        $asset = $this->printer->fresh();
        $this->assertSame([Asset::INSTALLED, $this->branch->id, $this->spot->id, null], [$asset->status, $asset->branch_id, $asset->spot_id, $asset->employee_id]);
        $this->assertSame('returned', $sr->fresh()->status);
        $this->assertSame(['created', 'sent', 'received', 'in_repair', 'repaired', 'returned'], $sr->events()->where('type', 'status')->orderBy('id')->pluck('status')->all());
    }

    public function test_declined_quote_ends_unrepaired_and_the_chain_picks_the_destination(): void
    {
        $link = $this->connect();
        $sr = $this->newRequest($link, $this->printer);
        $this->step($sr, 'receive', [], $this->center);
        $this->step($sr, 'quote', ['quote_amount' => 900000], $this->center);
        $this->step($sr, 'decide_quote', ['approve' => 0]);

        $this->step($sr, 'start', [], $this->center)->assertForbidden();
        $this->step($sr, 'not_repaired', ['repair_note' => 'Too expensive'], $this->center)->assertSessionHasNoErrors();

        // Not repaired can't go back to a branch.
        $this->actingAs($this->chain)->get("/service/{$sr->id}")->assertDontSee('Install at a branch');
        $this->step($sr, 'return', ['target' => 'faulty', 'warehouse_id' => $this->warehouse->id])->assertSessionHasNoErrors();
        $this->assertSame([Asset::FAULTY, $this->warehouse->id], [$this->printer->fresh()->status, $this->printer->fresh()->warehouse_id]);

        // Second request on the scale ends in a write-off.
        $sr2 = $this->newRequest($link, $this->scale);
        $this->step($sr2, 'receive', [], $this->center);
        $this->step($sr2, 'not_repaired', ['repair_note' => 'Board burnt'], $this->center);
        $this->step($sr2, 'return', ['target' => 'writeoff']);
        $this->assertSame(Asset::WRITTEN_OFF, $this->scale->fresh()->status);
    }

    public function test_outside_center_is_tracked_by_the_chain_itself(): void
    {
        $this->post('/suppliers/outside', ['name' => 'Usta Karim', 'phone' => '+998 90 111 22 33'])->assertRedirect();
        $link = ServiceLink::where('name', 'Usta Karim')->sole();
        $this->assertSame('active', $link->status);

        $sr = $this->newRequest($link, $this->printer);
        $this->step($sr, 'receive')->assertSessionHasNoErrors();
        $this->step($sr, 'start')->assertSessionHasNoErrors();
        $this->step($sr, 'repaired', ['repair_note' => 'Cleaned'])->assertSessionHasNoErrors();
        $this->step($sr, 'return', ['target' => 'warehouse', 'warehouse_id' => $this->warehouse->id])->assertSessionHasNoErrors();
        $this->assertSame(Asset::IN_WH, $this->printer->fresh()->status);
    }

    public function test_rules_and_isolation(): void
    {
        $link = $this->connect();
        $sr = $this->newRequest($link, $this->printer, send: false);

        // One open request per device; the unsent one can be cancelled.
        $this->post('/service', ['serial' => 'PR1', 'service_link_id' => $link->id, 'fault' => 'again'])->assertSessionHasErrors('serial');
        $this->actingAs($this->center)->get('/repairs')->assertDontSee($sr->code()); // not sent yet
        $this->step($sr, 'cancel')->assertSessionHasNoErrors();
        $this->assertSame(Asset::INSTALLED, $this->printer->fresh()->status);

        $sr = $this->newRequest($link, $this->printer);
        // Can't disconnect while a device is at the center.
        $this->actingAs($this->chain)->from('/suppliers')->post("/service-links/{$link->id}/end")->assertSessionHasErrors('link');

        // A third company sees nothing.
        $stranger = User::factory()->create();
        $this->actingAs($stranger)->get("/service/{$sr->id}")->assertNotFound();
        $this->post("/service/{$sr->id}/action", ['action' => 'comment', 'comment' => 'hi'])->assertNotFound();

        // Branch staff request only for devices at their branches; viewers can't request.
        $other = Branch::create(['name' => 'Yunusobod', 'region_id' => Region::value('id')]);
        $staff = User::factory()->role(Role::BRANCH)->create(['holding_id' => $this->chain->holding_id]);
        $staff->branches()->attach($other);
        $this->actingAs($staff)->post('/service', ['serial' => 'SC1', 'service_link_id' => $link->id, 'fault' => 'x'])->assertSessionHasErrors('serial');
        $this->actingAs($staff)->get("/service/{$sr->id}")->assertNotFound();
        $viewer = User::factory()->staff()->create(['holding_id' => $this->chain->holding_id]);
        $this->actingAs($viewer)->post('/service', ['serial' => 'SC1', 'service_link_id' => $link->id, 'fault' => 'x'])->assertForbidden();
    }

    public function test_chain_asks_the_center_answers_with_prices_and_the_chain_accepts(): void
    {
        $run = route('maintenance.create', [$this->scale->id, $this->scaleCheck()->id]);
        // The form lists the chain's installed models with the services that fit them.
        $this->actingAs($this->chain)->get("/agreements/create?center={$this->centerHolding->id}")->assertOk()->assertSee('TexServis')->assertSee('CAS PR-15')->assertSee('Scale: weekly check');
        $a = $this->request($this->centerHolding->id, ['comment' => 'Mornings only']); // asks for the connection too
        $this->assertSame(['requested', 'pending', 2], [$a->state, $a->link->status, $a->lines->count()]);
        $this->assertSame([['CAS PR-15', 1]], $a->lines->map(fn ($l) => [$l->model, $l->quantity])->unique()->values()->all());
        $this->get("/agreements/{$a->id}")->assertOk()->assertSee('Waits for the supplier');

        // The center sees models and quantities, never devices.
        $this->actingAs($this->center)->get('/agreements')->assertOk()->assertSee($this->chain->holding->name)->assertSee('Answer');
        $this->get("/agreements/{$a->id}")->assertOk()->assertSee('CAS PR-15')->assertSee('Mornings only')->assertSee('We can do it')->assertDontSee('SC1')->assertDontSee('PR1');
        $this->get("/stock/{$this->scale->id}")->assertNotFound();
        $this->get($run)->assertNotFound();

        // It ticks what it can do; every ticked service needs a price.
        $this->offer($a, [], [])->assertSessionHasErrors('agreement');
        $this->offer($a, [], ['maintenance' => null])->assertSessionHasErrors('agreement');
        $line = $a->lines->firstWhere('service', 'maintenance');
        $this->offer($a, ['lines' => [$line->id => ['offered' => 1, 'price' => null]]])->assertSessionHasErrors('agreement');
        $this->offer($a, [], ['maintenance' => 50000])->assertSessionHasNoErrors();
        $this->assertSame(['offered', 'active', 'A-1'], [$a->fresh()->state, $a->link->fresh()->status, $a->fresh()->number]);
        $this->get($run)->assertNotFound(); // not accepted yet
        $this->answer($a, 'accept', $this->center)->assertForbidden();

        // The chain sees prices and what is not included, refuses with a reason, gets a better offer.
        $this->actingAs($this->chain)->get('/home')->assertSee('Service agreements that wait for you: 1');
        $this->get("/agreements/{$a->id}")->assertOk()->assertSee('50 000')->assertSee('Not included')->assertSee('Accept this agreement?');
        $this->answer($a, 'reject')->assertSessionHasErrors('reason');
        $this->answer($a, 'reject', null, ['reason' => 'Too expensive'])->assertSessionHasNoErrors();
        $this->actingAs($this->center)->get("/agreements/{$a->id}")->assertSee('Too expensive');
        $seen = $a->fresh()->version;
        $this->offer($a, [], ['maintenance' => 40000, 'repair' => 150000])->assertSessionHasNoErrors();
        $this->answer($a, 'accept', null, ['version' => $seen])->assertSessionHasErrors('agreement'); // terms it hasn't seen
        $this->answer($a, 'accept')->assertSessionHasNoErrors();
        $this->assertSame(['accepted', '40000.00'], [$a->fresh()->state, $a->lines()->where('service', 'maintenance')->value('price')]);

        // Accepted: this maintenance type is the center's now, and nothing can be answered again.
        $this->get('/maintenance/templates')->assertSee('TexServis, № A-1, until '.$a->ends_on->format('d.m.Y'));
        $this->actingAs($this->center)->get($run)->assertOk();
        $this->offer($a)->assertSessionHasErrors('agreement');
        $this->actingAs($this->chain)->delete("/agreements/{$a->id}")->assertSessionHasErrors('agreement');

        // The agreed repair price is offered for a quote.
        $this->newRequest($a->link, $this->scale);
        $sr = ServiceRequest::sole();
        $this->step($sr, 'receive', [], $this->center)->assertSessionHasNoErrors();
        $this->get("/service/{$sr->id}")->assertOk()->assertSee('Price in the service agreement')->assertSee('150 000');
    }

    public function test_center_declines_and_the_chain_corrects_its_request(): void
    {
        $a = $this->request($this->connect()->id);
        $this->answer($a, 'decline', $this->center)->assertSessionHasErrors('reason');
        $this->answer($a, 'decline', $this->center, ['reason' => 'No engineers there'])->assertSessionHasNoErrors();
        $this->actingAs($this->chain)->get("/agreements/{$a->id}")->assertSee('No engineers there');
        $this->get("/agreements/{$a->id}/edit")->assertOk()->assertSee('CAS PR-15');
        $body = ['starts_on' => today()->toDateString(), 'ends_on' => today()->addMonth()->toDateString(), 'all_branches' => 1];
        $this->put("/agreements/{$a->id}", $body)->assertSessionHasErrors('items');
        $this->put("/agreements/{$a->id}", $body + ['items' => ["{$this->printer->product_id}|{$this->scaleCheck()->id}"]])->assertSessionHasErrors('items'); // a scale test for a cash register
        $this->put("/agreements/{$a->id}", $body + ['items' => ["{$this->printer->product_id}|repair"]])->assertSessionHasNoErrors();
        $this->assertSame(['requested', 'ATOL 30F'], [$a->fresh()->state, $a->lines()->sole()->model]);
        $this->delete("/agreements/{$a->id}")->assertSessionHasNoErrors();
        $this->assertDatabaseCount('service_agreement_lines', 0);
    }

    public function test_new_terms_replace_the_agreement_when_they_start(): void
    {
        $old = $this->agreement($this->connect());
        $starts = today()->addDays(10);
        $new = $this->request('', ['replaces' => $old->id, 'starts_on' => $starts->toDateString()]);
        $this->offer($new, ['number' => 'A-2'])->assertSessionHasNoErrors();
        $this->assertTrue($old->fresh()->ends_on->isSameDay($old->ends_on)); // nothing changes until the chain accepts
        $this->answer($new, 'accept')->assertSessionHasNoErrors();
        $this->assertTrue($old->fresh()->ends_on->isSameDay($starts->copy()->subDay()));

        $run = route('maintenance.create', [$this->scale->id, $this->scaleCheck()->id]);
        foreach ([0, 9, 10, 100] as $day) { // no gap between the two
            $this->travelTo($starts->copy()->subDays(10)->addDays($day)->setTime(12, 0));
            $this->actingAs($this->center)->get($run)->assertOk();
        }
    }

    public function test_agreement_covers_only_the_models_in_it(): void
    {
        $link = $this->connect();
        $other = Product::create(['name' => 'DIGI SM-100', 'category_id' => Category::where('en', 'Scale')->value('id')]);
        [$digi] = app(StockService::class)->receive($this->warehouse, $other, ['DG1'], [], $this->chain)->all();
        app(StockService::class)->move(collect([$digi]), 'issue', ['branch_id' => $this->branch->id], $this->chain);
        $this->agreement($link);
        $this->actingAs($this->center)->get('/maintenance?tab=all')->assertSee('SC1')->assertDontSee('DG1');
        $this->get(route('maintenance.create', [$digi->id, $this->scaleCheck()->id]))->assertNotFound();
        $this->actingAs($this->chain)->get('/maintenance?tab=all&by=own')->assertSee('DG1')->assertDontSee('SC1');
    }

    public function test_center_runs_outsourced_maintenance_and_the_report_belongs_to_the_chain(): void
    {
        $template = $this->scaleCheck();
        $agreement = $this->agreement($this->connect());
        $this->actingAs($this->center);

        $this->get('/maintenance?tab=all')->assertOk()->assertSee('SC1');
        $this->get(route('maintenance.create', [$this->scale->id, $template->id]))->assertOk()->assertSee('Reference weight set (class M1)');

        $this->post(route('maintenance.store', [$this->scale->id, $template->id]), [
            'steps' => [1 => 'yes', 2 => 'yes', 3 => '0', 4 => '1.001', 5 => '5', 6 => 'yes'],
            'photos' => [7 => UploadedFile::fake()->image('label.jpg')],
        ])->assertSessionHasNoErrors()->assertRedirect();

        $report = MaintenanceReport::withoutGlobalScope('tenant')->sole();
        $this->assertSame([$this->chain->holding_id, $this->centerHolding->id, true], [$report->holding_id, $report->performer_holding_id, $report->passed]);
        $this->get(route('maintenance.report', $report->id))->assertOk();
        $this->actingAs($this->chain)->get(route('maintenance.report', $report->id))->assertOk()->assertSee('TexServis');

        // The chain ends the agreement early: today is still covered, tomorrow not.
        $this->post("/agreements/{$agreement->id}/end", ['last_day' => today()->subDay()->toDateString()])->assertSessionHasErrors('agreement');
        $this->post("/agreements/{$agreement->id}/end", ['last_day' => today()->toDateString()])->assertSessionHasNoErrors();
        $this->travel(1)->days();
        $this->actingAs($this->center)->get(route('maintenance.create', [$this->scale->id, $template->id]))->assertNotFound();
        $this->get('/maintenance?tab=all')->assertDontSee('SC1');
    }

    public function test_each_maintenance_type_is_in_house_or_outsourced_until_the_agreement_ends(): void
    {
        $scale = $this->scaleCheck();
        $url = "/maintenance/templates/{$scale->id}/performers";
        $run = route('maintenance.create', [$this->scale->id, $scale->id]);
        $this->actingAs($this->chain)->get($url)->assertOk()->assertSee('No accepted agreement includes this maintenance type yet');
        $link = $this->connect();
        $agreement = $this->agreement($link, ['ends_on' => today()->addDays(40)->toDateString()]);

        $this->get('/maintenance?tab=all&by='.$link->id)->assertSee('SC1')->assertDontSee('PR1');
        $this->get('/maintenance?tab=all&by=own')->assertSee('PR1')->assertDontSee('SC1');
        $this->get($run)->assertOk(); // the company may still run it itself
        $this->actingAs($this->center)->get('/maintenance?tab=all')->assertSee('SC1')->assertDontSee('PR1');

        // Back in-house, one branch as an exception, and outsourced again.
        $this->actingAs($this->chain)->put($url, ['performer' => 'out'])->assertSessionHasErrors('agreement');
        $this->put($url, ['performer' => 'in'])->assertSessionHasNoErrors();
        $this->actingAs($this->center)->get($run)->assertNotFound();
        $this->actingAs($this->chain)->put($url, ['performer' => 'in', 'branches' => [$this->branch->id => $agreement->id]])->assertSessionHasNoErrors();
        $this->get('/maintenance/templates')->assertSee('Exceptions: 1');
        $this->actingAs($this->center)->get($run)->assertOk();
        $this->actingAs($this->chain)->put($url, ['performer' => 'out', 'agreement' => $agreement->id, 'branches' => [$this->branch->id => '']])->assertSessionHasNoErrors();
        $this->assertDatabaseCount('maintenance_performers', 1);
        // A type that isn't in the agreement.
        $printer = MaintenanceTemplate::whereHas('categories', fn ($q) => $q->where('en', 'Cash register'))->first();
        $this->put("/maintenance/templates/{$printer->id}/performers", ['performer' => 'out', 'agreement' => $agreement->id])->assertSessionHasErrors('agreement');

        // A company's copy keeps the choice.
        $this->post("/maintenance/templates/{$scale->id}/clone")->assertRedirect();
        $copy = MaintenanceTemplate::where('source_id', $scale->id)->sole();
        $run = route('maintenance.create', [$this->scale->id, $copy->id]);
        $this->actingAs($this->center)->get($run)->assertOk();

        // The last day still counts; the day after, the test is in-house and the dashboard says so.
        $this->travelTo($agreement->ends_on->copy()->setTime(18, 0));
        $this->get($run)->assertOk();
        $this->actingAs($this->chain)->get('/home')->assertSee('Service agreements that end within 30 days: 1');
        $this->travel(1)->days();
        $this->actingAs($this->center)->get($run)->assertNotFound();
        $this->actingAs($this->chain)->get('/home')->assertSee('Ended agreements still chosen for maintenance: 1');
        $this->get('/maintenance?tab=all&by=own')->assertSee('SC1');
        $this->get('/maintenance/templates')->assertSee('Ended');
    }

    public function test_disconnecting_or_a_later_due_date_is_in_house(): void
    {
        $link = $this->connect(); // the scale is due in 7 days
        $this->agreement($link, ['ends_on' => today()->addDays(6)->toDateString()]);
        $this->get('/maintenance?tab=all&by=own')->assertSee('SC1');
        $this->actingAs($this->center)->get('/maintenance?tab=all')->assertDontSee('SC1');
        $run = route('maintenance.create', [$this->scale->id, $this->scaleCheck()->id]);
        $this->get($run)->assertOk();
        $this->actingAs($this->chain)->post("/service-links/{$link->id}/end");
        $this->actingAs($this->center)->get($run)->assertNotFound();
    }

    public function test_agreements_are_seen_by_the_two_companies_only(): void
    {
        $link = $this->connect();
        $other = User::factory()->create();
        $foreign = Tenant::asSystem(fn () => Branch::create(['holding_id' => $other->holding_id, 'name' => 'Foreign', 'region_id' => Region::value('id')]));
        $second = Branch::create(['name' => 'Yunusobod', 'region_id' => Region::value('id'), 'warehouse_id' => $this->warehouse->id]);
        $base = ['to' => $link->id, 'starts_on' => today()->toDateString(), 'ends_on' => today()->addYear()->toDateString(), 'all_branches' => 0, 'items' => ["{$this->scale->product_id}|repair"]];
        $this->post('/agreements', $base)->assertSessionHasErrors('branches');
        $this->post('/agreements', $base + ['branches' => [$foreign->id]])->assertSessionHasErrors('branches.0');
        $this->post('/agreements', $base + ['branches' => [$second->id]])->assertSessionHasErrors('items'); // no scales there
        $this->post('/agreements', ['ends_on' => '2020-01-01'] + $base)->assertSessionHasErrors('ends_on');
        $this->post('/agreements', ['to' => '', 'all_branches' => 1] + $base)->assertSessionHasErrors('to');
        $a = $this->agreement($link, ['all_branches' => 0, 'branches' => [$this->branch->id]]);
        $this->put("/maintenance/templates/{$this->scaleCheck()->id}/performers", ['performer' => 'in', 'branches' => [$second->id => $a->id]])->assertSessionHasErrors('agreement');

        $this->actingAs($this->center)->get("/agreements/{$a->id}")->assertOk()->assertSee('Chilonzor')->assertDontSee('Renew or change');
        $this->get('/agreements/create')->assertOk(); // it may ask others for service too
        foreach ([['put', '', $base], ['delete', '', []], ['post', '/end', ['last_day' => today()->toDateString()]]] as [$method, $path, $data]) {
            $this->{$method}("/agreements/{$a->id}{$path}", ['branches' => [$this->branch->id]] + $data)->assertForbidden();
        }
        $this->assertSame('accepted', $a->fresh()->state);
        $this->actingAs($other)->get('/agreements')->assertOk()->assertDontSee('A-1');
        $this->get("/agreements/{$a->id}")->assertNotFound();
        $this->answer($a, 'accept', $other)->assertNotFound();
        $this->offer($a, [], ['repair' => 1], $other)->assertNotFound();
        $this->post('/agreements', ['all_branches' => 1] + $base)->assertNotFound(); // another company's connection
        $this->put("/maintenance/templates/{$this->scaleCheck()->id}/performers", ['performer' => 'out', 'agreement' => $a->id])->assertSessionHasErrors('agreement');
        $this->actingAs(User::factory()->staff()->create(['holding_id' => $this->chain->holding_id]))->get('/agreements')->assertForbidden();

        // A hidden center can't be asked by a new client.
        $this->centerHolding->update(['hidden' => true]);
        $this->actingAs($other)->post("/suppliers/{$this->centerHolding->id}/connect")->assertStatus(422);
        $this->post('/agreements', ['to' => $this->centerHolding->id, 'all_branches' => 1] + $base)->assertNotFound();
        $this->assertSame(1, Tenant::asSystem(fn () => ServiceLink::count()));
    }

    public function test_only_the_company_chooses_performers(): void
    {
        $template = MaintenanceTemplate::where('en', 'Scale: weekly check')->sole();
        $url = "/maintenance/templates/{$template->id}/performers";
        $viewer = User::factory()->staff()->create(['holding_id' => $this->chain->holding_id]);
        $this->actingAs($viewer)->get($url)->assertForbidden();
        $this->put($url, ['performer' => 'in'])->assertForbidden();

        // Another company can't open this chain's own template.
        $this->actingAs($this->chain);
        $own = MaintenanceTemplate::create(['holding_id' => $this->chain->holding_id, 'uz' => 'X', 'ru' => 'X', 'en' => 'X', 'interval_days' => 30, 'is_active' => true]);
        $this->actingAs(User::factory()->create())->get("/maintenance/templates/{$own->id}/performers")->assertNotFound();
    }

    public function test_monthly_summary_counts_planned_and_done_for_both_sides(): void
    {
        $this->travelTo('2027-03-20 10:00');
        $scale = MaintenanceTemplate::where('en', 'Scale: weekly check')->sole();
        MaintenanceTemplate::whereKeyNot($scale->id)->update(['is_active' => false]);
        DB::table('assets')->where('id', $this->scale->id)->update(['installed_at' => '2027-02-24']); // due 3, 10, 17, 24, 31 March
        $agreement = $this->agreement($this->connect(), ['starts_on' => '2027-02-01', 'ends_on' => '2027-12-31']);
        $report = fn (string $at, bool $passed) => DB::table('maintenance_reports')->insert(['id' => (string) str()->ulid(), 'holding_id' => $this->chain->holding_id, 'asset_id' => $this->scale->id,
            'maintenance_template_id' => $scale->id, 'template' => '{}', 'passed' => $passed, 'branch_id' => $this->branch->id, 'user_id' => $this->center->id,
            'performer_name' => 'T', 'performer_holding_id' => $this->centerHolding->id, 'created_at' => $at]);
        $report('2027-03-03 10:00', false);
        $report('2027-03-03 12:00', true); // the same day again: one planned test
        $report('2027-03-10 10:00', true);

        foreach ([$this->chain, $this->center] as $user) {
            $row = $this->actingAs($user)->get('/maintenance?tab=summary')->assertOk()->assertSee('Chilonzor')->assertSee('TexServis')->viewData('summary')->sole();
            $this->assertSame([5, 3, 3, 1, 150000.0], [$row['planned'], $row['done'], $row['not_done'], $row['failed'], $row['amount']]); // 3 × 50 000
        }
        $this->assertSame($this->chain->holding->name, $row['client']);

        // The agreement ends on the 20th: the tests of the 24th and the 31st are in-house.
        $agreement->update(['ends_on' => '2027-03-20']);
        $rows = $this->actingAs($this->chain)->get('/maintenance?tab=summary')->viewData('summary')->keyBy('performed_by');
        $this->assertSame([[3, 1], [2, 2]], [[$rows['TexServis']['planned'], $rows['TexServis']['not_done']], [$rows['In-house']['planned'], $rows['In-house']['not_done']]]);
        $this->assertSame(3, $this->actingAs($this->center)->get('/maintenance?tab=summary')->viewData('summary')->sole()['planned']);

        // February: nothing was due. A strange month falls back to this one, a future one too.
        $this->assertCount(0, $this->get('/maintenance?tab=summary&month=2027-02')->assertOk()->viewData('summary'));
        $this->assertSame('2027-03', $this->get('/maintenance?tab=summary&month=2099-13')->viewData('month')->format('Y-m'));
        $this->assertSame('2027-03', $this->get('/maintenance?tab=summary&month=2027-08')->viewData('month')->format('Y-m'));

        // Another company sees none of it.
        $this->assertCount(0, $this->actingAs(User::factory()->create())->get('/maintenance?tab=summary')->assertOk()->viewData('summary'));
    }

    public function test_a_center_outside_ventory_can_have_an_agreement(): void
    {
        $scale = MaintenanceTemplate::where('en', 'Scale: weekly check')->sole();
        MaintenanceTemplate::whereKeyNot($scale->id)->update(['is_active' => false]);
        $this->actingAs($this->chain)->post('/suppliers/outside', ['name' => 'Usta Karim']);
        $a = $this->request(ServiceLink::sole()->id);
        $this->get("/agreements/{$a->id}")->assertOk()->assertSee('This supplier is not on Ventory');
        $this->offer($a, [], ['maintenance' => 30000], $this->chain)->assertSessionHasNoErrors(); // the chain enters what the center gave it
        $this->assertSame('accepted', $a->fresh()->state);
        $this->get('/maintenance?tab=all')->assertSee('Usta Karim');

        // The company enters the result; the summary counts it for the outside center.
        DB::table('maintenance_reports')->insert(['id' => (string) str()->ulid(), 'holding_id' => $this->chain->holding_id, 'asset_id' => $this->scale->id, 'maintenance_template_id' => $scale->id,
            'template' => '{}', 'passed' => true, 'branch_id' => $this->branch->id, 'user_id' => $this->chain->id, 'performer_name' => 'T', 'created_at' => now()]);
        $row = $this->get('/maintenance?tab=summary')->assertOk()->viewData('summary')->firstWhere('done', 1);
        $this->assertSame(['Usta Karim', 30000.0], [$row['performed_by'], $row['amount']]);
        $this->get('/maintenance?tab=reports')->assertOk();
        $this->get('/suppliers')->assertOk()->assertSee('A-1');
    }

    public function test_each_side_is_told_in_telegram_about_the_others_steps(): void
    {
        config(['services.telegram.bot_token' => 'TOKEN']);
        Queue::fake();
        $this->chain->forceFill(['telegram_chat_id' => '1'])->save();
        $this->center->forceFill(['telegram_chat_id' => '2'])->save();
        $link = $this->connect();
        $service = app(ServiceRequestService::class);
        $this->actingAs($this->chain);
        $sr = $service->create($this->scale->fresh(), $link, 'Broken', false, $this->chain);
        $service->send($sr, $this->chain);
        $this->actingAs($this->center);
        $service->receive($sr, $this->center);
        $service->quote($sr, 100000, null, $this->center);
        $this->actingAs($this->chain);
        $service->decideQuote($sr, false, $this->chain);
        $this->actingAs($this->center);
        $service->finish($sr, false, 'No', [], $this->center);

        $jobs = Queue::pushed(SendCompanyAlert::class);
        $this->assertSame([['repair', 'sent', $this->center->id], ['service', 'quote_pending', $this->chain->id], ['repair', 'quote_declined', $this->center->id], ['service', 'not_repaired', $this->chain->id]],
            $jobs->map(fn ($j) => [$j->type, $j->state, $j->to])->values()->all());

        // The last one is still true; the older steps are over, so nothing is sent about them.
        auth()->logout();
        $alerts = app(CompanyAlerts::class);
        $text = fn ($j) => $alerts->text($j->type, Holding::find($j->holdingId), User::find($j->to), $j->subjectId, $j->state, 'en');
        $this->assertStringContainsString('Not repaired '.$sr->code(), $text($jobs[3]));
        $this->assertNull($text($jobs[0]));
        $this->assertNull($text($jobs[1]));
    }
}

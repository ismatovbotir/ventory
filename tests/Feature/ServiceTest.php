<?php

namespace Tests\Feature;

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
use App\Models\ServiceCoverage;
use App\Models\ServiceLink;
use App\Models\ServiceRequest;
use App\Models\Spot;
use App\Models\TestTool;
use App\Models\ToolUnit;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\StockService;
use App\Support\Tenant;
use Database\Seeders\DirectorySeeder;
use Database\Seeders\MaintenanceSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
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

        $this->centerHolding = Holding::create(['name' => 'TexServis', 'types' => ['service'], 'status' => Holding::ACTIVE, 'approved_at' => now()]);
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

    private function connect(bool $maintenance = false): ServiceLink
    {
        $this->actingAs($this->chain)->post("/service-centers/{$this->centerHolding->id}/connect", ['maintenance' => $maintenance, 'branches' => [$this->branch->id]])->assertSessionHasNoErrors();
        $link = ServiceLink::where('center_holding_id', $this->centerHolding->id)->sole();
        $this->actingAs($this->center)->post("/repairs/links/{$link->id}", ['answer' => 'accept'])->assertRedirect();
        $this->actingAs($this->chain);

        return $link->fresh();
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
        $other = User::factory()->create(['holding_id' => Holding::create(['name' => 'KassaFix', 'types' => ['service'], 'status' => Holding::ACTIVE])->id]);
        $basic = $this->declare($other, 'Cash register');

        $admin = User::factory()->superAdmin()->create();
        $this->actingAs($admin)->withSession(['locale' => 'en'])->get('/admin/centers?waiting=1')->assertOk()->assertSee('TexServis')->assertSee('KassaFix');
        $this->put("/admin/centers/coverage/{$basic->id}", ['level' => 'basic'])->assertRedirect();

        // Not checked yet: the chain sees only KassaFix.
        $this->actingAs($this->chain)->get('/service-centers?product='.$this->printer->product_id)->assertOk()->assertSee('KassaFix')->assertDontSee('TexServis');

        $this->actingAs($admin)->put("/admin/centers/coverage/{$item->id}", ['level' => 'authorized', 'note' => 'Atol partner #12'])->assertRedirect();
        $this->assertSame($admin->id, $item->fresh()->checked_by);

        // Authorized ranks above basic.
        $this->actingAs($this->chain)->get('/service-centers?product='.$this->printer->product_id)
            ->assertSeeInOrder(['TexServis', 'Authorized', 'KassaFix', 'Basic']);

        // Scales: nobody covers them.
        $this->get('/service-centers?product='.$this->scale->product_id)->assertDontSee('TexServis')->assertDontSee('KassaFix');

        // Rejected is hidden again; the center can't rank its own items.
        $this->actingAs($admin)->put("/admin/centers/coverage/{$item->id}", ['level' => 'rejected']);
        $this->actingAs($this->chain)->get('/service-centers')->assertDontSee('TexServis');
        $this->actingAs($this->center)->put("/admin/centers/coverage/{$item->id}", ['level' => 'authorized'])->assertForbidden();
    }

    public function test_connection_needs_the_center_to_accept(): void
    {
        $this->post("/service-centers/{$this->centerHolding->id}/connect")->assertRedirect();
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
        $this->post('/service-centers/outside', ['name' => 'Usta Karim', 'phone' => '+998 90 111 22 33'])->assertRedirect();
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
        $this->actingAs($this->chain)->from('/service-centers')->post("/service-links/{$link->id}/end")->assertSessionHasErrors('link');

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

    public function test_center_runs_maintenance_where_the_chain_allows_and_the_report_belongs_to_the_chain(): void
    {
        $link = $this->connect(maintenance: true);
        $template = MaintenanceTemplate::where('en', 'Scale: weekly check')->sole();
        $this->actingAs($this->center);
        $tool = ToolUnit::create(['test_tool_id' => TestTool::where('en', 'Reference weight set (class M1)')->value('id'), 'serial' => 'TS-1', 'certificate_number' => 'C-9', 'valid_until' => today()->addMonths(3)]);

        $this->get('/maintenance?tab=all')->assertOk()->assertSee('SC1');
        $this->get(route('maintenance.create', [$this->scale->id, $template->id]))->assertOk()->assertSee('TS-1');

        $this->post(route('maintenance.store', [$this->scale->id, $template->id]), [
            'steps' => [1 => 'yes', 2 => 'yes', 3 => '0', 4 => '1.001', 5 => '5', 6 => 'yes'],
            'tools' => [4 => $tool->id, 5 => $tool->id, 6 => $tool->id],
            'photos' => [7 => UploadedFile::fake()->image('label.jpg')],
        ])->assertSessionHasNoErrors()->assertRedirect();

        $report = MaintenanceReport::withoutGlobalScope('tenant')->sole();
        $this->assertSame([$this->chain->holding_id, $this->centerHolding->id, true], [$report->holding_id, $report->performer_holding_id, $report->passed]);
        $this->get(route('maintenance.report', $report->id))->assertOk();
        $this->actingAs($this->chain)->get(route('maintenance.report', $report->id))->assertOk()->assertSee('TexServis');

        // Not at a branch the chain picked, or once it switches maintenance off: 404.
        $this->put("/service-links/{$link->id}/maintenance", ['maintenance' => 0])->assertRedirect();
        $this->actingAs($this->center)->get(route('maintenance.create', [$this->scale->id, $template->id]))->assertNotFound();
        $this->get('/maintenance?tab=all')->assertDontSee('SC1');
    }
}

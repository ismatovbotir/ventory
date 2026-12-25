<?php

namespace Tests\Feature;

use App\Models\Asset;
use App\Models\AssetMovement;
use App\Models\Branch;
use App\Models\Category;
use App\Models\Employee;
use App\Models\Product;
use App\Models\Region;
use App\Models\Role;
use App\Models\Spot;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\StockService;
use Database\Seeders\DirectorySeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\HandsOver;
use Tests\TestCase;

class InstalledBaseTest extends TestCase
{
    use HandsOver, RefreshDatabase;

    private User $owner;

    private Region $tashkent;

    private Region $samarkand;

    private Branch $chilonzor;

    private Branch $samBranch;

    private Warehouse $central;

    private Warehouse $samWarehouse;

    private Spot $lane1;

    private Product $model;

    private Employee $dilnoza;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DirectorySeeder::class);
        $this->owner = User::factory()->create();
        $this->actingAs($this->owner);

        [$this->tashkent, $this->samarkand] = Region::orderBy('id')->take(2)->get()->all();
        $this->chilonzor = Branch::create(['name' => 'Chilonzor', 'region_id' => $this->tashkent->id]);
        $this->samBranch = Branch::create(['name' => 'Samarkand-1', 'region_id' => $this->samarkand->id]);
        $this->central = Warehouse::create(['name' => 'Central', 'region_id' => $this->tashkent->id]);
        $this->samWarehouse = Warehouse::create(['name' => 'Samarkand WH', 'region_id' => $this->samarkand->id]);
        $this->lane1 = $this->chilonzor->spots()->create(['name' => 'Lane 1', 'holding_id' => $this->owner->holding_id]);
        $this->dilnoza = Employee::create(['name' => 'Dilnoza']);
        $this->model = Product::create(['name' => 'ATOL 30F', 'category_id' => Category::value('id')]);

        $stock = app(StockService::class);
        $stock->receive($this->central, $this->model, ['T1', 'T2', 'T3'], [], $this->owner);
        $stock->receive($this->samWarehouse, $this->model, ['S1', 'S2'], [], $this->owner);
    }

    private function unit(string $serial): Asset
    {
        return Asset::where('serial', $serial)->sole();
    }

    private function move(array $serials, string $action, array $data = [])
    {
        return $this->from('/stock')->post('/stock/move', $data + ['assets' => array_map(fn ($s) => $this->unit($s)->id, $serials), 'action' => $action]);
    }

    public function test_issue_records_spot_responsible_and_today_as_install_date(): void
    {
        $issue = ['branch_id' => $this->chilonzor->id, 'spot_id' => $this->lane1->id];
        $this->move(['T1'], 'issue', $issue + ['employee_id' => $this->dilnoza->id])->assertSessionHasErrors('employee_id'); // needs a badge
        $this->assertSame('in_wh', $this->unit('T1')->status);
        $this->move(['T1'], 'issue', $issue)->assertSessionHasNoErrors();
        $this->handTo($this->dilnoza, $this->owner, $this->unit('T1'));

        $t1 = $this->unit('T1');
        $this->assertSame([$this->chilonzor->id, $this->lane1->id, $this->dilnoza->id, today()->toDateString()], [$t1->branch_id, $t1->spot_id, $t1->employee_id, $t1->installed_at->toDateString()]);
        $this->assertNull($t1->verified_at);
        $this->assertSame($this->lane1->id, AssetMovement::where('type', 'issue')->value('to_spot_id'));

        // A real earlier install date can be given, a future one can't; the spot must be in the branch.
        $this->move(['T2'], 'issue', ['branch_id' => $this->chilonzor->id, 'installed_at' => today()->addDay()->toDateString()])->assertSessionHasErrors('installed_at');
        $this->move(['T2'], 'issue', ['branch_id' => $this->samBranch->id, 'spot_id' => $this->lane1->id])->assertSessionHasErrors('spot_id');
        $this->move(['T2'], 'issue', ['branch_id' => $this->chilonzor->id, 'installed_at' => '2026-01-15'])->assertSessionHasNoErrors();
        $this->assertSame('2026-01-15', $this->unit('T2')->installed_at->toDateString());
    }

    public function test_relocate_inside_the_branch_only_and_branch_moves_go_through_a_warehouse(): void
    {
        $lane2 = $this->chilonzor->spots()->create(['name' => 'Lane 2', 'holding_id' => $this->owner->holding_id]);
        $otherSpot = $this->samBranch->spots()->create(['name' => 'Office', 'holding_id' => $this->owner->holding_id]);
        $this->move(['T1'], 'issue', ['branch_id' => $this->chilonzor->id, 'spot_id' => $this->lane1->id]);
        $this->handTo($this->dilnoza, $this->owner, $this->unit('T1'));

        $this->move(['T1'], 'relocate', ['spot_id' => $lane2->id])->assertSessionHasNoErrors();
        $this->assertSame([$lane2->id, 'Dilnoza'], [$this->unit('T1')->spot_id, $this->unit('T1')->responsible->name]);

        $this->move(['T1'], 'relocate', ['spot_id' => $otherSpot->id])->assertSessionHasErrors('spot_id');
        $this->move(['T1'], 'issue', ['branch_id' => $this->samBranch->id])->assertSessionHasErrors('assets');

        // Return clears the install data.
        $this->move(['T1'], 'return', ['warehouse_id' => $this->central->id, 'reason' => 'working'])->assertSessionHasNoErrors();
        $t1 = $this->unit('T1');
        $this->assertSame([null, null, null, null], [$t1->spot_id, $t1->employee_id, $t1->installed_at, $t1->verified_at]);
    }

    public function test_on_site_check_and_unverified_report(): void
    {
        $this->move(['T1', 'T2'], 'issue', ['branch_id' => $this->chilonzor->id, 'installed_at' => today()->subDays(40)->toDateString()]);

        $this->withSession(['locale' => 'en'])->get('/stock?status=installed&days=30')->assertOk()->assertSee('T1')->assertSee('T2');
        $this->get('/home')->assertSee('2 installed devices were not verified for 30+ days.');

        $this->withSession(['locale' => 'en'])->get('/stock/'.$this->unit('T1')->id)->assertOk()->assertSee('On-site check')->assertSee('Never');
        $this->get('/stock?place=br:'.$this->chilonzor->id)->assertOk()->assertSee('T1');
        $this->post('/stock/verify', ['assets' => [$this->unit('T1')->id], 'comment' => 'Seen'])->assertRedirect();
        $this->assertNotNull($this->unit('T1')->verified_at);
        $this->assertSame('Seen', AssetMovement::where('type', 'verify')->value('comment'));

        $this->get('/stock?status=installed&days=30')->assertDontSee('>T1<', false)->assertSee('T2');
        $this->post('/stock/verify', ['assets' => [$this->unit('T3')->id]])->assertSessionHasErrors('assets'); // not installed
    }

    public function test_branch_staff_verify_only_their_devices(): void
    {
        $this->move(['T1'], 'issue', ['branch_id' => $this->chilonzor->id]);
        $this->move(['S1'], 'issue', ['branch_id' => $this->samBranch->id]);
        $staff = User::factory()->role(Role::BRANCH)->create(['holding_id' => $this->owner->holding_id]);
        $staff->branches()->attach($this->chilonzor);

        $this->actingAs($staff)->post('/stock/verify', ['assets' => [$this->unit('T1')->id]])->assertRedirect();
        $this->post('/stock/verify', ['assets' => [$this->unit('S1')->id]])->assertForbidden();
        $this->get('/stock?status=installed')->assertSee('>T1<', false)->assertDontSee('>S1<', false);
        $this->get('/stock')->assertOk()->assertSee('Chilonzor')->assertDontSee('Samarkand-1');

        $viewer = User::factory()->role(Role::VIEWER)->create(['holding_id' => $this->owner->holding_id]);
        $this->actingAs($viewer)->post('/stock/verify', ['assets' => [$this->unit('T1')->id]])->assertForbidden();
    }

    public function test_regional_manager_sees_and_moves_only_in_their_regions(): void
    {
        $manager = User::factory()->role(Role::REGIONAL)->create(['holding_id' => $this->owner->holding_id]);
        $manager->regions()->attach($this->samarkand);
        $this->actingAs($manager);

        $this->get('/stock')->assertOk()->assertSee('>S1<', false)->assertDontSee('>T1<', false);
        $this->get('/stock/'.$this->unit('T1')->id)->assertNotFound();
        $this->get('/locations')->assertSee('Samarkand WH')->assertDontSee('Central');
        $this->get('/stock')->assertSee('Samarkand-1')->assertDontSee('Chilonzor');
        $this->get('/stock?place=br:'.$this->chilonzor->id)->assertNotFound();

        $this->move(['S1'], 'issue', ['branch_id' => $this->samBranch->id])->assertSessionHasNoErrors();
        $this->move(['S2'], 'issue', ['branch_id' => $this->chilonzor->id])->assertForbidden();
        $this->post('/stock/move', ['assets' => [$this->unit('T1')->id], 'action' => 'writeoff', 'comment' => 'x'])->assertForbidden();
        $this->post('/stock/receive', ['date' => today()->toDateString(), 'warehouse_id' => $this->central->id, 'lines' => [['product_id' => $this->model->id, 'serial' => 'NEW']], 'confirm' => 1])->assertForbidden();
        $this->assertSame(Asset::IN_WH, $this->unit('S2')->status);
    }

    public function test_team_regional_manager_needs_regions(): void
    {
        $base = ['name' => 'Aziz', 'email' => 'aziz@example.com', 'password' => 'secret123', 'password_confirmation' => 'secret123', 'role' => 'regional'];

        $this->post('/users', $base)->assertSessionHasErrors('regions');
        $this->post('/users', $base + ['regions' => [$this->samarkand->id]])->assertRedirect('/users');
        $this->assertSame([$this->samarkand->id], User::where('email', 'aziz@example.com')->sole()->regions->pluck('id')->all());
    }

    public function test_branches_and_spots_are_managed_on_locations(): void
    {
        // Old addresses lead to the Devices page.
        $this->get('/regions?branch='.$this->chilonzor->id)->assertRedirect(route('stock.index', ['place' => 'br:'.$this->chilonzor->id]));
        $this->get('/installed?days=30')->assertRedirect(route('stock.index', ['status' => 'installed', 'days' => 30]));
        $this->get('/stock')->assertOk()->assertSee(route('locations.index', ['add' => 'branch']), false);

        $this->post('/locations', ['type' => 'branch', 'name' => 'Yunusobod', 'region_id' => $this->tashkent->id, 'warehouse_id' => $this->central->id])->assertRedirect();
        $branch = Branch::where('name', 'Yunusobod')->sole();
        $this->post("/branches/{$branch->id}/spots", ['name' => 'Lane 1'])->assertRedirect();
        $this->post("/branches/{$branch->id}/spots", ['name' => 'Lane 1'])->assertSessionHasErrorsIn('spot', 'name');
        $this->get('/stock?place=br:'.$branch->id)->assertOk()->assertSee('Lane 1');

        // In use: can't delete.
        $this->move(['T1'], 'issue', ['branch_id' => $this->chilonzor->id, 'spot_id' => $this->lane1->id]);
        $this->delete("/spots/{$this->lane1->id}")->assertSessionHas('error');
        $this->delete("/locations/{$this->chilonzor->id}")->assertSessionHas('error');
        $this->delete("/locations/{$branch->id}")->assertRedirect('/locations');
        $this->assertModelMissing($branch);

        $keeper = User::factory()->role(Role::WAREHOUSE)->create(['holding_id' => $this->owner->holding_id]);
        $this->actingAs($keeper)->post('/locations', ['type' => 'branch', 'name' => 'X', 'region_id' => $this->tashkent->id])->assertForbidden();
    }

    public function test_warehouse_area_location_and_responsible_default_owner(): void
    {
        $this->post('/locations', ['type' => 'warehouse', 'name' => 'North', 'region_id' => $this->tashkent->id, 'area' => '85.5', 'map_url' => 'https://yandex.uz/maps/-/CDabc123'])->assertRedirect('/locations');
        $wh = Warehouse::where('name', 'North')->sole();
        $this->assertSame([$this->owner->id, '85.50', 'https://yandex.uz/maps/-/CDabc123', null], [$wh->user_id, $wh->area, $wh->map_url, $wh->location]);
        $this->get('/locations')->assertSee(__('Open on map'));
        // Only Yandex Maps links are accepted.
        $this->post('/locations', ['type' => 'warehouse', 'name' => 'South', 'region_id' => $this->tashkent->id, 'map_url' => 'https://evil.example/maps/x'])->assertSessionHasErrors('map_url');
        $this->post('/locations', ['type' => 'warehouse', 'name' => 'South', 'region_id' => $this->tashkent->id, 'map_url' => 'javascript:alert(1)'])->assertSessionHasErrors('map_url');

        $keeper = User::factory()->role(Role::WAREHOUSE)->create(['holding_id' => $this->owner->holding_id, 'name' => 'Keeper One']);
        $this->put("/locations/{$wh->id}", ['name' => 'North', 'region_id' => $this->tashkent->id, 'user_id' => $keeper->id])->assertRedirect();
        $this->assertSame($keeper->id, $wh->fresh()->user_id);
        $this->get('/locations')->assertSee('Keeper One');

        $stranger = User::factory()->create();
        $this->put("/locations/{$wh->id}", ['name' => 'North', 'region_id' => $this->tashkent->id, 'user_id' => $stranger->id])->assertSessionHasErrors('user_id');
    }
}

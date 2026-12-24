<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Category;
use App\Models\City;
use App\Models\Employee;
use App\Models\Location;
use App\Models\Product;
use App\Models\Region;
use App\Models\Role;
use App\Models\Spot;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\StockService;
use Database\Seeders\DirectorySeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LocationsTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private int $region;

    private Warehouse $central;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DirectorySeeder::class);
        $this->owner = User::factory()->create();
        $this->actingAs($this->owner)->withSession(['locale' => 'en']);
        $this->region = Region::value('id');
        $this->central = Warehouse::create(['name' => 'Main', 'region_id' => $this->region, 'is_central' => true, 'user_id' => $this->owner->id]);
    }

    public function test_warehouses_and_branches_are_one_list_with_a_type(): void
    {
        $this->post('/locations', ['type' => 'warehouse', 'name' => 'Chilonzor', 'region_id' => $this->region])->assertRedirect('/locations');
        $this->post('/locations', ['type' => 'branch', 'name' => 'Chilonzor', 'region_id' => $this->region])->assertRedirect('/locations'); // same name, other type
        $this->post('/locations', ['type' => 'branch', 'name' => 'Chilonzor', 'region_id' => $this->region])->assertSessionHasErrors('name');
        $this->post('/locations', ['type' => 'kiosk', 'name' => 'X', 'region_id' => $this->region])->assertSessionHasErrors('type');

        // The typed models see only their type.
        $this->assertSame([3, 2, 1], [Location::count(), Warehouse::count(), Branch::count()]);
        $this->assertNull(Branch::find($this->central->id));

        $this->get('/locations')->assertOk()->assertSee('Main')->assertSee('Chilonzor')->assertSee(__('Central'));
        $this->get('/locations?type=branch')->assertOk()->assertSee(route('stock.index', ['place' => 'br:'.Branch::value('id')]), false)
            ->assertDontSee(route('stock.index', ['place' => 'wh:'.$this->central->id]), false);
        $this->get('/locations?warehouse='.$this->central->id)->assertOk()->assertSee(route('stock.index', ['place' => 'br:'.Branch::value('id')]), false);
        $this->get('/warehouses')->assertRedirect('/locations?type=warehouse');
        $this->get('/locations?add=branch')->assertOk()->assertDontSee('id="location-modal" hidden', false);
    }

    public function test_every_branch_has_a_serving_warehouse_central_by_default(): void
    {
        $this->post('/locations', ['type' => 'branch', 'name' => 'A', 'region_id' => $this->region])->assertSessionHasNoErrors();
        $a = Branch::where('name', 'A')->sole();
        $this->assertSame($this->central->id, $a->warehouse_id);
        $this->assertSame($this->central->id, Branch::create(['name' => 'B', 'region_id' => $this->region])->warehouse_id);

        $north = Warehouse::create(['name' => 'North', 'region_id' => $this->region]);
        $edit = ['name' => 'A', 'region_id' => $this->region];
        $this->put('/locations/'.$a->id, $edit + ['warehouse_id' => $north->id])->assertSessionHasNoErrors();
        $this->put('/locations/'.$a->id, $edit)->assertSessionHasNoErrors(); // not sent: kept
        $this->assertSame($north->id, $a->fresh()->warehouse_id);
        $this->put('/locations/'.$a->id, $edit + ['warehouse_id' => ''])->assertSessionHasErrors('warehouse_id');
        $this->put('/locations/'.$a->id, $edit + ['warehouse_id' => $a->id])->assertSessionHasErrors('warehouse_id'); // a branch can't serve

        // The central warehouse and a warehouse that serves branches stay.
        $this->delete('/locations/'.$this->central->id)->assertSessionHas('error');
        $this->delete('/locations/'.$north->id)->assertSessionHas('error');
        $this->assertSame(2, Warehouse::count());
    }

    public function test_other_companies_locations_are_out_of_reach(): void
    {
        $branch = Branch::create(['name' => 'Mine', 'region_id' => $this->region]);
        $this->actingAs(User::factory()->create());

        $this->get('/locations')->assertOk()->assertDontSee('Mine');
        $this->get('/locations?edit='.$branch->id)->assertNotFound();
        $this->put('/locations/'.$branch->id, ['name' => 'X', 'region_id' => $this->region])->assertNotFound();
        $this->delete('/locations/'.$branch->id)->assertNotFound();
        $this->post('/locations', ['type' => 'branch', 'name' => 'Y', 'region_id' => $this->region, 'warehouse_id' => $this->central->id])->assertSessionHasErrors('warehouse_id');
    }

    public function test_menu_sections_and_groups_fold(): void
    {
        // Every section is open; the one with the current page is marked, so it can't stay folded.
        $this->get('/receipts')->assertOk()->assertSee('data-fold="Inventory" data-current open', false)
            ->assertSee('data-fold="Inventory/Receipts" data-current open', false)->assertSee('data-fold="Structure"  open', false);
    }

    public function test_region_and_city_follow_the_country(): void
    {
        $city = City::where('region_id', $this->region)->first();
        $other = City::where('region_id', '!=', $this->region)->first();
        $country = Region::find($this->region)->country_id;

        // New: the central warehouse's country, no region yet, so the city is closed.
        $html = $this->get('/locations?add=branch')->assertOk()->getContent();
        $this->assertMatchesRegularExpression('/<option value="'.$country.'"\s+selected/', $html);
        $this->assertMatchesRegularExpression('/<select id="city_id" name="city_id"\s+disabled/', $html);
        $this->assertStringContainsString('<option value="'.$this->region.'" data-parent="'.$country.'"', $html);
        $this->assertStringContainsString('<option value="'.$city->id.'" data-parent="'.$this->region.'"', $html);

        $branch = ['type' => 'branch', 'name' => 'A', 'region_id' => $this->region];
        $this->post('/locations', ['region_id' => ''] + $branch)->assertSessionHasErrors('region_id');
        $this->post('/locations', $branch + ['city_id' => $other->id])->assertSessionHasErrors('city_id');
        $this->post('/locations', $branch + ['city_id' => $city->id, 'district' => 'Yunusobod'])->assertSessionHasNoErrors();
        $region = Region::with('country')->find($this->region);
        $address = "{$region->country->en}, {$region->en}, {$city->en}, Yunusobod";
        $this->assertSame($address, Branch::sole()->address); // never typed
        $this->get('/locations')->assertSee($address);
        $this->get('/locations?edit='.Branch::value('id'))->assertSee('<input id="address" value="'.$address.'" disabled>', false);

        // Edit: the saved city is open and selected.
        $html = $this->get('/locations?edit='.Branch::value('id'))->assertOk()->getContent();
        $this->assertDoesNotMatchRegularExpression('/<select id="city_id" name="city_id"\s+disabled/', $html);
        $this->assertMatchesRegularExpression('/<option value="'.$city->id.'" data-parent="'.$this->region.'"\s+selected/', $html);
        $this->get('/company')->assertOk()->assertSee('data-place', false);
    }

    public function test_a_branch_can_have_a_responsible_person(): void
    {
        $person = User::factory()->role(Role::WAREHOUSE)->create(['holding_id' => $this->owner->holding_id, 'name' => 'Aziz Karimov']);
        $stranger = Employee::withoutGlobalScope('tenant')->where('user_id', User::factory()->create()->id)->sole();
        $branch = ['type' => 'branch', 'name' => 'A', 'region_id' => $this->region];

        $this->get('/locations?add=branch')->assertOk()->assertSee('id="employee_id"', false);
        $this->post('/locations', $branch + ['employee_id' => $stranger->id])->assertSessionHasErrors('employee_id');
        $this->post('/locations', $branch + ['employee_id' => $person->employee->id])->assertSessionHasNoErrors();
        $a = Branch::sole();
        $this->assertSame($person->employee->id, $a->responsible->id);
        $this->assertSame([$person->employee->id, true], [$a->mainArea->employee_id, $a->mainArea->is_main]); // kept on the main area
        $this->get('/locations?type=branch')->assertOk()->assertSeeInOrder(['<tbody>', 'Aziz Karimov', '</tbody>'], false);
        $this->get('/stock?place=br:'.$a->id)->assertOk()->assertSee('Aziz Karimov');

        // Optional for a branch; a warehouse falls back to the owner.
        $this->put('/locations/'.$a->id, ['name' => 'A', 'region_id' => $this->region, 'employee_id' => ''])->assertSessionHasNoErrors();
        $this->assertNull($a->fresh()->responsible);

        // Deactivating the person: their warehouses go to the owner, their branches have nobody.
        $a->mainArea()->update(['employee_id' => $person->employee->id]);
        $this->central->update(['user_id' => $person->id]);
        $this->delete('/users/'.$person->id)->assertSessionHasNoErrors()->assertRedirect();
        $this->assertTrue($person->fresh()->isDeactivated());
        $this->assertSame([null, $this->owner->id], [$a->fresh()->responsible, $this->central->fresh()->user_id]);
    }

    public function test_a_location_has_its_own_page(): void
    {
        $this->seed(DirectorySeeder::class);
        $owner = User::factory()->create();
        $this->actingAs($owner)->withSession(['locale' => 'en']);
        $wh = Warehouse::create(['name' => 'Page warehouse', 'region_id' => Region::value('id'), 'area' => 120]);
        $branch = Branch::create(['name' => 'Page branch', 'region_id' => Region::value('id'), 'warehouse_id' => $wh->id]);

        $this->get('/locations')->assertSee(route('locations.show', $wh), false)->assertSee(route('locations.show', $branch), false);
        $this->get("/locations/{$branch->id}")->assertOk()->assertSee('Areas and spots')->assertSee('Add area')->assertSee(route('locations.show', $wh), false);
        $this->get("/locations/{$wh->id}")->assertOk()->assertSee('120')->assertSee('Page branch')->assertDontSee('Areas and spots');

        // Branch staff open only their branch; another company nothing.
        $staff = User::factory()->role(Role::BRANCH)->create(['holding_id' => $owner->holding_id]);
        $other = Branch::create(['name' => 'Other branch', 'region_id' => Region::value('id')]);
        $staff->branches()->attach($branch->id);
        $this->actingAs($staff)->get("/locations/{$branch->id}")->assertOk()->assertDontSee('Add area');
        $this->get("/locations/{$other->id}")->assertNotFound();
        $this->actingAs(User::factory()->create())->get("/locations/{$branch->id}")->assertNotFound();
    }

    public function test_the_page_links_to_what_belongs_to_the_location(): void
    {
        $this->seed(DirectorySeeder::class);
        $owner = User::factory()->create();
        $this->actingAs($owner)->withSession(['locale' => 'en']);
        $region = Region::value('id');
        $wh = Warehouse::create(['name' => 'Page warehouse', 'region_id' => $region, 'is_central' => true]);
        $branch = Branch::create(['name' => 'Page branch', 'region_id' => $region, 'warehouse_id' => $wh->id]);
        $spot = Spot::create(['branch_id' => $branch->id, 'name' => 'Lane 1']);
        $empty = Spot::create(['branch_id' => $branch->id, 'name' => 'Lane 2']);
        $stock = app(StockService::class);
        $units = $stock->receive($wh, Product::create(['name' => 'ATOL', 'category_id' => Category::value('id')]), ['P1', 'P2'], [], $owner);
        $stock->move($units->take(1), 'issue', ['branch_id' => $branch->id, 'spot_id' => $spot->id], $owner);
        $link = fn (string $route, array $params) => 'href="'.e(route($route, $params)).'"';

        $this->get("/locations/{$branch->id}")->assertOk()
            ->assertSee($link('stock.index', ['place' => 'br:'.$branch->id]), false)
            ->assertSee($link('stock.index', ['place' => 'br:'.$branch->id, 'area' => $spot->area_id, 'spot' => $spot->id]), false)
            ->assertSee($link('tickets.index', ['branch' => $branch->id]), false)
            ->assertSee($link('tickets.index', ['new' => $branch->id]), false)
            ->assertSee($link('stocktakes.index', ['start' => $branch->id]), false)
            ->assertSee($link('locations.show', ['location' => $wh->id]), false)
            ->assertDontSee(route('spots.destroy', $spot), false) // has a device
            ->assertSee(route('spots.destroy', $empty), false);
        $this->get("/locations/{$wh->id}")->assertOk()->assertSee($link('tickets.index', ['warehouse' => $wh->id]), false)
            ->assertSee($link('stock.create', ['warehouse_id' => $wh->id]), false)->assertSee($link('locations.show', ['location' => $branch->id]), false);

        // The forms open with the location chosen.
        foreach (["/stocktakes?start={$branch->id}" => $branch, "/tickets?new={$branch->id}" => $branch, "/stock/receive?warehouse_id={$wh->id}" => $wh] as $url => $chosen) {
            $this->assertMatchesRegularExpression('/<option value="'.$chosen->id.'"[^>]*selected/', $this->get($url)->assertOk()->getContent(), $url);
        }
        // An area is edited in a window over the page; closing "Edit" returns to the page.
        $this->get("/locations/{$branch->id}?area={$spot->area_id}")->assertOk()->assertSee('action="'.route('areas.update', $spot->area_id).'"', false);
        $this->get("/locations?edit={$branch->id}&from=page")->assertOk()->assertSee('data-close-href="'.route('locations.show', $branch).'"', false);

        // An open count is offered instead of a new one.
        $this->post('/stocktakes', ['location_id' => $branch->id, 'date' => today()->toDateString()]);
        $this->get("/locations/{$branch->id}")->assertSee('Count in progress')->assertDontSee($link('stocktakes.index', ['start' => $branch->id]), false);

        // Branch staff can't open the warehouse, so its name is not a link.
        $staff = User::factory()->role(Role::BRANCH)->create(['holding_id' => $owner->holding_id]);
        $staff->branches()->attach($branch->id);
        $this->actingAs($staff)->get("/locations/{$branch->id}")->assertOk()->assertSee('Page warehouse')->assertDontSee(route('locations.show', $wh), false);
    }

    public function test_a_spot_can_be_renamed(): void
    {
        $this->seed(DirectorySeeder::class);
        $owner = User::factory()->create();
        $this->actingAs($owner)->withSession(['locale' => 'en']);
        $branch = Branch::create(['name' => 'Page branch', 'region_id' => Region::value('id')]);
        $spot = Spot::create(['branch_id' => $branch->id, 'name' => 'Lane 1']);
        Spot::create(['branch_id' => $branch->id, 'name' => 'Lane 2']);
        $page = "/locations/{$branch->id}?spot={$spot->id}";

        $this->get($page)->assertOk()->assertSee('id="spot-modal"', false)->assertSee('action="'.route('spots.update', $spot).'"', false);
        $this->from($page)->put("/spots/{$spot->id}", ['name' => 'Lane 2'])->assertRedirect($page)->assertSessionHasErrorsIn('spot', 'name');
        $this->put("/spots/{$spot->id}", ['name' => ''])->assertSessionHasErrorsIn('spot', 'name');
        $this->put("/spots/{$spot->id}", ['name' => 'Lane 1'])->assertSessionHasNoErrors(); // its own name
        $this->put("/spots/{$spot->id}", ['name' => 'Room 12'])->assertRedirect(route('locations.show', $branch));
        $this->assertSame('Room 12', $spot->fresh()->name);

        // Only those who manage branches, and only in their own company.
        $this->actingAs(User::factory()->role(Role::WAREHOUSE)->create(['holding_id' => $owner->holding_id]))->put("/spots/{$spot->id}", ['name' => 'X'])->assertForbidden();
        $this->get($page)->assertOk()->assertDontSee('id="spot-modal"', false);
        $this->actingAs(User::factory()->create())->put("/spots/{$spot->id}", ['name' => 'X'])->assertNotFound();
        $this->assertSame('Room 12', $spot->fresh()->name);
    }

    public function test_catalog_window_shows_a_models_devices_with_location_spot_and_person(): void
    {
        $this->seed(DirectorySeeder::class);
        $owner = User::factory()->create();
        $this->actingAs($owner)->withSession(['locale' => 'en']);
        $region = Region::value('id');
        $wh = Warehouse::create(['name' => 'Page warehouse', 'region_id' => $region, 'is_central' => true]);
        $branch = Branch::create(['name' => 'Page branch', 'region_id' => $region, 'warehouse_id' => $wh->id]);
        $spot = Spot::create(['branch_id' => $branch->id, 'name' => 'Lane 1']);
        $model = Product::create(['name' => 'ATOL', 'category_id' => Category::value('id')]);
        $none = Product::create(['name' => 'Unused', 'category_id' => Category::value('id')]);
        $stock = app(StockService::class);
        $units = $stock->receive($wh, $model, ['P-ONE', 'P-TWO', 'P-GONE'], [], $owner);
        $stock->move($units->where('serial', 'P-ONE'), 'issue', ['branch_id' => $branch->id, 'spot_id' => $spot->id], $owner);
        $stock->move($units->where('serial', 'P-GONE'), 'writeoff', ['comment' => 'Lost'], $owner);
        $units->firstWhere('serial', 'P-ONE')->fresh()->update(['employee_id' => Employee::create(['name' => 'Malika'])->id]);

        $this->get('/catalog')->assertOk()->assertSee('data-devices="'.route('catalog.devices', $model).'"', false)->assertDontSee(route('catalog.devices', $none), false);
        $html = $this->get("/catalog/{$model->id}/devices")->assertOk()->assertSee('P-TWO')->assertSee('Page warehouse')->assertDontSee('P-GONE')->getContent();
        $row = collect(explode('<tr>', $html))->first(fn ($r) => str_contains($r, 'P-ONE'));
        $this->assertStringContainsString($units->firstWhere('serial', 'P-ONE')->inventory_number, $row);
        $this->assertStringContainsString('Page branch, Lane 1', strip_tags($row));
        $this->assertStringContainsString('Malika', $row);
        $id = $units->firstWhere('serial', 'P-ONE')->id;
        $this->assertStringContainsString('name="assets[]" value="'.$id.'" form="devices-pick"', $row);
        $this->get('/catalog')->assertSee('id="devices-pick"', false);
        $this->get('/labels?assets[]='.$id)->assertOk()->assertSee('P-ONE')->assertDontSee('P-TWO');

        // Branch staff see only their branch's devices; another company nothing.
        $staff = User::factory()->role(Role::BRANCH)->create(['holding_id' => $owner->holding_id]);
        $staff->branches()->attach($branch->id);
        $this->actingAs($staff)->get("/catalog/{$model->id}/devices")->assertOk()->assertSee('P-ONE')->assertDontSee('P-TWO')
            ->assertDontSee('devices-pick', false); // may not print labels
        $this->get('/catalog')->assertOk()->assertDontSee('devices-pick', false);
        $this->actingAs(User::factory()->create())->get("/catalog/{$model->id}/devices")->assertNotFound();
    }
}

<?php

namespace Tests\Feature;

use App\Models\Asset;
use App\Models\Category;
use App\Models\Product;
use App\Models\Region;
use App\Models\Role;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\Depreciation;
use App\Services\StockService;
use Database\Seeders\DirectorySeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Depreciation: the rate from the category or the model, the straight-line figures, the report and who sees it. */
class DepreciationTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private Category $sub;

    private Warehouse $warehouse;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DirectorySeeder::class);
        $this->withSession(['locale' => 'en']);
        $this->travelTo(today()->setDate(2027, 6, 15));
        $this->owner = User::factory()->create();
        $this->sub = Category::equipment()->whereNotNull('parent_id')->firstOrFail();
        $this->sub->parent->update(['rate' => 20]);
        $this->actingAs($this->owner);
        $this->warehouse = Warehouse::create(['name' => 'Main', 'region_id' => Region::value('id')]);
    }

    private function device(Product $product, ?float $price, ?string $bought, string $serial): Asset
    {
        return app(StockService::class)->receive($this->warehouse, $product, [['serial' => $serial, 'price' => $price]],
            ['purchase_date' => $bought], $this->owner)->first();
    }

    private function model(string $name, array $extra = []): Product
    {
        $this->post('/catalog', ['name' => $name, 'category_id' => $this->sub->id] + $extra)->assertSessionHasNoErrors();

        return Product::where('name', $name)->sole();
    }

    public function test_rate_comes_from_the_category_and_the_model_may_set_its_own(): void
    {
        $service = app(Depreciation::class);
        $plain = $this->model('Scale A');
        $a = $this->device($plain, 1_200_000, '2027-01-20', 'A1');

        // A subcategory without a rate takes its main category's: 20% a year, from the month after the purchase.
        // Bought in January, counted in June: February to June = 5 months of 1 200 000 × 20% ÷ 12 = 20 000.
        $this->assertSame(20.0, $service->rate($a->fresh()));
        $figures = $service->of($a->fresh());
        $this->assertSame([5, 20000.0, 100000.0, 1100000.0, 20000.0], [$figures['months'], $figures['monthly'], $figures['accumulated'], $figures['residual'], $figures['this_month']]);
        $this->assertSame('2027-02-01', $figures['from']->toDateString());

        // The subcategory's own rate wins over the main one; the model's own wins over both.
        $this->sub->update(['rate' => 10]);
        $this->assertSame(10.0, $service->rate($a->fresh()));
        $this->get('/catalog?edit='.$plain->id)->assertOk()->assertSee('Depreciation, % per year');
        $this->put("/catalog/{$plain->id}", ['name' => 'Scale A', 'category_id' => $this->sub->id, 'depreciation_rate' => 50])->assertSessionHasNoErrors();
        $this->assertSame(50.0, $service->rate($a->fresh()));
        $this->put("/catalog/{$plain->id}", ['name' => 'Scale A', 'category_id' => $this->sub->id, 'depreciation_rate' => 140])->assertSessionHasErrors('depreciation_rate');
        // Emptied again: back to the category.
        $this->put("/catalog/{$plain->id}", ['name' => 'Scale A', 'category_id' => $this->sub->id, 'depreciation_rate' => ''])->assertSessionHasNoErrors();
        $this->assertSame(10.0, $service->rate($a->fresh()));
    }

    public function test_a_device_never_goes_below_zero_and_stops_when_it_leaves(): void
    {
        $service = app(Depreciation::class);
        $model = $this->model('Scanner B', ['depreciation_rate' => 60]);

        // 60% a year is spent in 20 months: an old device is worth nothing, not less.
        $old = $this->device($model, 500_000, '2024-01-10', 'B1');
        $figures = $service->of($old->fresh());
        $this->assertSame([500000.0, 0.0, 0.0], [$figures['accumulated'], $figures['residual'], $figures['this_month']]);

        // Bought this month: nothing yet. Asked about an earlier month: what it was then.
        $new = $this->device($model, 600_000, '2027-06-02', 'B2');
        $this->assertSame([0, 0.0, 600000.0], [$service->of($new->fresh())['months'], $service->of($new->fresh())['accumulated'], $service->of($new->fresh())['residual']]);
        $mid = $this->device($model, 600_000, '2027-01-05', 'B3');
        $this->assertSame(60000.0, $service->of($mid->fresh(), today()->setDate(2027, 3, 1))['accumulated']); // February, March

        // Written off in June: later months add nothing.
        app(StockService::class)->move(collect([$mid]), 'writeoff', ['comment' => 'Broken'], $this->owner);
        $this->assertSame(150000.0, $service->of($mid->fresh(), today()->setDate(2027, 12, 1))['accumulated']); // February to June
        $this->assertSame(0.0, $service->of($mid->fresh(), today()->setDate(2027, 12, 1))['this_month']);

        // Without a price, a date or a rate there is nothing to count.
        $this->assertNull($service->of($this->device($model, null, '2027-01-05', 'B4')->fresh()));
        $this->sub->parent->update(['rate' => null]);
        $this->assertNull($service->of($this->device($this->model('No rate'), 100_000, '2027-01-05', 'N1')->fresh()));
    }

    public function test_report_totals_by_category_and_place_and_lists_what_is_not_counted(): void
    {
        $model = $this->model('Scale A');
        $this->device($model, 1_200_000, '2027-01-20', 'SCALE-1');
        $this->device($model, 2_400_000, '2027-03-01', 'SCALE-2'); // April, May, June = 3 × 40 000
        $this->device($model, null, '2027-03-01', 'SCALE-3');
        $gone = $this->device($model, 900_000, '2027-01-20', 'SCALE-4');
        app(StockService::class)->move(collect([$gone]), 'writeoff', ['comment' => 'Lost'], $this->owner);

        $this->get('/depreciation')->assertOk()
            ->assertSeeInOrder(['Purchase value', '3 600 000', 'Depreciated', '220 000', 'Residual value', '3 380 000', 'This month', '60 000'])
            ->assertSee($this->sub->label())->assertSee('Not counted');
        $this->get('/depreciation?tab=place')->assertSee('Main')->assertSee('3 380 000');
        $this->get('/depreciation?tab=devices')->assertSee('SCALE-1')->assertSee('SCALE-2')->assertDontSee('SCALE-3')->assertDontSee('SCALE-4')->assertSee('1 100 000');
        $this->get('/depreciation?tab=skipped')->assertSee('SCALE-3')->assertSee('Purchase price')->assertDontSee('SCALE-1');
        // An earlier month: only what was bought before it counts.
        $this->get('/depreciation?month=2027-02')->assertSeeInOrder(['Depreciated', '20 000', 'Residual value', '3 580 000']);
        $this->get('/depreciation?month=nope')->assertSessionHasErrors('month');

        $csv = $this->get('/depreciation?export=csv')->assertOk()->assertDownload('depreciation-2027-06.csv')->streamedContent();
        $this->assertStringContainsString('SCALE-1;"Scale A"', $csv);
        $this->assertStringContainsString('1200000;20;100000;1100000;20000', $csv);
        $this->assertStringNotContainsString('SCALE-3', $csv);

        // The device page shows its own figures.
        $this->get('/stock/'.Asset::where('serial', 'SCALE-1')->value('id'))->assertSee('Residual value')->assertSee('1 100 000');
    }

    public function test_only_roles_with_the_right_open_the_report_and_only_their_company(): void
    {
        $model = $this->model('Scale A');
        $this->device($model, 1_200_000, '2027-01-20', 'SCALE-1');

        $staff = fn (string $role) => User::factory()->create(['holding_id' => $this->owner->holding_id, 'role_id' => Role::where('key', $role)->value('id')]);
        $this->actingAs($staff(Role::ADMIN))->get('/depreciation')->assertOk()->assertSee('1 200 000');
        $this->actingAs($staff('purchaser'))->get('/depreciation')->assertOk();
        $this->actingAs($staff('warehouse'))->get('/depreciation')->assertForbidden();
        $this->actingAs($staff('viewer'))->get('/depreciation')->assertForbidden();
        auth()->logout();
        $this->get('/depreciation')->assertRedirect('/login');

        // Another company sees nothing of this one.
        $this->actingAs(User::factory()->create())->get('/depreciation?tab=devices')->assertOk()->assertDontSee('SCALE-1')->assertDontSee('1 200 000');
    }
}

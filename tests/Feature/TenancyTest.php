<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Category;
use App\Models\Company;
use App\Models\Holding;
use App\Models\Product;
use App\Models\Region;
use App\Models\User;
use App\Models\Warehouse;
use Database\Seeders\DirectorySeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use LogicException;
use Tests\TestCase;

/** Users of company A can never read or change data of company B. */
class TenancyTest extends TestCase
{
    use RefreshDatabase;

    private User $a;

    private User $b;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DirectorySeeder::class);

        $this->a = User::factory()->create();
        $this->b = User::factory()->create();

        foreach ([$this->a, $this->b] as $user) {
            Branch::withoutGlobalScope('tenant')->create([
                'holding_id' => $user->holding_id, 'name' => 'Branch of '.$user->name, 'region_id' => Region::value('id'),
            ]);
            Product::withoutGlobalScope('tenant')->create([
                'holding_id' => $user->holding_id, 'category_id' => Category::value('id'), 'name' => 'Model of '.$user->name, 'user_id' => $user->id,
            ]);
        }
    }

    public function test_queries_only_see_own_company(): void
    {
        $this->actingAs($this->a);

        foreach ([Branch::class, Product::class] as $model) {
            $this->assertSame([$this->a->holding_id], $model::pluck('holding_id')->unique()->values()->all(), $model);
        }
    }

    public function test_records_of_another_company_are_not_found(): void
    {
        $foreign = Branch::withoutGlobalScope('tenant')->where('holding_id', $this->b->holding_id)->sole();

        $this->actingAs($this->a);
        $this->assertNull(Branch::find($foreign->id));
        $this->assertSame(0, Branch::whereKey($foreign->id)->update(['name' => 'Hacked']));
        $this->assertSame(0, Branch::whereKey($foreign->id)->delete());
        $this->assertSame('Branch of '.$this->b->name, $foreign->fresh()->name);
    }

    public function test_new_records_belong_to_own_company(): void
    {
        $this->actingAs($this->a);

        $branch = Branch::create(['name' => 'New', 'region_id' => Region::value('id')]);
        $this->assertSame($this->a->holding_id, $branch->holding_id);
    }

    public function test_cannot_save_into_another_company(): void
    {
        $this->actingAs($this->a);

        $this->expectException(LogicException::class);
        Branch::create(['holding_id' => $this->b->holding_id, 'name' => 'Sneaky', 'region_id' => Region::value('id')]);
    }

    public function test_super_admin_and_console_see_everything(): void
    {
        $this->assertSame(2, Branch::count()); // no user: console, seeders, jobs

        $this->actingAs(User::factory()->superAdmin()->create());
        $this->assertSame(2, Branch::count());
    }

    public function test_keys_are_ulids(): void
    {
        $this->assertTrue(Str::isUlid($this->a->id));
        $this->assertTrue(Str::isUlid($this->a->holding_id));
        $this->assertTrue(Str::isUlid(Branch::withoutGlobalScope('tenant')->value('id')));
    }

    public function test_approval_creates_the_central_warehouse_once(): void
    {
        $owner = User::factory()->withCompanyStatus(Holding::PENDING)->create();
        $region = Region::where('en', 'Samarkand Region')->first() ?? Region::first();
        Company::withoutGlobalScope('tenant')->create([
            'holding_id' => $owner->holding_id, 'user_id' => $owner->id, 'name' => 'Test MChJ',
            'tax_id' => '123456789', 'region_id' => $region->id, 'address' => 'Samarqand',
        ]);

        $holding = $owner->holding;
        $holding->approve();
        $holding->approve();

        $central = Warehouse::withoutGlobalScope('tenant')->where('holding_id', $holding->id)->sole();
        $this->assertSame([true, $region->id, $owner->id], [$central->is_central, $central->region_id, $central->user_id]);
        $this->assertSame(0, Branch::withoutGlobalScope('tenant')->where('holding_id', $holding->id)->count());
    }
}

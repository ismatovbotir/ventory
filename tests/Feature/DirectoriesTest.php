<?php

namespace Tests\Feature;

use App\Models\Brand;
use App\Models\Category;
use App\Models\City;
use App\Models\Country;
use App\Models\Region;
use App\Models\User;
use App\Support\Icons;
use Database\Seeders\DirectorySeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class DirectoriesTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        return User::factory()->superAdmin()->create();
    }

    public function test_seeder_fills_directories_and_can_run_twice(): void
    {
        $this->seed(DirectorySeeder::class);
        $this->seed(DirectorySeeder::class);

        $this->assertSame(3, Country::count());
        $this->assertSame(39, Region::count());
        $this->assertSame(218, City::count());
        $register = Category::where('en', 'Cash register')->sole();
        $this->assertSame('POS equipment', $register->parent->en);
        $this->assertSame('cash-register', $register->icon);
        $this->assertTrue(Brand::where('name', 'Zebra')->exists());
        $this->assertSame('Uzbekistan', City::where('en', 'Tashkent')->sole()->region->country->en);
    }

    public function test_super_admin_opens_every_directory(): void
    {
        $this->seed(DirectorySeeder::class);
        $this->actingAs($this->admin());

        foreach (['categories' => 'Онлайн-касса', 'brands' => 'Honeywell', 'countries' => 'Узбекистан', 'regions' => 'Ферганская область', 'cities' => 'Самарканд'] as $type => $text) {
            $this->withSession(['locale' => 'ru'])->get("/admin/directories/{$type}")->assertOk()->assertSee($text);
        }

        $this->get('/admin/directories/unknown')->assertNotFound();
    }

    public function test_super_admin_adds_edits_and_deletes_inventory_type(): void
    {
        $this->actingAs($this->admin());

        $this->post('/admin/directories/categories', ['uz' => 'Planshet', 'ru' => 'Планшет', 'en' => 'Tablet', 'rate' => 20])
            ->assertRedirect('/admin/directories/categories');
        $category = Category::where('en', 'Tablet')->sole();
        $this->assertSame(20, $category->rate);

        $this->put("/admin/directories/categories/{$category->id}", ['uz' => 'Planshet', 'ru' => 'Планшет', 'en' => 'Tablet PC', 'rate' => ''])
            ->assertRedirect();
        $this->assertSame('Tablet PC', $category->fresh()->en);
        $this->assertNull($category->fresh()->rate);

        $this->delete("/admin/directories/categories/{$category->id}")->assertRedirect();
        $this->assertModelMissing($category);
    }

    public function test_city_needs_existing_region(): void
    {
        $this->actingAs($this->admin());

        $this->post('/admin/directories/cities', ['uz' => 'Qibray', 'ru' => 'Кибрай', 'en' => 'Qibray', 'region_id' => 999])
            ->assertSessionHasErrors('region_id');

        $this->seed(DirectorySeeder::class);
        $region = Region::where('en', 'Tashkent Region')->sole();

        $this->post('/admin/directories/cities', ['uz' => 'Qibray', 'ru' => 'Кибрай', 'en' => 'Qibray', 'region_id' => $region->id])
            ->assertRedirect();
        $this->assertSame($region->id, City::where('en', 'Qibray')->sole()->region_id);
    }

    public function test_entries_in_use_cannot_be_deleted(): void
    {
        $this->seed(DirectorySeeder::class);
        $this->actingAs($admin = $this->admin());

        $region = Region::where('en', 'Fergana Region')->sole();
        $this->from('/admin/directories/regions')->delete("/admin/directories/regions/{$region->id}")
            ->assertRedirect('/admin/directories/regions')->assertSessionHas('error');
        $this->assertModelExists($region);

        // An inventory type used by a tenant's product.
        $owner = User::factory()->create();
        $category = Category::where('en', 'Scale')->sole();
        DB::table('products')->insert([
            'id' => (string) Str::ulid(), 'holding_id' => $owner->holding_id, 'category_id' => $category->id,
            'name' => 'CAS PR-15', 'user_id' => $owner->id,
        ]);

        $this->delete("/admin/directories/categories/{$category->id}")->assertSessionHas('error');
        $this->assertModelExists($category);
    }

    public function test_tenants_cannot_manage_directories(): void
    {
        $this->seed(DirectorySeeder::class);
        $category = Category::first();

        foreach ([User::factory()->create(), User::factory()->staff()->create()] as $user) {
            $this->actingAs($user);
            $this->get('/admin/directories/categories')->assertForbidden();
            $this->post('/admin/directories/categories', ['uz' => 'X', 'ru' => 'X', 'en' => 'X'])->assertForbidden();
            $this->delete("/admin/directories/categories/{$category->id}")->assertForbidden();
        }

        $this->assertModelExists($category);
    }

    public function test_subcategories_are_two_levels(): void
    {
        $this->actingAs($this->admin());
        $parent = Category::create(['uz' => 'Printerlar', 'ru' => 'Принтеры', 'en' => 'Printers']);
        $child = Category::create(['uz' => 'Yorliq', 'ru' => 'Этикетки', 'en' => 'Label', 'parent_id' => $parent->id]);

        // A subcategory cannot be a parent (only two levels)...
        $this->post('/admin/directories/categories', ['uz' => 'A', 'ru' => 'A', 'en' => 'A', 'parent_id' => $child->id])
            ->assertSessionHasErrors('parent_id');
        // ...a category with children cannot become a child...
        $other = Category::create(['uz' => 'B', 'ru' => 'B', 'en' => 'B']);
        $this->put("/admin/directories/categories/{$parent->id}", ['uz' => 'P', 'ru' => 'P', 'en' => 'P', 'parent_id' => $other->id])
            ->assertSessionHasErrors('parent_id');
        // ...and a category cannot be its own parent.
        $this->put("/admin/directories/categories/{$other->id}", ['uz' => 'B', 'ru' => 'B', 'en' => 'B', 'parent_id' => $other->id])
            ->assertSessionHasErrors('parent_id');

        // A parent with subcategories cannot be deleted.
        $this->delete("/admin/directories/categories/{$parent->id}")->assertSessionHas('error');
        $this->assertModelExists($parent);
    }

    public function test_category_icon_must_come_from_icon_set(): void
    {
        $this->actingAs($this->admin());

        $this->post('/admin/directories/categories', ['uz' => 'T', 'ru' => 'Т', 'en' => 'Scales', 'icon' => 'scale'])->assertRedirect();
        $this->assertSame('scale', Category::where('en', 'Scales')->sole()->icon);

        $this->post('/admin/directories/categories', ['uz' => 'X', 'ru' => 'X', 'en' => 'X', 'icon' => '<script>'])
            ->assertSessionHasErrors('icon');

        $this->get('/admin/directories/categories')->assertOk()->assertSee('class="icon-pick"', false);
    }

    public function test_brand_logo_upload_replace_and_delete(): void
    {
        Storage::fake('public');
        $this->actingAs($this->admin());

        $this->post('/admin/directories/brands', ['name' => 'Zebra', 'image' => UploadedFile::fake()->image('zebra.png')])->assertRedirect();
        $brand = Brand::where('name', 'Zebra')->sole();
        Storage::disk('public')->assertExists($first = $brand->image);

        // Brand names are unique.
        $this->post('/admin/directories/brands', ['name' => 'Zebra'])->assertSessionHasErrors('name');

        // Replacing the logo deletes the old file.
        $this->put("/admin/directories/brands/{$brand->id}", ['name' => 'Zebra', 'image' => UploadedFile::fake()->image('new.png')]);
        Storage::disk('public')->assertMissing($first);
        Storage::disk('public')->assertExists($second = $brand->fresh()->image);

        // Not an image (or SVG) is refused.
        $this->put("/admin/directories/brands/{$brand->id}", ['name' => 'Zebra', 'image' => UploadedFile::fake()->create('x.svg', 1, 'image/svg+xml')])
            ->assertSessionHasErrors('image');

        // Deleting the brand deletes its logo.
        $this->delete("/admin/directories/brands/{$brand->id}")->assertRedirect();
        Storage::disk('public')->assertMissing($second);
    }

    public function test_brands_are_offered_only_in_their_categories(): void
    {
        $this->seed(DirectorySeeder::class);
        $cat = fn (string $en) => Category::where('en', $en)->value('id');
        $zebra = Brand::where('name', 'Zebra')->sole();
        $this->assertTrue(Brand::fits($zebra->id, $cat('Label printer')));
        $this->assertTrue(Brand::fits($zebra->id, $cat('POS equipment')), 'a main category offers the brands of its subcategories');
        $this->assertFalse(Brand::fits($zebra->id, $cat('Laptop')));
        $this->assertTrue(Brand::fits(Brand::where('name', 'HP')->value('id'), $cat('Laptop')), 'a ticked main category covers its subcategories');

        // The super admin ticks the categories.
        $this->actingAs($this->admin());
        $this->get("/admin/directories/brands?edit={$zebra->id}")->assertOk()->assertSee('name="categories[]" value="'.$cat('Label printer').'" checked', false);
        $this->put("/admin/directories/brands/{$zebra->id}", ['name' => 'Zebra', 'categories' => [$cat('Laptop')]])->assertSessionHasNoErrors();
        $this->assertSame([$cat('Laptop')], $zebra->categories()->pluck('categories.id')->all());
        $this->post('/admin/directories/brands', ['name' => 'NoName'])->assertSessionHasNoErrors();
        $this->get('/admin/directories/brands?q=NoName')->assertSee(__('not offered'));

        // A company may pick only a fitting brand; the picker knows where each brand fits.
        $this->actingAs(User::factory()->create());
        $this->post('/catalog', ['name' => 'X1', 'category_id' => $cat('Scale'), 'brand_id' => $zebra->id])->assertSessionHasErrors('brand_id');
        $this->post('/catalog', ['name' => 'X1', 'category_id' => $cat('Scale'), 'brand_id' => Brand::where('name', 'CAS')->value('id')])->assertSessionHasNoErrors();
        $this->get('/catalog')->assertSee('data-fits="'.$cat('Laptop').','.$cat('Computers and office equipment').'"', false);
    }

    public function test_icons_are_valid_and_render(): void
    {
        foreach (Icons::all() as $name => $inner) {
            $this->assertMatchesRegularExpression('/^[a-z0-9-]+$/', $name);
            $this->assertNotFalse(simplexml_load_string(Icons::svg($name)), "Icon {$name} is not valid SVG");
        }
    }
}

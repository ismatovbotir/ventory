<?php

namespace Tests\Feature;

use App\Models\City;
use App\Models\Company;
use App\Models\Holding;
use App\Models\Role;
use App\Models\User;
use App\Models\Warehouse;
use Database\Seeders\DirectorySeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class OnboardingTest extends TestCase
{
    use RefreshDatabase;

    private array $profile = [
        'name' => 'SavdoMart MChJ',
        'tax_id' => '301234567',
        'phone' => '+998 90 123 45 67',
        'email' => 'info@savdomart.uz',
        'district' => 'Yunusobod, Amir Temur 1',
        'address' => 'Typed by hand', // ignored: put together from the other fields
        'map_url' => 'https://yandex.uz/maps/10335/tashkent/?ll=69.240562,41.311081&z=17',
    ];

    protected function setUp(): void
    {
        parent::setUp();

        // Region and city come from the system directories.
        $this->seed(DirectorySeeder::class);
        $city = City::where('en', 'Tashkent')->firstOrFail();
        $this->profile += ['region_id' => $city->region_id, 'city_id' => $city->id];
    }

    public function test_signup_creates_draft_company_and_owner(): void
    {
        $this->post('/register', [
            'company_type' => 'supplier',
            'locale' => 'kk',
            'name' => 'Aziz Karimov',
            'email' => 'aziz@example.com',
            'password' => 'secret123',
            'password_confirmation' => 'secret123',
        ])->assertRedirect('/company');

        $user = User::where('email', 'aziz@example.com')->firstOrFail();
        $this->assertAuthenticatedAs($user);
        $this->assertTrue($user->isOwner());
        $this->assertSame(['supplier'], $user->holding->types);
        $this->assertSame('kk', $user->locale);
        $this->assertSame(Holding::DRAFT, $user->holding->status);
    }

    public function test_signup_rejects_unknown_company_type(): void
    {
        $this->post('/register', [
            'company_type' => 'super_admin',
            'name' => 'X',
            'email' => 'x@example.com',
            'password' => 'secret123',
            'password_confirmation' => 'secret123',
        ])->assertSessionHasErrors('company_type');

        $this->post('/register', [
            'name' => 'X',
            'email' => 'x@example.com',
            'password' => 'secret123',
            'password_confirmation' => 'secret123',
        ])->assertSessionHasErrors('company_type');

        // Client and seller: both types.
        $this->post('/register', ['company_type' => 'both', 'locale' => 'uz', 'name' => 'B', 'email' => 'b@example.com', 'password' => 'secret123', 'password_confirmation' => 'secret123'])->assertRedirect('/company');
        $this->assertSame(['retail', 'supplier'], User::where('email', 'b@example.com')->sole()->holding->types);
        auth()->logout();
        $this->get('/register')->assertOk()->assertSee('<select id="company_type"', false)->assertSee('Тоҷикӣ');
        $this->assertGuest();
    }

    public function test_unapproved_company_only_sees_profile_page(): void
    {
        $this->actingAs(User::factory()->withCompanyStatus(Holding::DRAFT)->create());

        $this->get('/home')->assertRedirect('/company');
        $this->get('/users')->assertRedirect('/company');
        $this->get('/company')->assertOk()->assertSee('name="tax_id"', false);
    }

    public function test_saving_profile_sends_company_for_review(): void
    {
        $owner = User::factory()->withCompanyStatus(Holding::DRAFT)->create();

        $this->actingAs($owner)->put('/company', $this->profile)->assertRedirect('/company');

        $holding = $owner->holding->fresh();
        $this->assertSame(Holding::PENDING, $holding->status);
        $this->assertSame('SavdoMart MChJ', $holding->name);
        $this->assertSame('301234567', $holding->company->tax_id);
        $this->assertSame(['lat' => 41.311081, 'lng' => 69.240562], $holding->company->location); // read from the map link
        $this->assertStringStartsWith('https://yandex.uz/maps/', $holding->company->map_url);

        // Still waiting: no panel yet.
        $this->get('/home')->assertRedirect('/company');
    }

    public function test_logo_is_made_small_and_can_be_removed(): void
    {
        Storage::fake('public');
        $owner = User::factory()->withCompanyStatus(Holding::DRAFT)->create();
        $big = UploadedFile::fake()->image('logo.jpg', 1200, 600);
        $this->actingAs($owner)->put('/company', ['logo' => $big] + $this->profile)->assertSessionHasNoErrors();
        $path = Company::withoutGlobalScopes()->where('holding_id', $owner->holding_id)->value('logo');
        Storage::disk('public')->assertExists($path);
        $this->assertStringEndsWith('.png', $path);
        $this->assertSame([256, 128], array_slice(getimagesizefromstring(Storage::disk('public')->get($path)), 0, 2));
        $this->actingAs($owner->fresh())->get('/company')->assertSee($path);

        $svg = UploadedFile::fake()->createWithContent('logo.svg', '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>');
        $this->put('/company', ['logo' => $svg] + $this->profile)->assertSessionHasErrors('logo');

        $this->put('/company', ['remove_logo' => 1] + $this->profile)->assertSessionHasNoErrors();
        $this->assertNull(Company::withoutGlobalScopes()->where('holding_id', $owner->holding_id)->value('logo'));
        Storage::disk('public')->assertMissing($path);
    }

    public function test_profile_validates_inn(): void
    {
        $owner = User::factory()->withCompanyStatus(Holding::DRAFT)->create();

        $this->actingAs($owner)->put('/company', ['tax_id' => '12ab'] + $this->profile)
            ->assertSessionHasErrors('tax_id');
    }

    public function test_city_must_be_in_the_chosen_region(): void
    {
        $owner = User::factory()->withCompanyStatus(Holding::DRAFT)->create();
        $otherCity = City::where('region_id', '!=', $this->profile['region_id'])->firstOrFail();

        $this->actingAs($owner)->put('/company', ['city_id' => $otherCity->id] + $this->profile)->assertSessionHasErrors('city_id');
        $this->put('/company', ['region_id' => ''] + $this->profile)->assertSessionHasErrors('region_id');
    }

    public function test_staff_cannot_change_profile(): void
    {
        $this->actingAs(User::factory()->staff()->create())
            ->put('/company', $this->profile)->assertForbidden();
    }

    public function test_super_admin_approves_company_and_owner_gets_panel(): void
    {
        $owner = User::factory()->withCompanyStatus(Holding::DRAFT)->create();
        $this->actingAs($owner)->put('/company', $this->profile);

        $admin = User::factory()->superAdmin()->create();
        $this->actingAs($admin)->get('/admin/tenants')->assertOk()->assertSee('SavdoMart MChJ')->assertSee('301234567');
        $this->post("/admin/tenants/{$owner->holding_id}/approve")->assertRedirect();

        $this->assertSame(Holding::ACTIVE, $owner->holding->fresh()->status);

        // Approval created the central warehouse in the profile's city.
        $central = Warehouse::withoutGlobalScope('tenant')->where('holding_id', $owner->holding_id)->sole();
        $this->assertTrue($central->is_central);
        $this->assertSame(__('Central warehouse', [], $owner->fresh()->locale), $central->name);
        $this->assertSame([$this->profile['city_id'], 'Yunusobod, Amir Temur 1'], [$central->city_id, $central->district]);
        $this->assertStringEndsWith(', Yunusobod, Amir Temur 1', $central->address);
        $this->assertSame($owner->holding->fresh()->company->address, $central->address);
        $this->actingAs($owner->fresh())->get('/home')->assertOk();
    }

    public function test_rejected_company_can_resend_profile(): void
    {
        $owner = User::factory()->withCompanyStatus(Holding::DRAFT)->create();
        $this->actingAs($owner)->put('/company', $this->profile);

        $this->actingAs(User::factory()->superAdmin()->create())
            ->post("/admin/tenants/{$owner->holding_id}/reject");
        $this->assertSame(Holding::REJECTED, $owner->holding->fresh()->status);

        $this->actingAs($owner->fresh())->put('/company', $this->profile);
        $this->assertSame(Holding::PENDING, $owner->holding->fresh()->status);
    }

    public function test_cannot_approve_company_without_profile(): void
    {
        $owner = User::factory()->withCompanyStatus(Holding::DRAFT)->create();

        $this->actingAs(User::factory()->superAdmin()->create())
            ->post("/admin/tenants/{$owner->holding_id}/approve")->assertStatus(422);
    }

    public function test_only_super_admin_opens_admin_pages(): void
    {
        $owner = User::factory()->create();

        $this->actingAs($owner)->get('/admin/tenants')->assertForbidden();
        $this->post("/admin/tenants/{$owner->holding_id}/approve")->assertForbidden();
    }

    public function test_super_admin_home_goes_to_tenants(): void
    {
        $this->actingAs(User::factory()->superAdmin()->create())
            ->get('/home')->assertRedirect(route('admin.tenants.index'));
    }

    public function test_seeder_creates_super_admin_from_env(): void
    {
        config(['ventory.super_admin' => ['name' => 'Root', 'email' => 'root@ventory.uz', 'password' => 'admin-pass-1']]);

        $this->seed();
        $this->seed(); // safe to run twice

        $admin = User::where('email', 'root@ventory.uz')->sole();
        $this->assertTrue($admin->isSuperAdmin());
        $this->assertNull($admin->holding_id);
        $this->assertSame(count(config('ventory.roles')), Role::count());

        $this->post('/login', ['email' => 'root@ventory.uz', 'password' => 'admin-pass-1'])->assertRedirect('/home');
    }
}

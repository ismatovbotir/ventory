<?php

namespace Tests\Feature;

use App\Models\Holding;
use App\Models\User;
use App\Support\DevCompanies;
use Database\Seeders\DevCompanySeeder;
use Database\Seeders\DirectorySeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class DevCompanyTest extends TestCase
{
    use RefreshDatabase;

    public function test_test_company_is_ready_to_use_and_seeding_twice_is_safe(): void
    {
        $this->seed(DirectorySeeder::class);
        $this->seed(DevCompanySeeder::class);

        // The owner saves the profile (which renames the holding), then seeding runs again.
        Holding::where('name', 'SavdoMart')->update(['name' => 'SavdoMart MChJ']);
        $this->seed(DevCompanySeeder::class);
        $this->assertSame(3, Holding::count());
        Holding::where('name', 'SavdoMart MChJ')->update(['name' => 'SavdoMart']);

        $holding = Holding::where('name', 'SavdoMart')->sole();
        $this->assertTrue($holding->isActive());
        $this->assertSame('300000001', $holding->company->tax_id);
        $this->assertSame(2, $holding->users()->count());
        // Approval added the central warehouse; the seeder adds one branch.
        $this->assertSame(2, DB::table('locations')->where('holding_id', $holding->id)->count());

        $this->post('/login', ['email' => 'owner@ventory.local', 'password' => DevCompanies::PASSWORD])->assertRedirect('/home');
        $this->get('/home')->assertOk()->assertSee('Sardor Nazarov');
        $this->get('/users')->assertOk()->assertSee('Dilnoza Rahimova');
        $this->assertTrue(User::where('email', 'staff@ventory.local')->sole()->hasRole('warehouse'));

        // One test company per type.
        $this->assertSame(['service'], Holding::where('name', 'TexServis')->sole()->types);
        $this->assertSame(['seller', 'service'], Holding::where('name', 'POS Market')->sole()->types);
        $this->assertTrue(User::where('email', 'service@ventory.local')->sole()->isOwner());
        $this->assertTrue(User::where('email', 'seller-staff@ventory.local')->sole()->hasRole('admin'));
    }

    public function test_main_seeder_adds_test_company_only_in_local(): void
    {
        $this->seed(); // testing environment
        $this->assertFalse(Holding::where('name', 'SavdoMart')->exists());

        $this->app->detectEnvironment(fn () => 'local');
        $this->seed();
        $this->assertTrue(Holding::where('name', 'SavdoMart')->exists());
    }
}

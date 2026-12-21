<?php

namespace Tests\Feature;

use App\Models\Holding;
use App\Models\Region;
use App\Models\Role;
use App\Models\User;
use App\Models\Warehouse;
use Database\Seeders\DirectorySeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** List pages follow the Model catalog design: the list is full width, "Add" is on top and opens a modal. */
class ListModalsTest extends TestCase
{
    use RefreshDatabase;

    public function test_list_pages_add_and_edit_in_modals(): void
    {
        $this->seed(DirectorySeeder::class);
        $owner = User::factory()->create();
        $this->actingAs($owner)->withSession(['locale' => 'en']);
        $wh = Warehouse::create(['name' => 'Central', 'region_id' => Region::value('id')]);
        $member = User::factory()->role(Role::VIEWER)->create(['holding_id' => $owner->holding_id, 'name' => 'Aziz']);

        foreach (['/locations' => 'location-modal', '/users' => 'member-modal', '/maintenance/tools' => 'tool-modal', '/service-centers' => 'outside-modal'] as $url => $modal) {
            $html = $this->get($url)->assertOk()->assertSee('data-open-modal="'.$modal.'"', false)->getContent();
            $this->assertMatchesRegularExpression('/id="'.$modal.'"\s+hidden/', $html, $url);
        }

        // Editing opens the modal by itself and closes back to the list.
        $html = $this->get('/locations?edit='.$wh->id)->assertSee('action="'.route('locations.destroy', $wh).'"', false)->getContent();
        $this->assertMatchesRegularExpression('/id="location-modal"\s+data-modal\s+data-close-href/', $html);
        $this->get('/users?edit='.$member->id)->assertSee('id="member-edit"', false)->assertSee(route('users.deactivate', $member), false);
        $this->get('/users?edit='.$owner->id)->assertDontSee('id="member-edit"', false); // not yourself

        // A validation error reopens the add form.
        $html = $this->from('/locations')->followingRedirects()->post('/locations', ['name' => ''])->getContent();
        $this->assertDoesNotMatchRegularExpression('/id="location-modal"\s+hidden/', $html);

        // Service center: coverage and hours in modals.
        $center = User::factory()->create();
        Holding::whereKey($center->holding_id)->update(['types' => ['service']]);
        $this->actingAs($center)->get('/coverage')->assertOk()->assertSee('data-open-modal="coverage-modal"', false)->assertSee('data-open-modal="profile-modal"', false);
    }
}

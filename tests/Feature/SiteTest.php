<?php

namespace Tests\Feature;

use App\Models\Article;
use App\Models\Category;
use App\Models\Company;
use App\Models\ContactMessage;
use App\Models\Holding;
use App\Models\Product;
use App\Models\Role;
use App\Models\User;
use App\Support\SiteSettings;
use App\Support\Tenant;
use Database\Seeders\DirectorySeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** The public site: home, Marketplace and Sellers for guests, articles, contacts and its super admin screens. */
class SiteTest extends TestCase
{
    use RefreshDatabase;

    private User $seller;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DirectorySeeder::class);
        $this->withSession(['locale' => 'en']);
        $this->seller = $this->company('POS Market');
    }

    private function company(string $name, array $holding = []): User
    {
        $h = Holding::create($holding + ['name' => $name, 'types' => ['retail', 'supplier'], 'status' => Holding::ACTIVE, 'sells' => Holding::ACTIVE, 'services' => null]);
        $user = User::factory()->create(['holding_id' => $h->id]);
        Tenant::asSystem(fn () => Company::create(['holding_id' => $h->id, 'user_id' => $user->id, 'name' => $name, 'tax_id' => '30000000'.random_int(1, 9),
            'phone' => '+998 71 200-00-00', 'email' => strtolower(str_replace(' ', '', $name)).'@example.test']));

        return $user;
    }

    /** A company lists a model on the Marketplace. */
    private function listed(User $owner, string $name): Product
    {
        $this->actingAs($owner)->post('/catalog', ['name' => $name, 'category_id' => Category::equipment()->whereNotNull('parent_id')->value('id'), 'on_market' => 1])->assertSessionHasNoErrors();
        auth()->logout();
        $this->flushSession()->withSession(['locale' => 'en']); // the owner's "saved" notice is not the guest's

        return Tenant::asSystem(fn () => Product::where('name', $name)->sole());
    }

    private function admin(): User
    {
        return User::factory()->create(['holding_id' => null, 'role_id' => Role::where('key', Role::SUPER_ADMIN)->value('id')]);
    }

    public function test_home_page_has_the_nav_bar_and_features_for_each_kind_of_client(): void
    {
        $this->listed($this->seller, 'Atol Sigma 10');

        $this->get('/')->assertOk()
            ->assertSee('Every device accounted for')
            ->assertSeeInOrder(['Features', 'Marketplace', 'Sellers', 'Open tenders', 'Articles', 'Contacts', 'Login', 'Register your company'])
            ->assertSee('Companies with equipment')->assertSee('Service providers')->assertSee('Bakeries and food production')
            ->assertSee('Atol Sigma 10')->assertSee('POS Market')
            ->assertSee(route('site.market'))->assertSee(route('site.sellers'))->assertSee(route('site.contacts'));

        // A signed-in user gets the way back to the work pages instead of Login.
        $this->actingAs($this->seller)->get('/')->assertOk()->assertSee('Go to dashboard')->assertDontSee('>Login<', false);
    }

    public function test_guests_browse_listed_items_and_sellers_without_contacts(): void
    {
        $item = $this->listed($this->seller, 'Atol Sigma 10');
        $this->actingAs($this->seller)->post('/catalog', ['name' => 'Internal model', 'category_id' => $item->category_id])->assertSessionHasNoErrors();
        auth()->logout();
        $hidden = $this->company('Quiet Trade', ['hidden' => true]);
        $this->listed($hidden, 'Hidden scanner');
        $waiting = $this->company('Not Yet', ['sells' => 'pending']);

        $this->get('/marketplace')->assertOk()->assertSee('Atol Sigma 10')->assertSee('POS Market')->assertSee('Register to ask for a quote')
            ->assertDontSee('Internal model')->assertDontSee('Hidden scanner')->assertDontSee('Quiet Trade')
            ->assertDontSee('200-00-00')->assertDontSee('@example.test');
        $this->get('/marketplace?q=sigma')->assertSee('Atol Sigma 10');
        $this->get('/marketplace?q=nothing')->assertDontSee('Atol Sigma 10')->assertSee('Nothing here yet.');

        $this->get('/sellers')->assertOk()->assertSee('POS Market')->assertSee('Items on the Marketplace: 1')
            ->assertDontSee('Quiet Trade')->assertDontSee('Not Yet')->assertDontSee('200-00-00')->assertDontSee('@example.test');
        $this->get('/sellers/'.$this->seller->holding_id)->assertOk()->assertSee('Approved seller')->assertSee('Atol Sigma 10')
            ->assertDontSee('Internal model')->assertDontSee('200-00-00')->assertDontSee('@example.test');
        $this->get('/sellers/'.$hidden->holding_id)->assertNotFound();
        $this->get('/sellers/'.$waiting->holding_id)->assertNotFound();

        // A signed-in buyer goes straight to a tender for that item.
        $this->actingAs($this->company('SavdoMart'))->get('/marketplace')->assertSee('Ask for a quote')->assertSee('market=p%3A'.$item->id, false);
    }

    public function test_only_published_articles_are_public_and_the_text_is_never_markup(): void
    {
        $admin = $this->admin();
        Storage::fake('public');

        $this->get('/admin/articles')->assertRedirect('/login');
        $this->actingAs($this->seller)->get('/admin/articles')->assertForbidden();
        $this->actingAs($this->seller)->post('/admin/articles', ['locale' => 'en', 'title' => 'X', 'body' => 'Y'])->assertForbidden();

        $this->actingAs($admin)->post('/admin/articles', [
            'locale' => 'en', 'title' => 'How to count a branch', 'summary' => 'Three steps.', 'published' => 0,
            'body' => "## Before you start\n\nPrint the labels.\n<script>alert(1)</script>\n\n- Scan the place\n- Scan the devices",
            'cover' => UploadedFile::fake()->image('cover.jpg', 800, 450),
        ])->assertSessionHasNoErrors();
        $article = Article::sole();
        $this->assertSame('how-to-count-a-branch', $article->slug);
        $this->assertFalse($article->isPublished());
        Storage::disk('public')->assertExists($article->cover);
        $this->actingAs($admin)->get('/admin/articles')->assertSee('How to count a branch')->assertSee('Draft');
        auth()->logout();

        // A draft is nowhere on the site.
        $this->get('/articles')->assertOk()->assertDontSee('How to count a branch');
        $this->get('/articles/how-to-count-a-branch')->assertNotFound();
        $this->get('/')->assertDontSee('How to count a branch');

        $this->actingAs($admin)->put("/admin/articles/{$article->id}", ['locale' => 'en', 'title' => 'How to count a branch', 'summary' => 'Three steps.',
            'body' => $article->body, 'published' => 1])->assertSessionHasNoErrors();
        auth()->logout();
        $this->get('/articles')->assertSee('How to count a branch')->assertSee('Three steps.');
        $this->get('/')->assertSee('How to count a branch');
        $this->get('/articles/how-to-count-a-branch')->assertOk()
            ->assertSee('<h2>Before you start</h2>', false)->assertSee('<li>Scan the devices</li>', false)
            ->assertDontSee('<script>alert(1)</script>', false)->assertSee('&lt;script&gt;', false);

        // An article shows to readers of its language (Kazakh and Tajik readers get the Russian ones); its link opens anywhere.
        $this->withSession(['locale' => 'ru'])->get('/articles')->assertDontSee('How to count a branch');
        $this->withSession(['locale' => 'ru'])->get('/articles/how-to-count-a-branch')->assertOk();
        $this->withSession(['locale' => 'en']);

        // A new title doesn't move a published article; SVG covers are refused; deleting removes the picture.
        $this->actingAs($admin)->put("/admin/articles/{$article->id}", ['locale' => 'en', 'title' => 'Counting a branch', 'body' => 'Text', 'published' => 1])->assertSessionHasNoErrors();
        $this->assertSame('how-to-count-a-branch', $article->fresh()->slug);
        $this->actingAs($admin)->put("/admin/articles/{$article->id}", ['locale' => 'en', 'title' => 'T', 'body' => 'B',
            'cover' => UploadedFile::fake()->createWithContent('x.svg', '<svg xmlns="http://www.w3.org/2000/svg"/>')])->assertSessionHasErrors('cover');
        $cover = $article->fresh()->cover;
        $this->actingAs($admin)->delete("/admin/articles/{$article->id}")->assertRedirect('/admin/articles');
        $this->assertSame(0, Article::count());
        Storage::disk('public')->assertMissing($cover);
    }

    public function test_contacts_page_shows_the_details_and_takes_messages(): void
    {
        $admin = $this->admin();

        $this->get('/contacts')->assertOk()->assertSee('Leave a message in the form')->assertSee('Send message');
        $this->actingAs($this->seller)->put('/admin/site', ['phone' => '+998 71 000-00-00'])->assertForbidden();
        $this->actingAs($admin)->put('/admin/site', ['telegram' => 'not a name!'])->assertSessionHasErrors('telegram');
        $this->actingAs($admin)->put('/admin/site', ['phone' => '+998 71 000-00-00', 'email' => 'hello@ventory.test', 'telegram' => '@ventory_uz',
            'address' => 'Tashkent, Amir Temur 1', 'hours' => 'Mon–Fri 9:00–18:00'])->assertSessionHasNoErrors();
        $this->assertSame('https://t.me/ventory_uz', SiteSettings::telegramUrl());
        auth()->logout();

        $this->get('/contacts')->assertSee('+998 71 000-00-00')->assertSee('hello@ventory.test')->assertSee('https://t.me/ventory_uz')
            ->assertSee('Tashkent, Amir Temur 1')->assertSee('Mon–Fri 9:00–18:00');
        $this->get('/')->assertSee('hello@ventory.test'); // the footer

        $this->post('/contacts', ['name' => '', 'phone' => 'abc', 'message' => ''])->assertSessionHasErrors(['name', 'phone', 'message']);
        $this->post('/contacts', ['name' => 'Aziz', 'phone' => '+998 90 123-45-67', 'message' => 'We have 40 branches. Call me.'])
            ->assertRedirect('/contacts')->assertSessionHas('status');
        // Whatever fills the field people don't see gets the same answer and nothing is saved.
        $this->post('/contacts', ['name' => 'Bot', 'phone' => '+998 90 000-00-00', 'message' => 'Buy now', 'website' => 'http://spam.test'])->assertRedirect('/contacts');
        $message = ContactMessage::sole();
        $this->assertSame(['Aziz', 'en', null], [$message->name, $message->locale, $message->handled_at]);

        $this->get('/admin/site')->assertRedirect('/login');
        $this->actingAs($this->seller)->get('/admin/site')->assertForbidden();
        $this->actingAs($this->seller)->post("/admin/site/messages/{$message->id}/handle")->assertForbidden();
        $this->actingAs($admin)->get('/admin/site')->assertOk()->assertSee('We have 40 branches. Call me.')->assertSee('+998 90 123-45-67')->assertSee('Mark as handled');
        $this->actingAs($admin)->get('/admin/articles')->assertOk()->assertSee('Public site')->assertSee('Contacts and messages');
        $this->actingAs($admin)->post("/admin/site/messages/{$message->id}/handle")->assertSessionHas('status');
        $this->assertNotNull($message->fresh()->handled_at);
        $this->assertSame($admin->id, $message->fresh()->handled_by);
        $this->actingAs($admin)->get('/admin/site')->assertSee('Handled')->assertDontSee('Mark as handled');
    }
}

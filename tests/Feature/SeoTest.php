<?php

namespace Tests\Feature;

use App\Models\Article;
use App\Models\Role;
use App\Models\User;
use App\Support\SiteSettings;
use Database\Seeders\DirectorySeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** What search engines and AI robots get from the public site, and the super admin's SEO settings. */
class SeoTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        User::factory()->create(); // makes the roles

        return User::factory()->create(['holding_id' => null, 'role_id' => Role::where('key', Role::SUPER_ADMIN)->value('id')]);
    }

    private function article(array $extra = []): Article
    {
        return Article::create($extra + ['user_id' => User::factory()->create()->id, 'locale' => 'en', 'title' => 'How to count stock', 'slug' => 'how-to-count-stock',
            'summary' => 'Scan every device.', 'body' => 'Text', 'published_at' => now()]);
    }

    public function test_public_pages_carry_the_tags_robots_read(): void
    {
        $this->seed(DirectorySeeder::class);
        $home = $this->withSession(['locale' => 'en'])->get('/')->assertOk();
        $home->assertSee('<title>Ventory · Equipment inventory for any business</title>', false)
            ->assertSee('<meta name="robots" content="index, follow, max-image-preview:large">', false)
            ->assertSee('<link rel="canonical" href="'.url('/').'?lang=en">', false)
            ->assertSee('<link rel="alternate" hreflang="ru" href="'.url('/').'?lang=ru">', false)
            ->assertSee('<link rel="alternate" hreflang="x-default" href="'.url('/').'">', false)
            ->assertSee('<meta property="og:title"', false)->assertSee('"@type":"Organization"', false);

        // A guest's link may carry the language, and it stays for the next page.
        $this->flushSession()->get('/marketplace?lang=ru')->assertOk()->assertSee('<html lang="ru">', false)->assertSee('Маркетплейс');
        $this->get('/sellers')->assertSee('<html lang="ru">', false);
        $this->get('/sellers?lang=xx')->assertSee('<html lang="ru">', false);

        // An article has one address and its own description and schema.
        $this->article();
        $this->get('/articles/how-to-count-stock')->assertOk()->assertSee('<meta name="description" content="Scan every device.">', false)
            ->assertSee('<link rel="canonical" href="'.url('/articles/how-to-count-stock').'">', false)
            ->assertDontSee('hreflang', false)->assertSee('"@type":"Article"', false)->assertSee('<meta property="og:type" content="article">', false);
    }

    public function test_robots_sitemap_and_llms_list_only_what_guests_may_see(): void
    {
        $this->seed(DirectorySeeder::class);
        $seller = User::factory()->create();
        $hidden = User::factory()->create();
        $hidden->holding->update(['hidden' => true]);
        $this->article();
        $this->article(['title' => 'Draft', 'slug' => 'draft', 'published_at' => null]);

        $robots = $this->get('/robots.txt')->assertOk()->assertHeader('Content-Type', 'text/plain; charset=UTF-8')->getContent();
        $this->assertStringContainsString("User-agent: *\nDisallow: /admin/", $robots);
        $this->assertStringContainsString('User-agent: GPTBot', $robots);
        $this->assertStringContainsString('User-agent: ClaudeBot', $robots);
        $this->assertStringNotContainsString("Disallow: /\n", $robots);
        $this->assertStringContainsString('Sitemap: '.url('/sitemap.xml'), $robots);

        $map = $this->get('/sitemap.xml')->assertOk()->getContent();
        $this->assertNotFalse(simplexml_load_string($map));
        foreach (['/marketplace', '/sellers', '/articles', '/contacts', '/open-tenders', '/articles/how-to-count-stock', '/sellers/'.$seller->holding_id] as $path) {
            $this->assertStringContainsString('<loc>'.url($path).'</loc>', $map);
        }
        $this->assertStringNotContainsString($hidden->holding_id, $map);
        $this->assertStringNotContainsString('draft', $map);
        $this->assertStringContainsString('hreflang="ru" href="'.url('/marketplace').'?lang=ru"', $map);

        $llms = $this->get('/llms.txt')->assertOk()->getContent();
        $this->assertStringStartsWith('# Ventory', trim($llms));
        $this->assertStringContainsString('[How to count stock]('.url('/articles/how-to-count-stock').') (en): Scan every device.', $llms);
        $this->assertStringNotContainsString('Draft', $llms);
        $this->assertStringNotContainsString('&#', $llms);
    }

    public function test_super_admin_sets_titles_and_closes_the_site_to_robots(): void
    {
        Storage::fake('public');
        $admin = $this->admin();
        $this->actingAs(User::factory()->create())->get('/admin/seo')->assertForbidden();
        $this->actingAs($admin)->withSession(['locale' => 'en'])->get('/admin/seo')->assertOk()->assertSee('SEO settings')->assertSee('llms.txt');

        $this->put('/admin/seo', ['seo_title_en' => 'Ventory: equipment under control', 'seo_description_en' => 'Our own words.', 'seo_index' => 1, 'seo_ai' => 0,
            'seo_google' => 'abcDEF123456_-x', 'image' => UploadedFile::fake()->image('share.png', 1200, 630)])->assertSessionHasNoErrors()->assertRedirect('/admin/seo');
        $image = SiteSettings::seo()['seo_image'];
        Storage::disk('public')->assertExists($image);
        // Saving SEO leaves the contact details alone, and the other way round.
        $this->put('/admin/site', ['phone' => '+998 71 200 00 00'])->assertSessionHasNoErrors();
        $this->assertSame('Our own words.', SiteSettings::seo()['seo_description_en']);

        auth()->logout();
        $this->flushSession()->get('/?lang=en')->assertSee('<title>Ventory: equipment under control</title>', false)
            ->assertSee('content="Our own words."', false)->assertSee('google-site-verification" content="abcDEF123456_-x"', false)
            ->assertSee('og:image', false)->assertSee('"telephone":"+998 71 200 00 00"', false);
        // AI robots are refused by name, search engines are not; the summary for AI is gone.
        $robots = $this->get('/robots.txt')->getContent();
        $this->assertStringContainsString("User-agent: YandexAdditional\nDisallow: /\n", $robots);
        $this->assertStringContainsString("User-agent: *\nDisallow: /admin/", $robots);
        $this->get('/llms.txt')->assertNotFound();
        $this->get('/sitemap.xml')->assertOk();

        // Nothing may be indexed: every page says so, robots.txt closes everything, no sitemap.
        $this->actingAs($admin)->put('/admin/seo', ['seo_index' => 0, 'seo_ai' => 1, 'remove_image' => 1])->assertSessionHasNoErrors();
        Storage::disk('public')->assertMissing($image);
        $this->put('/admin/seo', ['seo_google' => '<script>', 'image' => UploadedFile::fake()->create('x.svg', 4, 'image/svg+xml')])->assertSessionHasErrors(['seo_google', 'image']);
        auth()->logout();
        $this->flushSession()->get('/')->assertSee('<meta name="robots" content="noindex, nofollow">', false)->assertDontSee('og:image', false);
        $this->assertSame("User-agent: *\nDisallow: /\n", $this->get('/robots.txt')->getContent());
        $this->get('/sitemap.xml')->assertNotFound();
        $this->get('/llms.txt')->assertNotFound();
    }
}

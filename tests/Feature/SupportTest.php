<?php

namespace Tests\Feature;

use App\Jobs\SendSupportAlert;
use App\Models\Holding;
use App\Models\Role;
use App\Models\SupportRequest;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

/** Messages from company users to the super admin. */
class SupportTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private User $staff;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.telegram.bot_token' => null, 'services.telegram.admin_id' => null]);
        $this->owner = User::factory()->create(['name' => 'Owner One']);
        $this->staff = User::factory()->role(Role::VIEWER)->create(['holding_id' => $this->owner->holding_id, 'name' => 'Aziz']);
        $this->admin = User::factory()->superAdmin()->create();
        $this->withSession(['locale' => 'en']);
    }

    private function send(User $by, string $text = 'How do I print labels?'): SupportRequest
    {
        $this->actingAs($by)->from('/home')->post('/support', ['support_message' => $text, 'page' => '/labels'])->assertRedirect('/home')->assertSessionHasNoErrors();

        return SupportRequest::withoutGlobalScope('tenant')->latest('number')->first();
    }

    public function test_a_user_writes_and_the_super_admin_answers(): void
    {
        $this->actingAs($this->staff)->get('/home')->assertOk()->assertSee('data-open-modal="support-modal"', false);
        $doc = $this->send($this->staff);
        $this->assertSame(['SR-000001', 'new', '/labels'], [$doc->code(), $doc->status, $doc->page]);

        $this->actingAs($this->admin)->get('/admin/support')->assertOk()->assertSee('SR-000001')->assertSee('How do I print labels?')->assertSee('<span class="cnt">1</span>', false);
        $this->get("/admin/support/{$doc->id}")->assertOk()->assertSee('Aziz')->assertSee('/labels');
        $this->post("/admin/support/{$doc->id}/answer", ['body' => 'Open Labels.'])->assertRedirect("/admin/support/{$doc->id}");
        $this->assertSame('answered', $doc->fresh()->status);

        // The author sees a counter until the answer is opened.
        $this->actingAs($this->staff)->get('/support')->assertOk()->assertSee('Unread answer')->assertSee('<span class="cnt">1</span>', false);
        $this->get("/support/{$doc->id}")->assertOk()->assertSee('Open Labels.');
        $this->get('/support')->assertDontSee('Unread answer');

        // Closed, then written to again: it waits for the super admin once more.
        $this->actingAs($this->admin)->post("/admin/support/{$doc->id}/close")->assertRedirect('/admin/support');
        $this->assertSame('closed', $doc->fresh()->status);
        $this->actingAs($this->staff)->post("/support/{$doc->id}/reply", ['body' => 'Still stuck'])->assertRedirect("/support/{$doc->id}");
        $this->assertSame('new', $doc->fresh()->status);
        $this->assertSame([false, true, false], $doc->messages()->pluck('from_admin')->all());
    }

    public function test_who_sees_what(): void
    {
        $fromOwner = $this->send($this->owner, 'Owner question');
        $fromStaff = $this->send($this->staff, 'Staff question');

        $this->actingAs($this->owner)->get('/support')->assertSee('Owner question')->assertSee('Staff question');
        // The owner opening it does not mark the author's answer as read.
        $this->actingAs($this->admin)->post("/admin/support/{$fromStaff->id}/answer", ['body' => 'Yes']);
        $this->actingAs($this->owner)->get("/support/{$fromStaff->id}")->assertOk();
        $this->assertTrue($fromStaff->fresh()->isUnread());

        $this->actingAs($this->staff)->get('/support')->assertSee('Staff question')->assertDontSee('Owner question');
        $this->get("/support/{$fromOwner->id}")->assertNotFound();
        $this->post("/support/{$fromOwner->id}/reply", ['body' => 'x'])->assertNotFound();

        // Another company; numbers go on across companies.
        $other = User::factory()->create();
        $this->actingAs($other)->get("/support/{$fromOwner->id}")->assertNotFound();
        $this->post("/support/{$fromOwner->id}/reply", ['body' => 'x'])->assertNotFound();
        $this->get('/support')->assertDontSee('Owner question');
        $this->assertSame(3, $this->send($other)->number);

        // Each side only on its own pages.
        $this->get('/admin/support')->assertForbidden();
        $this->post("/admin/support/{$fromOwner->id}/answer", ['body' => 'x'])->assertNotFound();
        $this->actingAs($this->admin)->get('/support')->assertForbidden();
        $this->post('/support', ['support_message' => 'x'])->assertForbidden();
    }

    public function test_open_before_the_company_is_approved_and_empty_messages_are_refused(): void
    {
        $draft = User::factory()->create(['holding_id' => Holding::create(['name' => 'New Co', 'types' => ['retail'], 'status' => Holding::DRAFT])->id]);
        $this->actingAs($draft)->get('/support')->assertOk();
        $this->send($draft);

        $html = $this->from('/company')->followingRedirects()->post('/support', ['support_message' => ''])->assertOk()->getContent();
        $this->assertDoesNotMatchRegularExpression('/id="support-modal"\s+hidden/', $html);
        $this->assertSame(1, SupportRequest::withoutGlobalScope('tenant')->count());
    }

    public function test_telegram_alert(): void
    {
        Queue::fake();
        $this->send($this->staff);
        Queue::assertNothingPushed(); // not set up: only the counter

        config(['services.telegram.bot_token' => 'TOKEN', 'services.telegram.admin_id' => '42']);
        $doc = $this->send($this->staff, 'Printer is broken');
        Queue::assertPushed(SendSupportAlert::class, 1);

        Http::fake(['api.telegram.org/*' => Http::response(['ok' => true])]);
        (new SendSupportAlert($doc->messages()->value('id')))->handle();
        Http::assertSent(fn ($r) => str_ends_with($r->url(), '/sendMessage') && $r['chat_id'] === '42'
            && str_contains($r['text'], 'Printer is broken') && str_contains($r['text'], 'SR-000002') && str_contains($r['text'], 'Aziz'));

        // Answers of the super admin send nothing.
        $this->actingAs($this->admin)->post("/admin/support/{$doc->id}/answer", ['body' => 'Fixed']);
        Queue::assertPushed(SendSupportAlert::class, 1);
    }

    public function test_the_bot_token_stays_out_of_errors(): void
    {
        $doc = $this->send($this->staff);
        config(['services.telegram.bot_token' => 'TOKEN', 'services.telegram.admin_id' => '42']);
        Http::fake(fn () => throw new ConnectionException('cURL error for https://api.telegram.org/botTOKEN/sendMessage'));
        try {
            (new SendSupportAlert($doc->messages()->value('id')))->handle();
            $this->fail('The job must fail so that it is tried again.');
        } catch (\RuntimeException $e) {
            $this->assertStringNotContainsString('TOKEN', (string) $e);
        }
    }
}

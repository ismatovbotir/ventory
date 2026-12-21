<?php

namespace Tests\Feature;

use App\Jobs\SendSaleAlert;
use App\Models\Category;
use App\Models\Company;
use App\Models\Holding;
use App\Models\Product;
use App\Models\Role;
use App\Models\Sale;
use App\Models\User;
use App\Services\SaleService;
use App\Services\TelegramBot;
use App\Support\Tenant;
use Database\Seeders\DirectorySeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use RuntimeException;
use Tests\TestCase;

/** Connecting a user's Telegram, the webhook, and the message about a new incoming sale. */
class TelegramTest extends TestCase
{
    use RefreshDatabase;

    private User $seller;

    private User $client;

    private int $status = 200;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DirectorySeeder::class);
        $this->withSession(['locale' => 'en']);
        config(['services.telegram.bot_token' => 'TOKEN']);
        Http::preventStrayRequests();
        Http::fake(['*/getMe' => Http::response(['ok' => true, 'result' => ['username' => 'ventory_bot']]),
            '*' => fn () => Http::response(['ok' => $this->status === 200, 'result' => true, 'description' => 'x'], $this->status)]);
        $this->seller = $this->company('seller', '300000003', 'POS Market');
        $this->client = $this->company('retail', '300000001', 'SavdoMart');
    }

    private function company(string $type, string $inn, string $name): User
    {
        $holding = Holding::create(['name' => $name, 'types' => [$type], 'status' => Holding::ACTIVE]);
        $user = User::factory()->create(['holding_id' => $holding->id, 'locale' => 'en']);
        Tenant::asSystem(fn () => Company::create(['holding_id' => $holding->id, 'user_id' => $user->id, 'name' => $name, 'tax_id' => $inn]));

        return $user;
    }

    /** Presses Connect Telegram; returns the one-time code. */
    private function code(User $user): string
    {
        $url = $this->actingAs($user)->post('/telegram/connect')->assertRedirect()->headers->get('Location');
        $this->assertMatchesRegularExpression('~^https://t\.me/ventory_bot\?start=[A-Za-z0-9]{32}$~', $url);

        return explode('start=', $url)[1];
    }

    private function hook(string $text, int $chat = 555, string $type = 'private', ?string $secret = null)
    {
        return $this->withHeader('X-Telegram-Bot-Api-Secret-Token', $secret ?? app(TelegramBot::class)->secret())
            ->postJson('/api/telegram/webhook', ['message' => ['chat' => ['id' => $chat, 'type' => $type], 'text' => $text, 'from' => ['language_code' => 'en']]]);
    }

    private function sale(string $serial = 'S1'): Sale
    {
        $this->actingAs($this->seller);
        $model = Product::firstOrCreate(['name' => 'ATOL'], ['category_id' => Category::value('id')]);
        $sales = app(SaleService::class);

        return $sales->send($sales->save(null, ['buyer_inn' => '300000001', 'lines' => [['product_id' => $model->id, 'serial' => $serial, 'price' => 777]]], $this->seller), $this->seller);
    }

    private function replied(string $text, int $chat = 555): void
    {
        Http::assertSent(fn ($r) => str_ends_with($r->url(), '/sendMessage') && $r['chat_id'] === (string) $chat && str_contains($r['text'], $text));
    }

    public function test_connect_once_and_disconnect(): void
    {
        $this->actingAs($this->client)->get('/purchases')->assertOk()->assertSee('Connect Telegram');
        $code = $this->code($this->client);
        $this->hook('/start '.$code, 555, 'group')->assertOk(); // never a group
        $this->hook('/start '.str_repeat('x', 32))->assertOk();
        $this->assertNull($this->client->fresh()->telegram_chat_id);
        $this->hook('/start '.$code)->assertOk();
        $this->assertSame('555', $this->client->fresh()->telegram_chat_id);
        $this->replied('Telegram is connected');
        $this->actingAs($this->client->fresh())->get('/purchases')->assertSee('Telegram is connected')->assertDontSee('Connect Telegram');

        // The code is used up.
        $this->hook('/start '.$code, 666)->assertOk();
        $this->replied('no longer works', 666);
        $this->assertSame('555', $this->client->fresh()->telegram_chat_id);

        // The same chat linked to another user moves there.
        $this->hook('/start '.$this->code($this->seller));
        $this->assertSame([null, '555'], [$this->client->fresh()->telegram_chat_id, $this->seller->fresh()->telegram_chat_id]);
        $this->hook('/stop');
        $this->assertNull($this->seller->fresh()->telegram_chat_id);
        $this->client->forceFill(['telegram_chat_id' => '555'])->save();
        $this->actingAs($this->client)->post('/telegram/disconnect')->assertRedirect();
        $this->assertNull($this->client->fresh()->telegram_chat_id);
    }

    public function test_code_expires_and_webhook_needs_the_secret(): void
    {
        $code = $this->code($this->client);
        $this->hook('/start '.$code, secret: 'wrong')->assertForbidden();
        $this->postJson('/api/telegram/webhook', [])->assertForbidden();
        $this->travel(16)->minutes();
        $this->hook('/start '.$code)->assertOk();
        $this->assertNull($this->client->fresh()->telegram_chat_id);
        // A failing answer doesn't fail the webhook.
        $this->status = 500;
        $this->hook('hello')->assertOk();

        config(['services.telegram.bot_token' => null]);
        $this->hook('hello')->assertForbidden();
        $this->actingAs($this->client)->get('/purchases')->assertOk()->assertDontSee('Connect Telegram');
        $this->post('/telegram/connect')->assertNotFound();
    }

    public function test_who_gets_a_message_about_a_new_sale(): void
    {
        Queue::fake();
        $person = fn (string $role, string $chat, array $more = []) => tap(User::factory()->role($role)->create(['holding_id' => $this->client->holding_id]))->forceFill(['telegram_chat_id' => $chat] + $more)->save();
        $this->client->forceFill(['telegram_chat_id' => '1'])->save();
        $person(Role::WAREHOUSE, '2');
        $person(Role::VIEWER, '3');
        $person(Role::WAREHOUSE, '4', ['deactivated_at' => now()]);
        User::factory()->role(Role::WAREHOUSE)->create(['holding_id' => $this->client->holding_id]); // not connected
        $this->seller->forceFill(['telegram_chat_id' => '5'])->save();

        $this->sale();
        $chats = Queue::pushed(SendSaleAlert::class)->map(fn ($j) => User::find($j->userId)->telegram_chat_id)->sort()->values()->all();
        $this->assertSame(['1', '2'], $chats);

        config(['services.telegram.bot_token' => null]);
        $this->sale('S2');
        Queue::assertPushed(SendSaleAlert::class, 2);
    }

    public function test_the_message(): void
    {
        Queue::fake();
        $this->client->forceFill(['telegram_chat_id' => '1'])->save();
        $sale = $this->sale();
        $job = fn (int $version = 1) => (new SendSaleAlert($sale->id, $version, $this->client->id))->handle(app(TelegramBot::class));
        $job();
        $this->replied('New incoming sale SL-000001', 1);
        Http::assertSent(fn ($r) => str_contains($r['text'] ?? '', 'POS Market') && str_contains($r['text'], route('purchases.show', $sale)) && ! str_contains($r['text'], '777'));
        $sent = count(Http::recorded());

        $job(2); // another version
        app(SaleService::class)->withdraw($sale, $this->seller);
        $job();
        $this->assertCount($sent, Http::recorded());

        // An error is tried again; a blocked bot disconnects the user.
        app(SaleService::class)->send($sale, $this->seller);
        $this->status = 500;
        try {
            $job(2);
            $this->fail('The job must fail so that it is tried again.');
        } catch (RuntimeException $e) {
            $this->assertStringNotContainsString('TOKEN', (string) $e->getMessage());
        }
        $this->status = 403;
        $job(2);
        $this->assertNull($this->client->fresh()->telegram_chat_id);
    }

    public function test_webhook_command(): void
    {
        $this->artisan('telegram:webhook', ['url' => 'http://localhost'])->assertFailed();
        $this->artisan('telegram:webhook', ['url' => 'https://ventory.test/'])->assertSuccessful();
        Http::assertSent(fn ($r) => str_ends_with($r->url(), '/setWebhook') && $r['url'] === 'https://ventory.test/api/telegram/webhook' && $r['secret_token'] === app(TelegramBot::class)->secret());
    }
}

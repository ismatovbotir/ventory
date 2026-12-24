<?php

namespace Tests\Feature;

use App\Jobs\SendCompanyAlert;
use App\Models\Branch;
use App\Models\Category;
use App\Models\Company;
use App\Models\Consumable;
use App\Models\Holding;
use App\Models\MaintenancePerformer;
use App\Models\MaintenanceTemplate;
use App\Models\Product;
use App\Models\Region;
use App\Models\Role;
use App\Models\Sale;
use App\Models\ServiceAgreement;
use App\Models\ServiceLink;
use App\Models\Unit;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\CompanyAlerts;
use App\Services\ConsumableService;
use App\Services\SaleService;
use App\Services\StockService;
use App\Services\TelegramBot;
use App\Services\TicketService;
use App\Support\Tenant;
use Database\Seeders\DirectorySeeder;
use Database\Seeders\MaintenanceSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use RuntimeException;
use Tests\TestCase;

/** Connecting a user's Telegram and the team group, the webhook, and a company's messages (CompanyAlerts). */
class TelegramTest extends TestCase
{
    use RefreshDatabase;

    private User $seller;

    private User $client;

    private int $status = 200;

    private string $member = 'member';

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DirectorySeeder::class);
        $this->withSession(['locale' => 'en']);
        config(['services.telegram.bot_token' => 'TOKEN']);
        Http::preventStrayRequests();
        Http::fake(['*/getChatMember' => fn () => Http::response(['ok' => true, 'result' => ['status' => $this->member]]), '*/getMe' => Http::response(['ok' => true, 'result' => ['username' => 'ventory_bot']]),
            '*' => fn () => Http::response(['ok' => $this->status === 200, 'result' => true, 'description' => 'x'], $this->status)]);
        $this->seller = $this->company('supplier', '300000003', 'POS Market');
        $this->client = $this->company('retail', '300000001', 'SavdoMart');
    }

    private function company(string $type, string $inn, string $name): User
    {
        $holding = Holding::create(['name' => $name, 'types' => [$type], 'status' => Holding::ACTIVE, 'sells' => Holding::ACTIVE, 'services' => Holding::ACTIVE]);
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
        Tenant::asSystem(fn () => ServiceLink::firstOrCreate(['holding_id' => $this->client->holding_id, 'center_holding_id' => $this->seller->holding_id], ['status' => ServiceLink::ACTIVE, 'user_id' => $this->client->id]));
        $this->actingAs($this->seller);
        $model = Product::firstOrCreate(['name' => 'ATOL'], ['category_id' => Category::value('id')]);
        $sales = app(SaleService::class);

        return $sales->send($sales->save(null, ['buyer_id' => $this->client->holding_id, 'lines' => [['product_id' => $model->id, 'serial' => $serial, 'price' => 777]]], $this->seller), $this->seller);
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

    private function connect(User $user, string $chat): User
    {
        $user->forceFill(['telegram_chat_id' => $chat])->save();

        return $user;
    }

    /** @return string[] recipients of the queued messages of a type: chat ids, or "group" */
    private function queued(string $type): array
    {
        return Queue::pushed(SendCompanyAlert::class)->where('type', $type)->map(fn ($j) => User::find($j->to)?->telegram_chat_id ?? $j->to)->sort()->values()->all();
    }

    private function deliver(SendCompanyAlert $job): void
    {
        auth()->logout(); // the queue has no signed-in user
        $job->handle(app(TelegramBot::class), app(CompanyAlerts::class));
    }

    private function sentCount(): int
    {
        return Http::recorded(fn ($r) => str_ends_with($r->url(), '/sendMessage'))->count();
    }

    public function test_every_message_goes_to_the_owner_until_the_owner_chooses(): void
    {
        Queue::fake();
        $person = fn (string $role, string $chat, array $more = []) => tap(User::factory()->role($role)->create(['holding_id' => $this->client->holding_id]))->forceFill(['telegram_chat_id' => $chat] + $more)->save();
        $this->connect($this->client, '1');
        $person(Role::WAREHOUSE, '2');
        $person(Role::VIEWER, '3');
        $person(Role::WAREHOUSE, '4', ['deactivated_at' => now()]);
        User::factory()->role(Role::WAREHOUSE)->create(['holding_id' => $this->client->holding_id]); // not connected
        $this->connect($this->seller, '5');

        $this->sale();
        $this->assertSame(['1'], $this->queued('sale'));

        $this->client->holding->update(['telegram_group_id' => '-100500', 'telegram_alerts' => ['sale' => ['group', 'staff']]]);
        Queue::fake();
        $this->sale('S2');
        $this->assertSame(['2', 'group'], $this->queued('sale'));

        $this->client->holding->update(['telegram_alerts' => ['sale' => []]]); // nobody
        Queue::fake();
        $this->sale('S3');
        config(['services.telegram.bot_token' => null]);
        $this->client->holding->update(['telegram_alerts' => null]);
        $this->sale('S4');
        Queue::assertNothingPushed();
    }

    public function test_the_sale_message_and_the_answer(): void
    {
        Queue::fake();
        $this->connect($this->client, '1');
        $this->connect($this->seller, '5');
        $sale = $this->sale();
        $job = fn (string $state = '1:sent') => $this->deliver(new SendCompanyAlert('sale', $this->client->holding_id, $this->client->id, $sale->id, $state));
        $job();
        $this->replied('New incoming sale SL-000001', 1);
        Http::assertSent(fn ($r) => str_contains($r['text'] ?? '', 'POS Market') && str_contains($r['text'], route('purchases.show', $sale)) && ! str_contains($r['text'], '777') && ! str_contains($r['text'], 'S1'));
        $sent = $this->sentCount();

        $job('2:sent'); // another version
        app(SaleService::class)->reject($sale->fresh(), 1, 'Wrong model', $this->client);
        $job(); // already answered
        $this->assertSame($sent, $this->sentCount());

        // The seller hears the answer, without the reason's text.
        $this->assertSame(['5'], $this->queued('sale_answer'));
        $this->deliver(Queue::pushed(SendCompanyAlert::class)->firstWhere('type', 'sale_answer'));
        $this->replied('Sale rejected SL-000001', 5);
        Http::assertNotSent(fn ($r) => str_contains($r['text'] ?? '', 'Wrong model'));

        // An error is tried again; a blocked bot disconnects the user, and the group.
        $this->actingAs($this->seller);
        $fixed = app(SaleService::class)->save($sale->fresh(), ['buyer_id' => $this->client->holding_id, 'lines' => $sale->lines], $this->seller);
        app(SaleService::class)->send($fixed, $this->seller);
        $this->status = 500;
        try {
            $job('2:sent');
            $this->fail('The job must fail so that it is tried again.');
        } catch (RuntimeException $e) {
            $this->assertStringNotContainsString('TOKEN', $e->getMessage());
        }
        $this->status = 403;
        $job('2:sent');
        $this->assertNull($this->client->fresh()->telegram_chat_id);
        $this->client->holding->update(['telegram_group_id' => '-100500', 'telegram_alerts' => ['sale' => ['group']]]);
        $this->deliver(new SendCompanyAlert('sale', $this->client->holding_id, 'group', $sale->id, '2:sent'));
        $this->assertNull($this->client->holding->fresh()->telegram_group_id);
    }

    public function test_the_owner_sets_who_gets_what(): void
    {
        // One kind of company: every company may get every message type.
        $this->actingAs($this->client)->get('/company')->assertOk()->assertSee('Telegram messages')->assertSee('New tickets')->assertSee('Answers to your sales');
        $this->actingAs($this->seller)->get('/company')->assertOk()->assertSee('Answers to your sales')->assertSee('Low stock')->assertSee('New tickets');

        $this->put('/company/telegram', ['alerts' => ['low_stock' => ['group'], 'ticket' => ['owner']]])->assertRedirect();
        $this->assertSame(['maintenance' => [], 'agreement' => [], 'ticket' => ['owner'], 'service' => [], 'repair' => [], 'sale' => [], 'sale_answer' => [], 'low_stock' => ['group'], 'tender' => [], 'offer' => []], $this->seller->holding->fresh()->telegram_alerts);
        $this->put('/company/telegram', ['alerts' => ['low_stock' => ['everyone']]])->assertSessionHasErrors('alerts.low_stock.0');

        $admin = User::factory()->role(Role::ADMIN)->create(['holding_id' => $this->client->holding_id]);
        $this->actingAs($admin)->get('/company')->assertOk()->assertSee('Connect Telegram')->assertDontSee('Team group ID');
        $this->put('/company/telegram', [])->assertForbidden();
        $this->post('/company/telegram/group')->assertForbidden();

        // Without a bot the choice can still be saved, a new group can't.
        config(['services.telegram.bot_token' => null]);
        $this->actingAs($this->client)->get('/company')->assertOk()->assertSee('not set up on this server');
        $this->put('/company/telegram', ['alerts' => ['sale' => ['owner', 'staff']]])->assertSessionHasNoErrors();
        $this->put('/company/telegram', ['telegram_group_id' => '-100500'])->assertSessionHasErrors('telegram_group_id');
    }

    public function test_the_team_group(): void
    {
        // Typed: only a group the owner is in.
        $put = fn (string $id) => $this->actingAs($this->client->fresh())->put('/company/telegram', ['telegram_group_id' => $id]);
        $put('12345')->assertSessionHasErrors('telegram_group_id');
        $put('-100500')->assertSessionHasErrors('telegram_group_id'); // own Telegram not connected
        $this->connect($this->client, '1');
        $this->member = 'left';
        $put('-100500')->assertSessionHasErrors('telegram_group_id');
        $this->member = 'member';
        $put('-100500')->assertSessionHasNoErrors();
        $this->assertSame('-100500', $this->client->holding->fresh()->telegram_group_id);
        config(['services.telegram.media_chat_id' => '-100777']);
        $put('-100777')->assertSessionHasErrors('telegram_group_id'); // the platform's own group
        $put('')->assertSessionHasNoErrors();
        $this->assertNull($this->client->holding->fresh()->telegram_group_id);

        // Chosen in Telegram: a one-time code, only in a group.
        $url = $this->post('/company/telegram/group')->assertRedirect()->headers->get('Location');
        $this->assertStringStartsWith('https://t.me/ventory_bot?startgroup=', $url);
        $code = explode('startgroup=', $url)[1];
        $this->hook('/start '.$code, 555);
        $this->hook('/start@ventory_bot '.$code, -200, 'supergroup')->assertOk();
        $this->assertSame('-200', $this->client->holding->fresh()->telegram_group_id);
        $this->assertSame('1', $this->client->fresh()->telegram_chat_id);
        $this->replied('connected to SavdoMart', -200);
        $this->hook('/start@ventory_bot '.$code, -300, 'group'); // used up
        $this->hook('hello', -200, 'group');
        $this->assertSame('-200', $this->client->holding->fresh()->telegram_group_id);

        // Telegram turned the group into a supergroup.
        $this->withHeader('X-Telegram-Bot-Api-Secret-Token', app(TelegramBot::class)->secret())
            ->postJson('/api/telegram/webhook', ['message' => ['chat' => ['id' => -200, 'type' => 'group'], 'migrate_to_chat_id' => -1009]])->assertOk();
        $this->assertSame('-1009', $this->client->holding->fresh()->telegram_group_id);
    }

    public function test_low_stock_is_told_once_when_it_falls_below_the_minimum(): void
    {
        Queue::fake();
        $this->connect($this->client, '1');
        $this->actingAs($this->client);
        $region = Region::value('id');
        $wh = Warehouse::create(['name' => 'Main', 'region_id' => $region, 'is_central' => true]);
        $other = Warehouse::create(['name' => 'Second', 'region_id' => $region]);
        $branch = Branch::create(['name' => 'Chilonzor', 'region_id' => $region, 'warehouse_id' => $wh->id]);
        $item = Consumable::create(['name' => 'Ribbon', 'type' => 'ribbon', 'width_mm' => 50, 'length_m' => 300, 'unit_id' => Unit::value('id'), 'min_stock' => 5]);
        $service = app(ConsumableService::class);
        $service->receive($item, $wh, 8, $this->client);
        $service->transfer($item, $wh, $other, 4, $this->client);
        $service->issue($item, $wh, $branch, 3, $this->client); // 5 left: not below
        $this->assertSame([], $this->queued('low_stock'));
        $service->issue($item, $wh, $branch, 1, $this->client); // 4
        $service->issue($item, $other, $branch, 1, $this->client); // 3: already told
        $this->assertSame(['1'], $this->queued('low_stock'));

        $this->deliver(Queue::pushed(SendCompanyAlert::class)->sole());
        $this->replied('Low stock: Ribbon', 1);
    }

    public function test_daily_maintenance_reminder(): void
    {
        $this->seed(MaintenanceSeeder::class);
        $this->connect($this->client, '1');
        $tech = $this->connect(User::factory()->role(Role::TECHNICIAN)->create(['holding_id' => $this->client->holding_id, 'locale' => 'en']), '2');
        $center = $this->connect($this->company('supplier', '300000002', 'TexServis'), '3');
        $this->client->holding->update(['telegram_alerts' => ['maintenance' => ['owner', 'staff']]]);
        $this->actingAs($this->client);
        $region = Region::value('id');
        $wh = Warehouse::create(['name' => 'Main', 'region_id' => $region, 'is_central' => true]);
        $branch = Branch::create(['name' => 'Chilonzor', 'region_id' => $region, 'warehouse_id' => $wh->id]);
        $scale = Product::create(['name' => 'CAS', 'category_id' => Category::where('en', 'Scale')->value('id')]);
        $units = app(StockService::class)->receive($wh, $scale, ['W1', 'W2'], [], $this->client);
        app(StockService::class)->move($units, 'issue', ['branch_id' => $branch->id], $this->client);
        auth()->logout();

        $texts = fn () => Http::recorded(fn ($r) => str_ends_with($r->url(), '/sendMessage') && ! str_contains($r['text'], 'agreement'))->mapWithKeys(fn ($p) => [$p[0]['chat_id'] => $p[0]['text']])->all();
        $this->artisan('telegram:reminders')->assertSuccessful(); // just installed: nothing is due
        $this->assertSame([], $texts());

        $this->travel(6)->days(); // the weekly test is due tomorrow
        $this->artisan('telegram:reminders');
        $this->artisan('telegram:reminders'); // once a day
        $this->assertSame(2, $this->sentCount());
        $this->assertStringContainsString('Due today or tomorrow: 2', $texts()['1']);
        $this->assertStringContainsString('Due today or tomorrow: 2', $texts()['2']);

        // The center takes over: its owner is reminded, the chain's owner sees who is late, the chain's staff nothing.
        Tenant::asSystem(function () use ($center) {
            $client = ['holding_id' => $this->client->holding_id, 'user_id' => $this->client->id];
            $link = ServiceLink::create($client + ['center_holding_id' => $center->holding_id, 'status' => 'active']);
            $agreement = ServiceAgreement::create($client + ['service_link_id' => $link->id, 'center_holding_id' => $center->holding_id, 'number' => 'A-7', 'state' => 'accepted', 'accepted_at' => now(), 'starts_on' => today(), 'ends_on' => today()->addDays(11)]);
            $agreement->lines()->create(['product_id' => Product::where('holding_id', $this->client->holding_id)->whereHas('category', fn ($q) => $q->where('en', 'Scale'))->value('id'), 'model' => 'Scale', 'quantity' => 2, 'service' => 'maintenance',
                'maintenance_template_id' => MaintenanceTemplate::where('en', 'Scale: weekly check')->value('id'), 'offered' => true, 'price' => 1]);
            MaintenancePerformer::create($client + ['maintenance_template_id' => MaintenanceTemplate::where('en', 'Scale: weekly check')->value('id'), 'service_agreement_id' => $agreement->id]);
        });
        $this->client->holding->update(['telegram_alerts' => ['maintenance' => ['owner', 'staff'], 'agreement' => []]]); // only the center hears about the agreement
        $this->travel(4)->days();
        $before = $this->sentCount();
        $this->artisan('telegram:reminders');
        $this->assertSame($before + 3, $this->sentCount());
        $this->replied('Service agreement ends: № A-7', 3); // 7 days before the end
        $this->assertStringContainsString("Overdue: 2\n– TexServis: 2", $texts()['1']);
        $this->assertStringContainsString('Overdue: 2', $texts()['3']);
        $this->assertStringNotContainsString('–', $texts()['3']);
    }

    public function test_tickets_go_to_the_responsible_person_and_not_to_who_opened_them(): void
    {
        Queue::fake();
        $this->connect($this->client, '1');
        $keeper = $this->connect(User::factory()->role(Role::WAREHOUSE)->create(['holding_id' => $this->client->holding_id, 'locale' => 'en']), '2');
        $this->connect(User::factory()->role(Role::ADMIN)->create(['holding_id' => $this->client->holding_id]), '3');
        $this->client->holding->update(['telegram_alerts' => ['ticket' => ['owner', 'staff']]]);
        $this->actingAs($this->client);
        $region = Region::value('id');
        $wh = Warehouse::create(['name' => 'Main', 'region_id' => $region, 'is_central' => true, 'user_id' => $keeper->id]);
        $branch = Branch::create(['name' => 'Chilonzor', 'region_id' => $region, 'warehouse_id' => $wh->id]);
        $model = Product::create(['name' => 'ATOL', 'category_id' => Category::value('id')]);
        $ticket = app(TicketService::class)->open(['type' => 'equipment', 'branch_id' => $branch->id, 'product_id' => $model->id, 'quantity' => 1, 'description' => 'SECRET'], $this->client);
        $this->assertSame(['2'], $this->queued('ticket')); // the assignee; the owner opened it, the admin isn't responsible
        $this->deliver(Queue::pushed(SendCompanyAlert::class)->sole());
        $this->replied('New ticket '.$ticket->code(), 2);
        Http::assertNotSent(fn ($r) => str_contains($r['text'] ?? '', 'SECRET'));
    }

    public function test_webhook_command(): void
    {
        $this->artisan('telegram:webhook', ['url' => 'http://localhost'])->assertFailed();
        $this->artisan('telegram:webhook', ['url' => 'https://ventory.test/'])->assertSuccessful();
        Http::assertSent(fn ($r) => str_ends_with($r->url(), '/setWebhook') && $r['url'] === 'https://ventory.test/api/telegram/webhook' && $r['secret_token'] === app(TelegramBot::class)->secret());
    }
}

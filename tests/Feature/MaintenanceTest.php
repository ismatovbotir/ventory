<?php

namespace Tests\Feature;

use App\Models\Asset;
use App\Models\Branch;
use App\Models\Category;
use App\Models\CounterReading;
use App\Models\Employee;
use App\Models\MaintenanceReport;
use App\Models\MaintenanceTemplate;
use App\Models\Product;
use App\Models\Region;
use App\Models\Role;
use App\Models\TestTool;
use App\Models\ToolUnit;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\MaintenanceService;
use App\Services\StockService;
use App\Support\Tenant;
use Database\Seeders\DirectorySeeder;
use Database\Seeders\MaintenanceSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use LogicException;
use Tests\Concerns\HandsOver;
use Tests\TestCase;

class MaintenanceTest extends TestCase
{
    use HandsOver, RefreshDatabase;

    private User $owner;

    private Asset $scale;

    private Asset $printer;

    private Branch $branch;

    private MaintenanceTemplate $scaleCheck;

    private MaintenanceTemplate $headTest;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
        $this->seed([DirectorySeeder::class, MaintenanceSeeder::class]);
        $this->scaleCheck = MaintenanceTemplate::where('en', 'Scale: weekly check')->sole();
        $this->headTest = MaintenanceTemplate::where('en', 'Receipt printer: print head and cutter')->sole();

        $this->owner = User::factory()->create();
        $this->actingAs($this->owner)->withSession(['locale' => 'en']);
        $region = Region::value('id');
        $this->branch = Branch::create(['name' => 'Chilonzor', 'region_id' => $region]);
        $warehouse = Warehouse::create(['name' => 'Central', 'region_id' => $region]);

        $stock = app(StockService::class);
        $scaleModel = Product::create(['name' => 'CAS PR-15', 'category_id' => Category::where('en', 'Scale')->value('id')]);
        $printerModel = Product::create(['name' => 'ATOL 30F', 'category_id' => Category::where('en', 'Cash register')->value('id')]);
        $this->scale = $stock->receive($warehouse, $scaleModel, ['SC1'], [], $this->owner)->first();
        $this->printer = $stock->receive($warehouse, $printerModel, ['PR1'], [], $this->owner)->first();
        $stock->move(collect([$this->scale, $this->printer]), 'issue', ['branch_id' => $this->branch->id, 'installed_at' => today()->subDays(10)->toDateString()], $this->owner);
        $this->handTo(Employee::create(['name' => 'Dilnoza', 'holding_id' => $this->scale->holding_id]), $this->owner, $this->scale, $this->printer);
        $this->scale->refresh();
        $this->printer->refresh();
    }

    private function weights(): ToolUnit
    {
        return ToolUnit::create(['test_tool_id' => TestTool::where('en', 'Reference weight set (class M1)')->value('id'), 'serial' => 'GS-1', 'certificate_number' => 'C-1', 'valid_until' => today()->addMonths(3)]);
    }

    private function scaleAnswers(ToolUnit $tool, array $override = []): array
    {
        $steps = $this->scaleCheck->steps->keyBy('position');

        return array_replace_recursive([
            'steps' => [1 => 'yes', 2 => 'yes', 3 => '0', 4 => '1.001', 5 => '5', 6 => 'yes'],
            'tools' => [4 => $tool->id, 5 => $tool->id, 6 => $tool->id],
            'photos' => [7 => UploadedFile::fake()->image('label.jpg')],
        ], $override) + ['_steps' => $steps];
    }

    private function run_(Asset $asset, MaintenanceTemplate $t, array $data)
    {
        unset($data['_steps']);

        return $this->post(route('maintenance.store', [$asset, $t]), $data);
    }

    public function test_super_admin_manages_global_templates_and_test_tools(): void
    {
        $admin = User::factory()->superAdmin()->create();
        $this->actingAs($admin)->withSession(['locale' => 'en'])->get('/admin/maintenance')->assertOk()->assertSee('Scale: weekly check');
        $this->get('/admin/directories/tools')->assertOk()->assertSee('Reference weight set (class M1)');
        $this->get('/admin/maintenance/create')->assertOk();

        $base = [
            'uz' => 'Monitor', 'ru' => 'Монитор', 'en' => 'Monitor check', 'interval_days' => 90,
            'categories' => [Category::where('en', 'Monitor')->value('id')],
            'steps' => [['ru' => 'Нет битых пикселей', 'type' => 'check'], ['ru' => 'Яркость', 'type' => 'measure', 'unit' => 'cd/m²', 'min' => 300, 'max' => 200]],
        ];
        $this->post('/admin/maintenance', $base)->assertSessionHasErrors('steps.1.max');
        $this->post('/admin/maintenance', ['counter_every' => 10, 'counter_unit' => 'km'] + $base)->assertSessionHasErrors('counter_every');

        $base['steps'][1]['max'] = 500;
        $this->post('/admin/maintenance', $base)->assertRedirect('/admin/maintenance');
        $template = MaintenanceTemplate::where('en', 'Monitor check')->sole();
        $this->assertNull($template->holding_id);
        $this->assertSame(['Нет битых пикселей', 'Яркость'], $template->steps->pluck('ru')->all());

        // A new test tool kind with a calibration period.
        $this->post('/admin/directories/tools', ['uz' => 'Luksmetr', 'ru' => 'Люксметр', 'en' => 'Lux meter', 'calibration_months' => 24])->assertRedirect();
        $this->assertSame(24, TestTool::where('en', 'Lux meter')->value('calibration_months'));

        // Companies can't open the super admin pages.
        $this->actingAs($this->owner)->get('/admin/maintenance')->assertForbidden();
    }

    public function test_company_switches_off_or_copies_a_global_template_but_cannot_change_it(): void
    {
        $this->get('/maintenance/templates')->assertOk()->assertSee('Scale: weekly check');
        $service = app(MaintenanceService::class);
        $this->assertTrue($service->templatesFor($this->scale)->contains('id', $this->scaleCheck->id));

        $this->get("/maintenance/templates/{$this->scaleCheck->id}/edit")->assertForbidden();
        $this->expectsGlobalWriteToThrow();

        $this->post("/maintenance/templates/{$this->scaleCheck->id}/toggle")->assertRedirect();
        $this->assertFalse($service->templatesFor($this->scale)->contains('id', $this->scaleCheck->id));
        $this->post("/maintenance/templates/{$this->scaleCheck->id}/toggle");
        $this->assertTrue($service->templatesFor($this->scale)->contains('id', $this->scaleCheck->id));

        $this->post("/maintenance/templates/{$this->scaleCheck->id}/clone")->assertRedirect();
        $copy = MaintenanceTemplate::where('source_id', $this->scaleCheck->id)->sole();
        $this->assertSame($this->owner->holding_id, $copy->holding_id);
        $this->assertSame(7, $copy->steps()->count());
        $ids = $service->templatesFor($this->scale)->pluck('id');
        $this->assertTrue($ids->contains($copy->id));
        $this->assertFalse($ids->contains($this->scaleCheck->id));

        // Change the copy's tolerance: the global one stays as it was.
        $steps = $copy->steps->map(fn ($s) => $s->only(['uz', 'ru', 'en', 'type', 'unit', 'min', 'max', 'is_counter', 'test_tool_id']))->all();
        $steps[3]['max'] = 1.005;
        $this->put("/maintenance/templates/{$copy->id}", ['uz' => 'X', 'ru' => 'X', 'en' => 'Our scale check', 'interval_days' => 14, 'categories' => $copy->categories->pluck('id')->all(), 'steps' => $steps])->assertRedirect('/maintenance/templates');
        $this->assertSame(1.005, $copy->fresh()->steps[3]->max);
        $this->assertSame(1.002, $this->scaleCheck->fresh()->steps[3]->max);

        // Another company sees neither the copy nor the switch.
        $other = User::factory()->create();
        $this->actingAs($other)->get("/maintenance/templates/{$copy->id}/edit")->assertNotFound();
        $this->assertTrue($service->activeTemplates($other->holding_id)->contains('id', $this->scaleCheck->id));
    }

    private function expectsGlobalWriteToThrow(): void
    {
        try {
            $this->scaleCheck->update(['ru' => 'hack']);
            $this->fail('A company changed a global template.');
        } catch (LogicException) {
            $this->assertSame('Весы: еженедельная проверка', $this->scaleCheck->fresh()->ru);
        }
    }

    public function test_due_dates_from_install_date_and_last_test(): void
    {
        $service = app(MaintenanceService::class);
        $due = $service->due($this->scale, $this->scaleCheck);
        $this->assertSame(today()->subDays(3)->toDateString(), $due['due']->toDateString()); // installed 10 days ago + 7
        $this->assertSame('overdue', $due['status']);
        $this->get('/maintenance?tab=overdue')->assertOk()->assertSee('SC1');
        $this->get('/home')->assertSee('1 maintenance tests are overdue.');

        $this->run_($this->scale, $this->scaleCheck, $this->scaleAnswers($this->weights()))->assertRedirect();
        $due = $service->due($this->scale, $this->scaleCheck);
        $this->assertSame(today()->addDays(7)->toDateString(), $due['due']->toDateString());
        $this->assertSame('soon', $due['status']);

        $this->get('/maintenance?tab=overdue')->assertOk()->assertDontSee('>SC1<', false);
        $this->get('/maintenance?tab=soon')->assertOk()->assertSee('SC1');
        $this->get('/maintenance?tab=reports')->assertOk()->assertSee('SC1');
        $this->get('/home')->assertDontSee('maintenance tests are overdue');
    }

    public function test_counter_predicts_due_date_and_rejects_lower_readings(): void
    {
        $service = app(MaintenanceService::class);
        foreach ([[20, 10], [2, 19]] as [$daysAgo, $km]) {
            (new CounterReading)->forceFill(['holding_id' => $this->owner->holding_id, 'asset_id' => $this->printer->id, 'value' => $km, 'user_id' => $this->owner->id, 'created_at' => now()->subDays($daysAgo)])->save();
        }

        $c = $service->due($this->printer, $this->headTest)['counter'];
        $this->assertEquals(19, $c['since']);
        $this->assertEquals(6, $c['remaining']);
        $this->assertEquals(0.5, $c['rate']); // 9 km in 18 days
        $this->assertSame(today()->addDays(12)->toDateString(), $c['due']->toDateString());

        $this->post(route('maintenance.reading', $this->printer), ['value' => 15])->assertSessionHasErrors('value');
        $this->post(route('maintenance.reading', $this->printer), ['value' => 46])->assertSessionHasNoErrors();
        $c = $service->due($this->printer, $this->headTest)['counter'];
        $this->assertTrue($c['worn']); // 46 of 50 km
        $this->assertSame('overdue', $service->due($this->printer, $this->headTest)['status']);

        // New head: counting starts again.
        $this->post(route('maintenance.reading', $this->printer), ['value' => 0, 'is_reset' => 1])->assertSessionHasNoErrors();
        $c = $service->due($this->printer, $this->headTest)['counter'];
        $this->assertEquals(0, $c['since']);
        $this->assertFalse($c['worn']);

        $this->get('/stock/'.$this->printer->id)->assertOk()->assertSee('Receipt printer: print head and cutter')->assertSee('Enter reading');
    }

    public function test_running_a_test_evaluates_steps_and_keeps_an_immutable_snapshot(): void
    {
        $tool = $this->weights();
        $this->get(route('maintenance.create', [$this->scale, $this->scaleCheck]))->assertOk()->assertSee('GS-1');

        // Missing answers, missing tool and photo.
        $this->post(route('maintenance.store', [$this->scale, $this->scaleCheck]), ['steps' => [1 => 'yes']])
            ->assertSessionHasErrors(['steps.2', 'steps.3', 'tools.4', 'photos.7']);
        $this->assertSame(0, MaintenanceReport::count());

        // 1 kg reads 1.010: out of tolerance, so the test fails.
        $this->run_($this->scale, $this->scaleCheck, $this->scaleAnswers($tool, ['steps' => [4 => '1.010']]))->assertRedirect();
        $report = MaintenanceReport::sole();
        $this->assertFalse($report->passed);
        $this->assertFalse($report->results[3]->passed);
        $this->assertTrue($report->results[0]->passed);
        $this->assertNull($report->results[6]->passed); // photo
        $this->assertStringStartsWith('local:', $report->results[6]->photo_id); // no bot token in tests: local fallback
        $this->get(route('maintenance.photo', $report->results[6]))->assertOk()->assertHeader('Content-Type', 'image/jpeg');
        $this->assertSame('Dilnoza', $report->branch_responsible);
        $this->get(route('maintenance.report', $report))->assertOk()->assertSee('Reference weight 1 kg')->assertSee('C-1');

        // Later template changes don't touch the report.
        MaintenanceTemplate::withoutGlobalScope('tenant')->whereKey($this->scaleCheck->id)->first();
        $this->scaleCheck->steps()->where('position', 4)->update(['en' => 'Changed']);
        $this->assertSame('Reference weight 1 kg', $report->fresh()->results[3]->title['en']);
        $this->assertSame('Reference weight 1 kg', $report->fresh()->template['steps'][3]['en']);

        $this->expectException(LogicException::class);
        $report->update(['passed' => true]);
    }

    public function test_counter_step_saves_a_reading(): void
    {
        $answers = ['steps' => [1 => 'yes', 2 => 'yes', 3 => '12.5', 4 => 'yes', 5 => 'no']];
        $this->post(route('maintenance.store', [$this->printer, $this->headTest]), $answers)->assertSessionHasErrors('photos.6');
        $answers['photos'] = [6 => UploadedFile::fake()->image('print.jpg')];
        $this->post(route('maintenance.store', [$this->printer, $this->headTest]), $answers)->assertRedirect();
        $report = MaintenanceReport::sole();
        $this->assertFalse($report->passed);
        $this->assertSame(12.5, $report->counter_value);
        $this->assertSame(12.5, CounterReading::sole()->value);

        $answers['steps'][3] = '5';
        $this->post(route('maintenance.store', [$this->printer, $this->headTest]), $answers)->assertSessionHasErrors('steps.3');
    }

    public function test_expired_or_wrong_instrument_cannot_be_used(): void
    {
        $tool = $this->weights();
        $tool->update(['valid_until' => today()->subDay()]);
        $this->run_($this->scale, $this->scaleCheck, $this->scaleAnswers($tool))->assertSessionHasErrors('tools.4');

        $card = ToolUnit::create(['test_tool_id' => TestTool::where('en', 'Barcode test card')->value('id'), 'serial' => 'TC-1']);
        $this->assertTrue($card->isApproved()); // no calibration needed
        $this->run_($this->scale, $this->scaleCheck, $this->scaleAnswers($tool, ['tools' => [4 => $card->id]]))->assertSessionHasErrors('tools.4');

        // Another company's instrument is not found.
        $foreign = Tenant::asSystem(fn () => ToolUnit::create(['holding_id' => User::factory()->create()->holding_id, 'test_tool_id' => $tool->test_tool_id, 'serial' => 'X', 'certificate_number' => 'C', 'valid_until' => today()->addMonth()]));
        $this->run_($this->scale, $this->scaleCheck, $this->scaleAnswers($tool, ['tools' => [4 => $foreign->id]]))->assertSessionHasErrors('tools.4');
        $this->assertSame(0, MaintenanceReport::count());
    }

    public function test_company_registers_instruments_with_certificates(): void
    {
        $weights = TestTool::where('en', 'Reference weight set (class M1)')->value('id');
        $this->get('/maintenance/tools')->assertOk();

        $this->post('/maintenance/tools', ['test_tool_id' => $weights, 'serial' => 'GS-9'])->assertSessionHasErrors(['certificate_number', 'valid_until']);
        $this->post('/maintenance/tools', ['test_tool_id' => $weights, 'serial' => 'GS-9', 'certificate_number' => 'C', 'valid_until' => today()->addMonths(18)->toDateString()])->assertSessionHasErrors('valid_until');
        $this->post('/maintenance/tools', [
            'test_tool_id' => $weights, 'serial' => 'GS-9', 'certificate_number' => 'C-77', 'valid_until' => today()->addMonths(11)->toDateString(),
            'certificate' => UploadedFile::fake()->create('cert.pdf', 100, 'application/pdf'),
        ])->assertSessionHasNoErrors();
        $unit = ToolUnit::where('serial', 'GS-9')->sole();
        $this->assertTrue($unit->isApproved());
        Storage::disk('public')->assertExists($unit->certificate);
        $this->get('/maintenance/tools')->assertSee('C-77');
    }

    public function test_who_may_run_tests(): void
    {
        $viewer = User::factory()->role(Role::VIEWER)->create(['holding_id' => $this->owner->holding_id]);
        $this->actingAs($viewer)->withSession(['locale' => 'en'])->get(route('maintenance.create', [$this->scale, $this->scaleCheck]))->assertForbidden();
        $this->get('/maintenance')->assertOk();

        $other = Branch::create(['name' => 'Other', 'region_id' => Region::value('id'), 'holding_id' => $this->owner->holding_id]);
        $staff = User::factory()->role(Role::BRANCH)->create(['holding_id' => $this->owner->holding_id]);
        $staff->branches()->attach($other);
        $this->actingAs($staff)->get(route('maintenance.create', [$this->scale, $this->scaleCheck]))->assertNotFound();
        $this->post(route('maintenance.reading', $this->printer), ['value' => 5])->assertNotFound();

        $tech = User::factory()->role(Role::TECHNICIAN)->create(['holding_id' => $this->owner->holding_id]);
        $this->actingAs($tech)->get(route('maintenance.create', [$this->scale, $this->scaleCheck]))->assertOk();
        $this->post('/maintenance/templates/'.$this->scaleCheck->id.'/toggle')->assertForbidden();

        // A template that does not apply to the device.
        $this->get(route('maintenance.create', [$this->scale, $this->headTest]))->assertNotFound();
    }

    public function test_test_print_photo_goes_to_the_telegram_group_and_only_its_id_is_saved(): void
    {
        config(['services.telegram.bot_token' => 'TEST-TOKEN', 'services.telegram.media_chat_id' => '-100555']);
        Http::fake([
            'api.telegram.org/botTEST-TOKEN/sendPhoto' => Http::response(['ok' => true, 'result' => ['photo' => [['file_id' => 'small'], ['file_id' => 'AgACAgIAAx-big']]]]),
            'api.telegram.org/botTEST-TOKEN/getFile*' => Http::response(['ok' => true, 'result' => ['file_path' => 'photos/file_1.jpg']]),
            'api.telegram.org/file/botTEST-TOKEN/photos/file_1.jpg' => Http::response('JPEGDATA', 200, ['Content-Type' => 'image/jpeg']),
        ]);

        // The instruction is shown with the step.
        $this->get(route('maintenance.create', [$this->printer, $this->headTest]))->assertOk()->assertSee('hold FEED and turn it on');

        $answers = ['steps' => [1 => 'yes', 2 => 'yes', 3 => '3', 4 => 'yes', 5 => 'yes'], 'photos' => [6 => UploadedFile::fake()->image('print.jpg')]];
        $this->post(route('maintenance.store', [$this->printer, $this->headTest]), $answers)->assertRedirect();

        $result = MaintenanceReport::sole()->results->firstWhere('type', 'photo');
        $this->assertSame('AgACAgIAAx-big', $result->photo_id);
        $this->assertSame([], Storage::disk('public')->allFiles()); // nothing kept on our disk
        Http::assertSent(fn ($r) => str_contains($r->url(), 'sendPhoto') && str_contains($r->body(), '-100555') && str_contains($r->body(), 'PR1'));

        // Shown through the app; the token never reaches the page.
        $this->get(route('maintenance.photo', $result))->assertOk()->assertSee('JPEGDATA');
        $this->get(route('maintenance.report', MaintenanceReport::sole()))->assertDontSee('TEST-TOKEN');

        // Another company can't open it.
        $this->actingAs(User::factory()->create())->get(route('maintenance.photo', $result))->assertNotFound();
    }

    public function test_failed_telegram_upload_saves_nothing(): void
    {
        config(['services.telegram.bot_token' => 'TEST-TOKEN', 'services.telegram.media_chat_id' => '-100555']);
        Http::fake(['api.telegram.org/*' => Http::response(['ok' => false, 'description' => 'chat not found'], 400)]);

        $answers = ['steps' => [1 => 'yes', 2 => 'yes', 3 => '3', 4 => 'yes', 5 => 'yes'], 'photos' => [6 => UploadedFile::fake()->image('print.jpg')]];
        $this->post(route('maintenance.store', [$this->printer, $this->headTest]), $answers)->assertSessionHasErrors('photos');
        $this->assertSame(0, MaintenanceReport::count());
        $this->assertSame(0, CounterReading::count());
    }
}

<?php

use App\Models\Holding;
use App\Models\ServiceAgreement;
use App\Services\CompanyAlerts;
use App\Services\TelegramBot;
use App\Support\Icons;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Writes every inventory icon to public/icons/inventory/{name}.svg.
Artisan::command('icons:export', function () {
    $dir = public_path('icons/inventory');
    File::ensureDirectoryExists($dir);

    foreach (array_keys(Icons::all()) as $name) {
        File::put("{$dir}/{$name}.svg", Icons::svg($name)."\n");
    }

    $this->info(count(Icons::all())." icons written to {$dir}");
})->purpose('Export the inventory icon set as SVG files');

// Tells Telegram where to send messages to the bot. Run once per server, and again after changing the token or APP_KEY.
Artisan::command('telegram:webhook {url? : public https address of the app, default APP_URL}', function (TelegramBot $bot) {
    $url = rtrim($this->argument('url') ?? config('app.url'), '/').route('telegram.webhook', [], false);
    if (! TelegramBot::configured() || ! str_starts_with($url, 'https://')) {
        $this->error('Needs TELEGRAM_BOT_TOKEN and a public https address.');

        return 1;
    }
    $bot->setWebhook($url);
    $this->info("Telegram sends messages to {$url}");
})->purpose('Register the Telegram bot webhook');

// Overdue maintenance tests, those due today or tomorrow, and agreements that end soon, once a day per company (nothing due = no message).
Artisan::command('telegram:reminders', function () {
    Holding::where('status', Holding::ACTIVE)->each(function (Holding $holding) {
        if (TelegramBot::configured() && Cache::add('telegram-reminders:'.$holding->id.':'.today()->toDateString(), true, now()->addDay())) {
            CompanyAlerts::send('maintenance', $holding->id);
            // Service agreements: 30 days and 7 days before the end, and on the last day.
            foreach ([30, 7, 0] as $days) {
                ServiceAgreement::where('state', ServiceAgreement::ACCEPTED)->whereDate('ends_on', today()->addDays($days))->where(fn ($q) => $q->where('holding_id', $holding->id)->orWhere('center_holding_id', $holding->id))
                    ->each(fn (ServiceAgreement $a) => CompanyAlerts::send('agreement', $holding->id, $a, $a->ends_on->toDateString()));
            }
        }
    });
})->purpose('Send the daily maintenance reminders to Telegram');

// The server needs cron: * * * * * php artisan schedule:run
Schedule::command('telegram:reminders')->dailyAt('09:00');

<?php

use App\Services\TelegramBot;
use App\Support\Icons;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;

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

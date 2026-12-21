<?php

namespace App\Services;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/** Our Telegram bot's API (TELEGRAM_BOT_TOKEN). Its address holds the token, so no address ever reaches an exception or a log. */
class TelegramBot
{
    public static function configured(): bool
    {
        return filled(config('services.telegram.bot_token'));
    }

    /** @throws RuntimeException with Telegram's status as its code (403: the person blocked the bot) */
    public function send(string $chatId, string $text): void
    {
        $this->call('sendMessage', ['chat_id' => $chatId, 'text' => $text]);
    }

    /** The bot's name, for t.me links. */
    public function username(): string
    {
        return Cache::remember('telegram-bot-name:'.substr($this->secret(), 0, 16), now()->addDay(), fn () => $this->call('getMe')['username']);
    }

    /** Is this person in the group? False too when the bot is not in it. */
    public function isMember(string $groupId, string $userId): bool
    {
        try {
            $member = $this->call('getChatMember', ['chat_id' => $groupId, 'user_id' => $userId]);
        } catch (RuntimeException $e) {
            if (in_array($e->getCode(), [400, 403], true)) {
                return false;
            }
            throw $e;
        }

        return in_array($member['status'] ?? null, ['creator', 'administrator', 'member'], true) || ($member['is_member'] ?? false);
    }

    public function setWebhook(string $url): void
    {
        $this->call('setWebhook', ['url' => $url, 'secret_token' => $this->secret(), 'allowed_updates' => ['message']]);
    }

    /** Telegram repeats it in every webhook request; made from the token and the app key, so there is nothing more to configure. */
    public function secret(): string
    {
        return hash_hmac('sha256', 'telegram-webhook|'.config('services.telegram.bot_token'), (string) config('app.key'));
    }

    private function call(string $method, array $data = []): mixed
    {
        try {
            $response = Http::timeout(15)->post('https://api.telegram.org/bot'.config('services.telegram.bot_token').'/'.$method, $data);
        } catch (ConnectionException) {
            throw new RuntimeException("Telegram {$method} failed: no connection.");
        }
        if (! $response->successful()) {
            throw new RuntimeException("Telegram {$method} failed: ".$response->status().' '.$response->json('description'), $response->status());
        }

        return $response->json('result');
    }
}

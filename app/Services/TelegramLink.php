<?php

namespace App\Services;

use App\Http\Middleware\SetLocale;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Links a user to their chat with our bot: Ventory opens t.me/<bot>?start=<one-time code>, the person presses
 * Start, and Telegram sends us the code with the chat id. Only private chats, so nothing is written to a group.
 */
class TelegramLink
{
    public const MINUTES = 15;

    public function __construct(private TelegramBot $bot) {}

    /** The address that opens the bot. The code works once, for 15 minutes. */
    public function url(User $user): string
    {
        $name = $this->bot->username();
        $code = Str::random(32);
        Cache::put($this->key($code), $user->id, now()->addMinutes(self::MINUTES));

        return "https://t.me/{$name}?start={$code}";
    }

    public function disconnect(User $user): void
    {
        $user->forceFill(['telegram_chat_id' => null])->save();
        Log::info('Telegram disconnected', ['user' => $user->id]);
    }

    /** One message to the bot: /start <code>, /stop, or anything else (answered with help). */
    public function handle(array $message): void
    {
        $chat = $message['chat'] ?? [];
        if (($chat['type'] ?? null) !== 'private' || ! isset($chat['id'])) {
            return;
        }
        $chatId = (string) $chat['id'];
        $text = trim(is_string($message['text'] ?? null) ? $message['text'] : '');
        $linked = User::where('telegram_chat_id', $chatId)->first();
        $asked = $message['from']['language_code'] ?? null;
        $locale = $linked?->locale ?? (in_array($asked, SetLocale::LOCALES, true) ? $asked : 'uz');

        if (preg_match('~^/start ([A-Za-z0-9]{32})$~', $text, $m)) {
            $user = User::active()->find(Cache::pull($this->key($m[1])));
            if (! $user) {
                $this->reply($chatId, __('This link no longer works. Press Connect Telegram in Ventory again.', [], $locale));

                return;
            }
            // One chat belongs to one user: linking it again moves it.
            DB::transaction(function () use ($user, $chatId) {
                User::where('telegram_chat_id', $chatId)->whereKeyNot($user->id)->update(['telegram_chat_id' => null]);
                $user->forceFill(['telegram_chat_id' => $chatId])->save();
            });
            Log::info('Telegram connected', ['user' => $user->id]);
            $this->reply($chatId, __(':name, Telegram is connected. You will get a message about every new incoming sale. To stop, send /stop.', ['name' => $user->name], $user->locale ?? 'uz'));
        } elseif ($text === '/stop' && $linked) {
            $this->disconnect($linked);
            $this->reply($chatId, __('Disconnected. You will get no more messages.', [], $locale));
        } else {
            $this->reply($chatId, $linked ? __('Telegram is connected. To stop, send /stop.', [], $locale)
                : __('To connect, open Incoming sales in Ventory and press Connect Telegram.', [], $locale));
        }
    }

    /** A failed answer must not fail the webhook: Telegram would send the same message again and again. */
    private function reply(string $chatId, string $text): void
    {
        try {
            $this->bot->send($chatId, $text);
        } catch (RuntimeException $e) {
            report($e);
        }
    }

    private function key(string $code): string
    {
        return 'telegram-link:'.hash('sha256', $code);
    }
}

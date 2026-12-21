<?php

namespace App\Services;

use App\Http\Middleware\SetLocale;
use App\Models\Holding;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;

/**
 * Links a user to their chat with our bot: Ventory opens t.me/<bot>?start=<one-time code>, the person presses
 * Start, and Telegram sends us the code with the chat id. Only private chats.
 *
 * A company's team group works the same way (?startgroup=<code>, made by the owner), or the owner types its ID:
 * then the owner must be a member of that group, so nobody can send messages to a stranger's group.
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

    /** The address that adds the bot to a group the owner chooses. */
    public function groupUrl(User $owner): string
    {
        $name = $this->bot->username();
        $code = Str::random(32);
        Cache::put($this->key('group:'.$code), $owner->id, now()->addMinutes(self::MINUTES));

        return "https://t.me/{$name}?startgroup={$code}";
    }

    /** A typed group ID: the bot and the owner must both be in that group. */
    public function assertGroup(string $groupId, User $owner): void
    {
        $fail = fn (string $why) => throw ValidationException::withMessages(['telegram_group_id' => $why]);
        if (! TelegramBot::configured()) {
            $fail(__('The Telegram bot is not set up on this server yet.'));
        }
        if (! $owner->telegram_chat_id) {
            $fail(__('Connect your own Telegram first: we check that you are in this group.'));
        }
        try {
            // A private chat's id is the person's Telegram id.
            $ok = $groupId !== (string) config('services.telegram.media_chat_id') && $this->bot->isMember($groupId, $owner->telegram_chat_id);
        } catch (RuntimeException $e) {
            report($e);
            $fail(__('Telegram does not answer. Try again later.'));
        }
        if (! $ok) {
            $fail(__('The bot does not see you in this group. Add the bot to the group, check the ID and try again.'));
        }
    }

    private function handleGroup(string $groupId, array $message): void
    {
        // A group that became a supergroup gets a new id.
        if (isset($message['migrate_to_chat_id'])) {
            Holding::where('telegram_group_id', $groupId)->update(['telegram_group_id' => (string) $message['migrate_to_chat_id']]);

            return;
        }
        if (! preg_match('~^/start(?:@\w+)? ([A-Za-z0-9]{32})$~', trim(is_string($message['text'] ?? null) ? $message['text'] : ''), $m)) {
            return;
        }
        $owner = User::active()->find(Cache::pull($this->key('group:'.$m[1])));
        if (! $owner?->isOwner() || ! $owner->holding?->isActive() || $groupId === (string) config('services.telegram.media_chat_id')) {
            return;
        }
        $owner->holding->update(['telegram_group_id' => $groupId]);
        Log::info('Telegram group connected', ['holding' => $owner->holding_id, 'user' => $owner->id]);
        $this->reply($groupId, __('This group is connected to :company in Ventory. The owner chooses its messages on Company profile.', ['company' => $owner->holding->name], $owner->locale ?? 'uz'));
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
        if (isset($chat['id']) && in_array($chat['type'] ?? null, ['group', 'supergroup'], true)) {
            $this->handleGroup((string) $chat['id'], $message);

            return;
        }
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
            $this->reply($chatId, __(':name, Telegram is connected. You will get the messages your company chose for you. To stop, send /stop.', ['name' => $user->name], $user->locale ?? 'uz'));
        } elseif ($text === '/stop' && $linked) {
            $this->disconnect($linked);
            $this->reply($chatId, __('Disconnected. You will get no more messages.', [], $locale));
        } else {
            $this->reply($chatId, $linked ? __('Telegram is connected. To stop, send /stop.', [], $locale)
                : __('To connect, open Company profile in Ventory and press Connect Telegram.', [], $locale));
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

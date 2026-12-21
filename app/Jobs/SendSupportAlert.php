<?php

namespace App\Jobs;

use App\Models\Role;
use App\Models\SupportMessage;
use App\Models\User;
use App\Services\TelegramBot;
use App\Support\Tenant;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/** Tells the super admin in Telegram about a new support message (TELEGRAM_BOT_TOKEN, TELEGRAM_ADMIN_ID). */
class SendSupportAlert implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $backoff = 60;

    public function __construct(public string $messageId) {}

    public static function configured(): bool
    {
        return filled(config('services.telegram.bot_token')) && filled(config('services.telegram.admin_id'));
    }

    public function handle(): void
    {
        if (! self::configured()) {
            return;
        }
        $text = Tenant::asSystem(function () {
            $message = SupportMessage::with(['user', 'request.holding.company'])->find($this->messageId);
            if (! $message) {
                return null;
            }
            $request = $message->request;
            $locale = User::whereHas('role', fn ($q) => $q->where('key', Role::SUPER_ADMIN))->value('locale') ?? 'uz';

            return implode("\n", [
                __('Support request', [], $locale).' '.$request->code(),
                ($request->holding->company->name ?? $request->holding->name).' · '.$message->user->name,
                '', mb_substr($message->body, 0, 1000), '',
                route('admin.support.show', $request),
            ]);
        });
        if ($text === null) {
            return;
        }

        app(TelegramBot::class)->send((string) config('services.telegram.admin_id'), $text);
    }
}

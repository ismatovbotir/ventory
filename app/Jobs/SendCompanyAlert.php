<?php

namespace App\Jobs;

use App\Models\Holding;
use App\Models\ServiceRequest;
use App\Models\Ticket;
use App\Models\User;
use App\Services\CompanyAlerts;
use App\Services\TelegramBot;
use App\Support\Tenant;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use RuntimeException;

/** One Telegram message of a company to one recipient: a user, or the team group. See App\Services\CompanyAlerts. */
class SendCompanyAlert implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $backoff = 60;

    /** @param  string  $to  a user id or CompanyAlerts::GROUP */
    public function __construct(public string $type, public string $holdingId, public string $to, public ?string $subjectId = null, public string $state = '') {}

    public function handle(TelegramBot $bot, CompanyAlerts $alerts): void
    {
        $holding = Holding::find($this->holdingId);
        // Settings, roles or connections may have changed since the message was queued.
        $subject = $this->subjectId ? $this->subject() : null;
        if (! TelegramBot::configured() || ! $holding || ! in_array($this->to, CompanyAlerts::recipients($holding, $this->type, $subject), true)) {
            return;
        }
        $user = $this->to === CompanyAlerts::GROUP ? null : User::find($this->to);
        $locale = ($user ?? $alerts->owner($holding))?->locale ?? 'uz';
        $text = $alerts->text($this->type, $holding, $user, $this->subjectId, $this->state, $locale);
        if ($text === null) {
            return;
        }

        try {
            $bot->send($user ? $user->telegram_chat_id : $holding->telegram_group_id, $text);
        } catch (RuntimeException $e) {
            if ($e->getCode() !== 403) {
                throw $e;
            }
            // Blocked by the person, or removed from the group: Company profile offers to connect again.
            $user ? $user->forceFill(['telegram_chat_id' => null])->save() : $holding->update(['telegram_group_id' => null]);
            Log::info('Telegram disconnected: the bot was blocked', ['holding' => $holding->id, 'to' => $this->to]);
        }
    }

    /** Only tickets and service requests have one responsible person. */
    private function subject(): ?object
    {
        $model = ['ticket' => Ticket::class, 'service' => ServiceRequest::class][$this->type] ?? null;

        return $model ? Tenant::asSystem(fn () => $model::find($this->subjectId)) : null;
    }
}

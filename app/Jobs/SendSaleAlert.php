<?php

namespace App\Jobs;

use App\Models\Sale;
use App\Models\User;
use App\Services\TelegramBot;
use App\Support\Tenant;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use RuntimeException;

/** Tells one user of the client in Telegram about a new incoming sale. One job per person, so a retry never repeats others' messages. */
class SendSaleAlert implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $backoff = 60;

    public function __construct(public string $saleId, public int $version, public string $userId) {}

    /** One job for everyone at the client who may accept it and has connected Telegram. */
    public static function forSale(Sale $sale): void
    {
        if (! TelegramBot::configured()) {
            return;
        }
        User::active()->where('holding_id', $sale->buyer_holding_id)->whereNotNull('telegram_chat_id')->get()
            ->filter(fn (User $u) => $u->can('stock.manage'))
            ->each(fn (User $u) => self::dispatch($sale->id, $sale->version, $u->id)->afterCommit());
    }

    public function handle(TelegramBot $bot): void
    {
        // Taken back, answered or sent again meanwhile, or the person left: nothing to tell.
        $sale = Tenant::asSystem(fn () => Sale::whereKey($this->saleId)->where('status', Sale::SENT)->where('version', $this->version)->first());
        $user = User::active()->whereNotNull('telegram_chat_id')->find($this->userId);
        if (! TelegramBot::configured() || ! $sale || ! $user || $user->holding_id !== $sale->buyer_holding_id || ! $user->can('stock.manage')) {
            return;
        }
        $locale = $user->locale ?? 'uz';
        $text = implode("\n", array_filter([
            __('New incoming sale', [], $locale).' '.$sale->code(),
            __('Seller', [], $locale).': '.$sale->sellerName(),
            $sale->lines ? __('Devices', [], $locale).': '.count($sale->lines) : null,
            $sale->goods ? __('Consumables', [], $locale).': '.count($sale->goods) : null,
            route('purchases.show', $sale),
        ]));

        try {
            $bot->send($user->telegram_chat_id, $text);
        } catch (RuntimeException $e) {
            if ($e->getCode() !== 403) {
                throw $e;
            }
            // They blocked the bot: the page offers to connect again.
            $user->forceFill(['telegram_chat_id' => null])->save();
        }
    }
}

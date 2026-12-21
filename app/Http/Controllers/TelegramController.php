<?php

namespace App\Http\Controllers;

use App\Services\TelegramBot;
use App\Services\TelegramLink;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use RuntimeException;

/** Connect a user's Telegram, and the webhook Telegram calls (App\Services\TelegramLink). */
class TelegramController extends Controller
{
    public function __construct(private TelegramLink $link) {}

    public function connect(Request $request): RedirectResponse
    {
        abort_unless(TelegramBot::configured(), 404);
        try {
            return redirect()->away($this->link->url($request->user()));
        } catch (RuntimeException $e) {
            report($e);

            return back()->with('error', __('Telegram does not answer. Try again later.'));
        }
    }

    public function disconnect(Request $request): RedirectResponse
    {
        $this->link->disconnect($request->user());

        return back()->with('status', __('Disconnected. You will get no more messages.'));
    }

    /** Only Telegram knows the secret (telegram:webhook gives it). */
    public function webhook(Request $request, TelegramBot $bot): Response
    {
        abort_unless(TelegramBot::configured() && hash_equals($bot->secret(), (string) $request->header('X-Telegram-Bot-Api-Secret-Token')), 403);
        if (is_array($message = $request->input('message'))) {
            $this->link->handle($message);
        }

        return response()->noContent(200);
    }
}

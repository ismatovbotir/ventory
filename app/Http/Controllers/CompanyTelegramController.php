<?php

namespace App\Http\Controllers;

use App\Services\CompanyAlerts;
use App\Services\TelegramBot;
use App\Services\TelegramLink;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use RuntimeException;

/** Company profile → Telegram messages: the team group and who gets which message (owner only). */
class CompanyTelegramController extends Controller
{
    public function __construct(private TelegramLink $link) {}

    public function update(Request $request): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user->isOwner(), 403);
        $data = $request->validate([
            'telegram_group_id' => ['nullable', 'string', 'regex:/^-\d{5,20}$/'],
            'alerts' => ['array'],
            'alerts.*' => ['array'],
            'alerts.*.*' => [Rule::in(CompanyAlerts::RECIPIENTS)],
        ], ['telegram_group_id.regex' => __('A group ID is a number that starts with a minus, e.g. -1001234567890.')]);

        $holding = $user->holding;
        $group = $data['telegram_group_id'] ?? null;
        if ($group && $group !== $holding->telegram_group_id) {
            $this->link->assertGroup($group, $user);
        }
        $holding->update([
            'telegram_group_id' => $group,
            // Nothing ticked = nobody.
            'telegram_alerts' => collect(CompanyAlerts::typesFor($holding))->mapWithKeys(fn ($t) => [$t => array_values(array_unique($data['alerts'][$t] ?? []))])->all(),
        ]);

        return redirect()->to(route('company.edit').'#telegram')->with('status', __('Saved.'));
    }

    /** Opens Telegram to choose a group; the bot joins it and its ID is saved. */
    public function group(Request $request): RedirectResponse
    {
        abort_unless($request->user()->isOwner(), 403);
        abort_unless(TelegramBot::configured(), 404);
        try {
            return redirect()->away($this->link->groupUrl($request->user()));
        } catch (RuntimeException $e) {
            report($e);

            return back()->with('error', __('Telegram does not answer. Try again later.'));
        }
    }
}

<?php

namespace App\Services;

use App\Models\Holding;
use App\Models\User;
use Illuminate\Validation\ValidationException;

/**
 * What a company does for other companies (decided 2026-12-24, docs/decisions/2026-12-24-sell-and-service-approval.md):
 * the owner ticks "We sell" and "We provide service" on Company profile; each tick is a request the super admin
 * approves or rejects. Until approved the company buys and keeps its inventory, but does not list on the Marketplace,
 * answer tenders, send sale documents, take repairs or maintenance, and is not found as a supplier.
 */
class Capabilities
{
    /**
     * The owner's ticks. A new tick (or one ticked again after a rejection) waits for the super admin;
     * an untick stops it at once, approved or not.
     *
     * @param  array<string, bool>  $ticked  sells, services
     */
    public function ask(Holding $holding, array $ticked, User $by): void
    {
        abort_unless($by->holding_id === $holding->id && $by->isOwner(), 403);

        $changes = [];
        foreach (Holding::CAPABILITIES as $kind) {
            $on = (bool) ($ticked[$kind] ?? false);
            if ($on && in_array($holding->$kind, [null, Holding::REJECTED], true)) {
                $changes += [$kind => Holding::PENDING, "{$kind}_note" => null];
            } elseif (! $on && $holding->$kind !== null) {
                $changes += [$kind => null, "{$kind}_note" => null];
            }
        }
        if ($changes) {
            $holding->update($changes);
        }
    }

    /** Super admin: allow it. Only for an approved company. */
    public function approve(Holding $holding, string $kind): void
    {
        $this->kind($kind);
        abort_unless($holding->isActive() && $holding->$kind === Holding::PENDING, 422);

        $holding->update([$kind => Holding::ACTIVE, "{$kind}_note" => null]);
    }

    /** Super admin: refuse a request, or take an approval back, with the reason the owner reads. */
    public function reject(Holding $holding, string $kind, string $reason): void
    {
        $this->kind($kind);
        abort_unless(in_array($holding->$kind, [Holding::PENDING, Holding::ACTIVE], true), 422);
        if (trim($reason) === '') {
            throw ValidationException::withMessages(['reason' => __('Write the reason: the owner reads it.')]);
        }

        $holding->update([$kind => Holding::REJECTED, "{$kind}_note" => trim($reason)]);
    }

    /** Companies waiting for an answer. */
    public static function waiting(): int
    {
        return Holding::where(fn ($q) => $q->where('sells', Holding::PENDING)->orWhere('services', Holding::PENDING))->count();
    }

    private function kind(string $kind): void
    {
        abort_unless(in_array($kind, Holding::CAPABILITIES, true), 404);
    }
}

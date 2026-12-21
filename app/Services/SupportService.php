<?php

namespace App\Services;

use App\Jobs\SendSupportAlert;
use App\Models\SupportMessage;
use App\Models\SupportRequest;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/** Messages between company users and the super admin. */
class SupportService
{
    public function open(User $by, string $body, ?string $page): SupportRequest
    {
        return DB::transaction(function () use ($by, $body, $page) {
            $request = SupportRequest::create([
                'holding_id' => $by->holding_id, 'user_id' => $by->id, 'status' => SupportRequest::NEW, 'page' => $page,
                'number' => (int) SupportRequest::withoutGlobalScope('tenant')->lockForUpdate()->max('number') + 1,
            ]);
            $this->add($request, $by, $body, false);

            return $request;
        });
    }

    /** The company writes again: the request waits for the super admin, also when it was closed. */
    public function write(SupportRequest $request, User $by, string $body): void
    {
        DB::transaction(function () use ($request, $by, $body) {
            $this->add($request, $by, $body, false);
            $request->update(['status' => SupportRequest::NEW]);
        });
    }

    public function answer(SupportRequest $request, User $admin, string $body): void
    {
        DB::transaction(function () use ($request, $admin, $body) {
            $this->add($request, $admin, $body, true);
            $request->update(['status' => SupportRequest::ANSWERED, 'answered_at' => now()]);
        });
    }

    private function add(SupportRequest $request, User $by, string $body, bool $fromAdmin): void
    {
        $message = SupportMessage::create(['support_request_id' => $request->id, 'user_id' => $by->id, 'from_admin' => $fromAdmin, 'body' => $body]);
        if (! $fromAdmin && SendSupportAlert::configured()) {
            SendSupportAlert::dispatch($message->id)->afterCommit();
        }
    }
}

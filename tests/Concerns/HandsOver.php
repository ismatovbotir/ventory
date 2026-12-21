<?php

namespace Tests\Concerns;

use App\Models\Asset;
use App\Models\Employee;
use App\Models\Handover;
use App\Models\User;
use App\Services\HandoverService;

/** A person becomes responsible only with a handover. */
trait HandsOver
{
    /** Installed devices of one branch go to the person; they stay where they are. */
    protected function handTo(Employee $person, User $by, Asset ...$assets): void
    {
        app(HandoverService::class)->create(['type' => Handover::ASSIGN, 'employee_id' => $person->id, 'items' => array_map(fn ($a) => ['asset_id' => $a->id], $assets)], $by);
    }
}

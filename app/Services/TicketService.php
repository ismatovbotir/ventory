<?php

namespace App\Services;

use App\Models\Asset;
use App\Models\AssetMovement;
use App\Models\Branch;
use App\Models\Consumable;
use App\Models\Product;
use App\Models\ServiceLink;
use App\Models\Ticket;
use App\Models\TicketEvent;
use App\Models\User;
use App\Models\Warehouse;
use App\Support\Visibility;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Tickets, handled like a CRM: open, take responsibility, assign, change status, comment, and
 * the actions that finish one (issue consumables or devices to the branch, send a device to a
 * service center). Every step is written to the ticket's history. Web, QR and bot all call this.
 */
class TicketService
{
    /** Which status may follow which. */
    public const FLOW = [
        Ticket::NEW => [Ticket::IN_PROGRESS, Ticket::REJECTED],
        Ticket::IN_PROGRESS => [Ticket::WAITING, Ticket::DONE, Ticket::REJECTED],
        Ticket::WAITING => [Ticket::IN_PROGRESS, Ticket::DONE, Ticket::REJECTED],
        Ticket::DONE => [Ticket::IN_PROGRESS],     // reopen
        Ticket::REJECTED => [Ticket::IN_PROGRESS], // reopen
    ];

    public function __construct(private StockService $stock, private ConsumableService $consumables, private ServiceRequestService $service) {}

    /**
     * Open a ticket. $data: type, branch_id, asset_id (device), consumable_id + quantity (consumables),
     * product_id + quantity (equipment), description, priority, contact_name, contact_phone.
     * $by is null for a QR ticket (no login); then $holdingId says which company.
     */
    public function open(array $data, ?User $by, string $source = 'web', ?string $holdingId = null): Ticket
    {
        $holdingId ??= $by?->holding_id;
        $type = $data['type'] ?? null;
        abort_unless(in_array($type, Ticket::TYPES, true) && $holdingId, 422);

        $asset = null;
        // A consumables ticket may come from a device (QR label on a scale): the item is then chosen when issuing.
        if ($type === Ticket::CONSUMABLES && filled($data['asset_id'] ?? null)) {
            $asset = Asset::withoutGlobalScope('tenant')->where('holding_id', $holdingId)->find($data['asset_id'])
                ?? throw ValidationException::withMessages(['asset' => __('No device with this serial or inventory number.')]);
            if ($by && ! Asset::visibleTo($by)->whereKey($asset->id)->exists()) {
                throw ValidationException::withMessages(['asset' => __('No device with this serial or inventory number.')]);
            }
            $data['branch_id'] = $asset->branch_id ?? $data['branch_id'] ?? null;
        }
        if ($type === Ticket::DEVICE) {
            $asset = Asset::withoutGlobalScope('tenant')->where('holding_id', $holdingId)->find($data['asset_id'] ?? null)
                ?? throw ValidationException::withMessages(['asset' => __('No device with this serial or inventory number.')]);
            if ($by && ! Asset::visibleTo($by)->whereKey($asset->id)->exists()) {
                throw ValidationException::withMessages(['asset' => __('No device with this serial or inventory number.')]);
            }
            $data['branch_id'] = $asset->branch_id ?? $data['branch_id'] ?? null; // an installed device belongs to its branch
            if (blank($data['description'] ?? null)) {
                throw ValidationException::withMessages(['description' => __('Describe the problem.')]);
            }
        }
        $branch = Branch::withoutGlobalScope('tenant')->where('holding_id', $holdingId)->find($data['branch_id'] ?? null)
            ?? throw ValidationException::withMessages(['branch_id' => __('Choose a branch.')]);
        if ($by && Visibility::limited($by) && ! in_array($branch->id, Visibility::branchIds($by), true)) {
            abort(403, __('This is outside your regions or branches.'));
        }
        if ($type === Ticket::CONSUMABLES && ! $asset) {
            Consumable::withoutGlobalScope('tenant')->where('holding_id', $holdingId)->find($data['consumable_id'] ?? null)
                ?? throw ValidationException::withMessages(['consumable_id' => __('Choose an item, or the device it is for.')]);
        }
        if ($type === Ticket::EQUIPMENT) {
            Product::withoutGlobalScope('tenant')->where('holding_id', $holdingId)->find($data['product_id'] ?? null)
                ?? throw ValidationException::withMessages(['product_id' => __('Choose a model.')]);
        }
        if ($type !== Ticket::DEVICE && ! $asset && (float) ($data['quantity'] ?? 0) <= 0) {
            throw ValidationException::withMessages(['quantity' => __('Enter the quantity.')]);
        }

        return DB::transaction(function () use ($data, $by, $source, $holdingId, $type, $branch, $asset) {
            $warehouse = $branch->servedBy();
            $ticket = Ticket::withoutGlobalScope('tenant')->create([
                'holding_id' => $holdingId,
                'number' => (int) Ticket::withoutGlobalScope('tenant')->where('holding_id', $holdingId)->lockForUpdate()->max('number') + 1,
                'type' => $type,
                'priority' => in_array($data['priority'] ?? null, Ticket::PRIORITIES, true) ? $data['priority'] : 'normal',
                'branch_id' => $branch->id,
                'warehouse_id' => $warehouse?->id,
                'asset_id' => $asset?->id,
                'consumable_id' => $type === Ticket::CONSUMABLES ? ($data['consumable_id'] ?? null) ?: null : null,
                'product_id' => $type === Ticket::EQUIPMENT ? $data['product_id'] : null,
                'quantity' => $type === Ticket::DEVICE || blank($data['quantity'] ?? null) ? null : $data['quantity'],
                'description' => $data['description'] ?? null,
                'source' => $source,
                'contact_name' => $data['contact_name'] ?? null,
                'contact_phone' => $data['contact_phone'] ?? null,
                'opened_by' => $by?->id,
            ]);
            $this->event($ticket, $by, 'created', comment: $ticket->description);
            // The serving warehouse's responsible person gets it (still "new" until they take it).
            $keeper = $warehouse?->user_id ? User::find($warehouse->user_id) : null;
            if ($keeper && $keeper->holding_id === $holdingId && ! $keeper->isDeactivated() && $keeper->can('tickets.manage')) {
                $ticket->update(['assignee_id' => $keeper->id]);
                $this->event($ticket, null, 'assigned', null, $keeper->id, __('Responsible for :warehouse', ['warehouse' => $warehouse->name]), ['to_name' => $keeper->name]);
            }
            CompanyAlerts::send('ticket', $holdingId, $ticket, by: $by);

            return $ticket;
        });
    }

    /** Take responsibility: the ticket is now mine; a new one goes "in progress". */
    public function take(Ticket $ticket, User $by): void
    {
        $this->assign($ticket, $by, $by);
    }

    /** Make someone (who handles tickets in this company) responsible. */
    public function assign(Ticket $ticket, User $to, User $by): void
    {
        if ($to->holding_id !== $ticket->holding_id || $to->isDeactivated() || ! $to->can('tickets.manage')) {
            throw ValidationException::withMessages(['assignee_id' => __('This person cannot handle tickets.')]);
        }
        if ($ticket->assignee_id === $to->id) {
            // Given to me automatically, and I take it now: it goes "in progress".
            if ($to->is($by) && $ticket->status === Ticket::NEW) {
                DB::transaction(function () use ($ticket, $by) {
                    $this->event($ticket, $by, 'taken', $by->id, $by->id, data: ['to_name' => $by->name]);
                    $this->setStatus($ticket, Ticket::IN_PROGRESS, $by);
                });
            }

            return;
        }
        DB::transaction(function () use ($ticket, $to, $by) {
            $from = $ticket->assignee;
            $ticket->update(['assignee_id' => $to->id]);
            $this->event($ticket, $by, $to->is($by) ? 'taken' : 'assigned', $from?->id, $to->id, data: ['from_name' => $from?->name, 'to_name' => $to->name]);
            if ($ticket->status === Ticket::NEW) {
                $this->setStatus($ticket, Ticket::IN_PROGRESS, $by);
            }
        });
    }

    /** The user is being deactivated: nobody is responsible for their open tickets. */
    public function release(User $user, User $by): void
    {
        foreach (Ticket::open()->where('assignee_id', $user->id)->get() as $ticket) {
            $ticket->update(['assignee_id' => null]);
            $this->event($ticket, $by, 'released', $user->id, data: ['from_name' => $user->name]);
        }
    }

    /** Change the status along FLOW. Rejecting needs a reason. Nobody responsible yet: the one who changes it takes it. */
    public function setStatus(Ticket $ticket, string $status, User $by, ?string $comment = null): void
    {
        if (! in_array($status, self::FLOW[$ticket->status] ?? [], true)) {
            throw ValidationException::withMessages(['status' => __('Not possible from the current status.')]);
        }
        if ($status === Ticket::REJECTED && blank($comment)) {
            throw ValidationException::withMessages(['comment' => __('Write the reason.')]);
        }
        DB::transaction(function () use ($ticket, $status, $by, $comment) {
            $from = $ticket->status;
            $ticket->update(['status' => $status, 'closed_at' => in_array($status, [Ticket::DONE, Ticket::REJECTED], true) ? now() : null]);
            $this->event($ticket, $by, 'status', $from, $status, $comment);
            if (! $ticket->assignee_id && $by->can('tickets.manage')) {
                $ticket->update(['assignee_id' => $by->id]);
                $this->event($ticket, $by, 'taken', null, $by->id, data: ['to_name' => $by->name]);
            }
        });
    }

    public function comment(Ticket $ticket, string $text, ?User $by): void
    {
        $this->event($ticket, $by, 'comment', comment: trim($text));
    }

    /**
     * Consumables ticket: issue an item from a warehouse to the ticket's branch (for the scanned device
     * when it is installed there); the ticket is done. The item is the asked one, or any that fits the device.
     */
    public function issueConsumables(Ticket $ticket, Consumable $item, Warehouse $from, float $qty, User $by): void
    {
        abort_unless($ticket->type === Ticket::CONSUMABLES && $ticket->isOpen(), 422);
        if ($ticket->consumable_id && $item->id !== $ticket->consumable_id) {
            throw ValidationException::withMessages(['item' => __('Choose an item.')]);
        }
        $device = $ticket->asset && $ticket->asset->status === Asset::INSTALLED && $ticket->asset->branch_id === $ticket->branch_id ? $ticket->asset : null;
        DB::transaction(function () use ($ticket, $item, $from, $qty, $by, $device) {
            $this->consumables->issue($item, $from, $ticket->branch, $qty, $by, $device, $ticket->code());
            $this->event($ticket, $by, 'issued', data: ['what' => $item->name.' × '.$qty.' ('.$from->name.')']);
            $this->finish($ticket, $by);
        });
    }

    /** Equipment ticket: issue chosen devices of the asked model from a warehouse to the branch; the ticket is done. */
    public function issueDevices(Ticket $ticket, Collection $assets, User $by): void
    {
        abort_unless($ticket->type === Ticket::EQUIPMENT && $ticket->isOpen(), 422);
        if ($assets->isEmpty() || $assets->contains(fn (Asset $a) => $a->product_id !== $ticket->product_id)) {
            throw ValidationException::withMessages(['assets' => __('Choose devices of the requested model.')]);
        }
        DB::transaction(function () use ($ticket, $assets, $by) {
            $this->stock->move($assets, AssetMovement::ISSUE, ['branch_id' => $ticket->branch_id, 'comment' => $ticket->code()], $by);
            $this->event($ticket, $by, 'issued', data: ['what' => $assets->map(fn ($a) => $a->serial ?? $a->inventory_number)->implode(', ')]);
            $this->finish($ticket, $by);
        });
    }

    /** Device ticket: create a service request for the device; the ticket waits for the repair. */
    public function toService(Ticket $ticket, ServiceLink $link, bool $warranty, User $by): void
    {
        abort_unless($ticket->type === Ticket::DEVICE && $ticket->isOpen() && ! $ticket->service_request_id, 422);
        DB::transaction(function () use ($ticket, $link, $warranty, $by) {
            $request = $this->service->create($ticket->asset, $link, $ticket->description ?: $ticket->code(), $warranty, $by);
            $ticket->update(['service_request_id' => $request->id]);
            $this->event($ticket, $by, 'service', data: ['code' => $request->code()]);
            if ($ticket->status === Ticket::NEW) {
                $this->setStatus($ticket, Ticket::IN_PROGRESS, $by);
            }
            if ($ticket->status === Ticket::IN_PROGRESS) {
                $this->setStatus($ticket, Ticket::WAITING, $by);
            }
        });
    }

    /** Users who may be made responsible. */
    public function handlers(string $holdingId): Collection
    {
        return User::active()->where('holding_id', $holdingId)->orderBy('name')->get()->filter(fn (User $u) => $u->can('tickets.manage'))->values();
    }

    private function finish(Ticket $ticket, User $by): void
    {
        if ($ticket->status === Ticket::NEW) {
            $this->setStatus($ticket, Ticket::IN_PROGRESS, $by);
        }
        $this->setStatus($ticket, Ticket::DONE, $by);
    }

    private function event(Ticket $ticket, ?User $by, string $type, ?string $from = null, ?string $to = null, ?string $comment = null, ?array $data = null): void
    {
        TicketEvent::create(['ticket_id' => $ticket->id, 'user_id' => $by?->id, 'type' => $type, 'from' => $from, 'to' => $to, 'comment' => $comment, 'data' => $data]);
        $ticket->touch();
    }
}

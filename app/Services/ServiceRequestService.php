<?php

namespace App\Services;

use App\Models\Asset;
use App\Models\Branch;
use App\Models\Category;
use App\Models\Company;
use App\Models\Holding;
use App\Models\ServiceCoverage;
use App\Models\ServiceLink;
use App\Models\ServiceProfile;
use App\Models\ServiceRequest;
use App\Models\ServiceRequestEvent;
use App\Models\User;
use App\Support\Tenant;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Service centers and repair requests (module 05). Web, API and bot
 * controllers all call this.
 *
 * Status flow: created → sent → received → in_repair → repaired | not_repaired → returned
 * (created can be cancelled). The center moves received → in_repair → done;
 * for an outside center the chain does those steps itself. A quote (optional)
 * must be approved by the chain before repair starts; a declined quote ends
 * in not_repaired. On return the chain picks where the device goes.
 */
class ServiceRequestService
{
    public function __construct(private StockService $stock, private SparePartService $parts) {}

    // ---------------------------------------------------------------- directory and links

    /**
     * Active service centers that repair this equipment, best support level first.
     *
     * @return Collection<int, array{center: Holding, coverage: ServiceCoverage, rank: int}>
     */
    public function findCenters(?int $regionId, ?int $categoryId, ?int $brandId): Collection
    {
        $categories = $categoryId ? array_filter([$categoryId, Category::whereKey($categoryId)->value('parent_id')]) : null;

        $coverage = ServiceCoverage::withoutGlobalScope('tenant')->checked()
            ->with(['category', 'brand'])
            ->when($categories, fn ($q) => $q->whereIn('category_id', $categories))
            ->when($brandId, fn ($q) => $q->where(fn ($b) => $b->whereNull('brand_id')->orWhere('brand_id', $brandId)))
            ->whereHas('holding', fn ($h) => $h->where('status', Holding::ACTIVE)
                ->when($regionId, fn ($r) => $r->whereIn('id', DB::table('service_regions')->where('region_id', $regionId)->select('holding_id'))))
            ->get();

        return $coverage->groupBy('holding_id')
            ->map(function ($items) {
                $best = $items->sortByDesc(fn ($c) => [$c->rank(), $c->brand_id !== null])->first();

                return [
                    'center' => Holding::find($best->holding_id),
                    'company' => Company::withoutGlobalScope('tenant')->where('holding_id', $best->holding_id)->first(),
                    'profile' => ServiceProfile::withoutGlobalScope('tenant')->find($best->holding_id),
                    'coverage' => $best, 'items' => $items, 'rank' => $best->rank(),
                ];
            })
            ->filter(fn ($row) => $row['center']?->hasType('service'))
            ->sortByDesc('rank')
            ->values();
    }

    /** The chain asks a center on Ventory to work with it. */
    public function requestLink(Holding $center, User $by, bool $maintenance = false, array $branchIds = []): ServiceLink
    {
        abort_unless($center->hasType('service') && $center->status === Holding::ACTIVE && $center->id !== $by->holding_id, 422);

        $existing = ServiceLink::where('holding_id', $by->holding_id)->where('center_holding_id', $center->id)->first();
        if ($existing && in_array($existing->status, [ServiceLink::PENDING, ServiceLink::ACTIVE], true)) {
            throw ValidationException::withMessages(['center' => __('You are already connected to this service center, or waiting for an answer.')]);
        }

        return DB::transaction(function () use ($existing, $center, $by, $maintenance, $branchIds) {
            $link = $existing ?? new ServiceLink(['holding_id' => $by->holding_id, 'center_holding_id' => $center->id]);
            $link->fill(['status' => ServiceLink::PENDING, 'maintenance' => $maintenance, 'user_id' => $by->id])->save();
            $link->branches()->sync($maintenance ? $this->ownBranches($by, $branchIds) : []);

            return $link;
        });
    }

    /** An outside center (not on Ventory): the chain tracks repairs there itself. */
    public function addOutside(array $data, User $by): ServiceLink
    {
        return ServiceLink::create([
            'holding_id' => $by->holding_id, 'name' => $data['name'], 'phone' => $data['phone'] ?? null,
            'address' => $data['address'] ?? null, 'status' => ServiceLink::ACTIVE, 'user_id' => $by->id,
        ]);
    }

    /** The center accepts or declines; either side can end an active link. */
    public function answerLink(ServiceLink $link, bool $accept, User $by): void
    {
        abort_unless($link->isCenter($by->holding_id) && $link->status === ServiceLink::PENDING, 403);
        $link->update(['status' => $accept ? ServiceLink::ACTIVE : ServiceLink::DECLINED]);
    }

    public function endLink(ServiceLink $link, User $by): void
    {
        abort_unless($link->isChain($by->holding_id) || $link->isCenter($by->holding_id), 403);
        if (ServiceRequest::where('service_link_id', $link->id)->open()->where('status', '!=', ServiceRequest::CREATED)->exists()) {
            throw ValidationException::withMessages(['link' => __('Devices are still at this service center. Finish those repairs first.')]);
        }
        $link->update(['status' => ServiceLink::ENDED]);
    }

    /** The chain changes whether the center may run maintenance tests, and where. */
    /** Chain: allow (or stop) the center using the chain's spare parts. */
    public function setParts(ServiceLink $link, bool $allowed, User $by): void
    {
        abort_unless($link->isChain($by->holding_id) && ! $link->isOutside(), 403);
        $link->update(['parts' => $allowed]);
    }

    public function setMaintenance(ServiceLink $link, bool $allowed, array $branchIds, User $by): void
    {
        abort_unless($link->isChain($by->holding_id) && ! $link->isOutside(), 403);
        DB::transaction(function () use ($link, $allowed, $branchIds, $by) {
            $link->update(['maintenance' => $allowed]);
            $link->branches()->sync($allowed ? $this->ownBranches($by, $branchIds) : []);
        });
    }

    // ---------------------------------------------------------------- requests

    public function create(Asset $asset, ServiceLink $link, string $fault, bool $warranty, User $by): ServiceRequest
    {
        abort_unless($link->isChain($by->holding_id) && $asset->holding_id === $by->holding_id, 404);
        if ($link->status !== ServiceLink::ACTIVE) {
            throw ValidationException::withMessages(['service_link_id' => __('This service center is not connected.')]);
        }
        if (! in_array($asset->status, StockService::SERVICEABLE, true)) {
            throw ValidationException::withMessages(['serial' => __('This device cannot be sent for repair now.')]);
        }
        if (ServiceRequest::where('asset_id', $asset->id)->open()->exists()) {
            throw ValidationException::withMessages(['serial' => __('This device already has an open repair request.')]);
        }

        return DB::transaction(function () use ($asset, $link, $fault, $warranty, $by) {
            $request = ServiceRequest::create([
                'holding_id' => $by->holding_id,
                'number' => (int) ServiceRequest::withoutGlobalScope('tenant')->where('holding_id', $by->holding_id)->lockForUpdate()->max('number') + 1,
                'service_link_id' => $link->id,
                'center_holding_id' => $link->center_holding_id,
                'asset_id' => $asset->id,
                'fault' => $fault,
                'is_warranty' => $warranty,
                'status' => ServiceRequest::CREATED,
                'from_warehouse_id' => $asset->warehouse_id,
                'from_branch_id' => $asset->branch_id,
                'from_spot_id' => $asset->spot_id,
                'from_employee_id' => $asset->employee_id,
                'user_id' => $by->id,
            ]);
            $this->event($request, 'status', $by, ServiceRequest::CREATED, $fault);

            return $request;
        });
    }

    /** Chain: the device leaves for the center. */
    public function send(ServiceRequest $request, User $by, ?string $comment = null): void
    {
        $this->expect($request, [ServiceRequest::CREATED], $by, 'chain');
        DB::transaction(function () use ($request, $by, $comment) {
            $this->stock->toService($request->asset, $request->link->centerName(), $by);
            $request->update(['status' => ServiceRequest::SENT, 'sent_at' => now()]);
            $this->event($request, 'status', $by, ServiceRequest::SENT, $comment);
            $this->tell('repair', $request, ServiceRequest::SENT, $by);
        });
    }

    public function cancel(ServiceRequest $request, User $by, ?string $comment = null): void
    {
        $this->expect($request, [ServiceRequest::CREATED], $by, 'chain');
        $request->update(['status' => ServiceRequest::CANCELLED]);
        $this->event($request, 'status', $by, ServiceRequest::CANCELLED, $comment);
    }

    /** Center: the device arrived. */
    public function receive(ServiceRequest $request, User $by, ?string $comment = null): void
    {
        $this->expect($request, [ServiceRequest::SENT], $by, 'center');
        $request->update(['status' => ServiceRequest::RECEIVED]);
        $this->event($request, 'status', $by, ServiceRequest::RECEIVED, $comment);
    }

    /** Center: price for the repair; the chain must approve it before work starts. */
    public function quote(ServiceRequest $request, float $amount, ?string $note, User $by): void
    {
        $this->expect($request, [ServiceRequest::RECEIVED], $by, 'center');
        if ($amount < 0) {
            throw ValidationException::withMessages(['quote_amount' => __('Enter a quantity above zero.')]);
        }
        $request->update(['quote_amount' => $amount, 'quote_note' => $note, 'quote_status' => 'pending']);
        $this->event($request, 'quote', $by, null, $note, ['amount' => $amount]);
        $this->tell('service', $request, 'quote_pending', $by);
    }

    /** Chain: approve or decline the quote. */
    public function decideQuote(ServiceRequest $request, bool $approve, User $by, ?string $comment = null): void
    {
        $this->expect($request, [ServiceRequest::RECEIVED], $by, 'chain', allowOutside: false);
        if ($request->quote_status !== 'pending') {
            throw ValidationException::withMessages(['quote' => __('There is no quote waiting for an answer.')]);
        }
        $request->update(['quote_status' => $approve ? 'approved' : 'declined']);
        $this->event($request, $approve ? 'quote_approved' : 'quote_declined', $by, null, $comment);
        $this->tell('repair', $request, 'quote_'.$request->quote_status, $by);
    }

    /** Center: repair starts (after an approved quote, when one was sent). */
    public function startRepair(ServiceRequest $request, User $by, ?string $comment = null): void
    {
        $this->expect($request, [ServiceRequest::RECEIVED], $by, 'center');
        if (in_array($request->quote_status, ['pending', 'declined'], true)) {
            throw ValidationException::withMessages(['quote' => $request->quote_status === 'pending'
                ? __('Wait until the chain approves the quote.') : __('The quote was declined: return the device without repair.')]);
        }
        $request->update(['status' => ServiceRequest::IN_REPAIR]);
        $this->event($request, 'status', $by, ServiceRequest::IN_REPAIR, $comment);
    }

    /**
     * Center: done. Repaired with a note and replaced parts, or not repaired
     * (also after a declined quote). Each part becomes a replacement record on
     * the device; a part may be a unit from the client's stock (unit_id) when
     * the connection allows it, and the removed part then goes back there.
     *
     * @param  array<int, array{name?: string, qty?: int|float, serial?: string, new_part_id?: string, removed?: string, cost?: float}>  $parts
     */
    public function finish(ServiceRequest $request, bool $repaired, string $note, array $parts, User $by): void
    {
        $this->expect($request, $repaired ? [ServiceRequest::IN_REPAIR] : [ServiceRequest::RECEIVED, ServiceRequest::IN_REPAIR], $by, 'center');
        $rows = collect($repaired ? $parts : [])->filter(fn ($p) => filled($p['name'] ?? null) || filled($p['new_part_id'] ?? null))->values();

        DB::transaction(function () use ($request, $repaired, $note, $rows, $by) {
            $link = Tenant::asSystem(fn () => $request->link()->first());
            $asset = Tenant::asSystem(fn () => $request->asset()->withoutGlobalScope('tenant')->first());
            $saved = [];
            foreach ($rows as $p) {
                $qty = (float) ($p['qty'] ?? 1) ?: 1;
                $record = $this->parts->replace($asset, [
                    'new_part_id' => $p['new_part_id'] ?? null,
                    'part_name' => filled($p['name'] ?? null) ? trim($p['name']).($qty != 1 ? ' × '.($qty + 0) : '') : null,
                    'new_serial' => $p['serial'] ?? null,
                    'removed' => in_array($p['removed'] ?? null, ['faulty', 'scrapped'], true) ? $p['removed'] : null,
                    'cost' => filled($p['cost'] ?? null) ? (float) $p['cost'] : null,
                    'reason' => 'failure',
                ], $by, $link, $request);
                $saved[] = ['name' => filled($p['name'] ?? null) ? trim($p['name']) : $record->part_name, 'qty' => filled($p['new_part_id'] ?? null) ? 1 : $qty, 'serial' => $record->new_serial];
            }

            $status = $repaired ? ServiceRequest::REPAIRED : ServiceRequest::NOT_REPAIRED;
            $request->update(['status' => $status, 'repair_note' => $note, 'parts' => $repaired ? $saved : null]);
            $this->event($request, 'status', $by, $status, $note, $saved ? ['parts' => $saved] : null);
            $this->tell('service', $request, $status, $by);
        });
    }

    /** Chain: the device is back; $target as in StockService::fromService(). */
    public function returnDevice(ServiceRequest $request, array $target, User $by, ?string $comment = null): void
    {
        $this->expect($request, [ServiceRequest::REPAIRED, ServiceRequest::NOT_REPAIRED], $by, 'chain');
        DB::transaction(function () use ($request, $target, $by, $comment) {
            $this->stock->fromService($request->asset, $target, $by, $comment ?: $request->code());
            $request->update(['status' => ServiceRequest::RETURNED, 'returned_at' => now()]);
            $this->event($request, 'status', $by, ServiceRequest::RETURNED, $comment, ['target' => $target]);
        });
    }

    public function comment(ServiceRequest $request, string $text, User $by): void
    {
        abort_unless($request->isChain($by->holding_id) || $request->isCenter($by->holding_id), 404);
        $this->event($request, 'comment', $by, null, $text);
    }

    /** What the user's company may do next with the request (for the page). */
    public function actions(ServiceRequest $request, User $user): array
    {
        $chain = $request->isChain($user->holding_id);
        $center = $request->isCenter($user->holding_id) || ($chain && $request->center_holding_id === null);
        $quote = $request->quote_status;

        return array_values(array_filter([
            $chain && $request->status === ServiceRequest::CREATED ? 'send' : null,
            $chain && $request->status === ServiceRequest::CREATED ? 'cancel' : null,
            $center && $request->status === ServiceRequest::SENT ? 'receive' : null,
            $center && ! $chain && $request->status === ServiceRequest::RECEIVED && $quote === null ? 'quote' : null,
            $chain && $request->center_holding_id && $request->status === ServiceRequest::RECEIVED && $quote === 'pending' ? 'decide_quote' : null,
            $center && $request->status === ServiceRequest::RECEIVED && ! in_array($quote, ['pending', 'declined'], true) ? 'start' : null,
            $center && $request->status === ServiceRequest::IN_REPAIR ? 'repaired' : null,
            $center && in_array($request->status, [ServiceRequest::RECEIVED, ServiceRequest::IN_REPAIR], true) && $quote !== 'pending' ? 'not_repaired' : null,
            $chain && in_array($request->status, [ServiceRequest::REPAIRED, ServiceRequest::NOT_REPAIRED], true) ? 'return' : null,
        ]));
    }

    /**
     * Check the request is in one of $statuses and the user's company may act:
     * 'chain' steps by the chain; 'center' steps by the center, or by the chain
     * itself for an outside center.
     */
    private function expect(ServiceRequest $request, array $statuses, User $by, string $side, bool $allowOutside = true): void
    {
        $allowed = $side === 'chain'
            ? $request->isChain($by->holding_id)
            : ($request->isCenter($by->holding_id) || ($allowOutside && $request->center_holding_id === null && $request->isChain($by->holding_id)));
        abort_unless($allowed, 403);

        if (! in_array($request->status, $statuses, true)) {
            throw ValidationException::withMessages(['status' => __('This step is not possible now (status: :status).', ['status' => $request->statusLabel()])]);
        }
    }

    /** Telegram to the other side: "repair" = the center, "service" = the chain. An outside center has no other side. */
    private function tell(string $type, ServiceRequest $request, string $state, User $by): void
    {
        if ($request->center_holding_id) {
            CompanyAlerts::send($type, $type === 'repair' ? $request->center_holding_id : $request->holding_id, $request, $state, $by);
        }
    }

    private function event(ServiceRequest $request, string $type, User $by, ?string $status, ?string $comment = null, ?array $data = null): void
    {
        ServiceRequestEvent::create([
            'service_request_id' => $request->id, 'type' => $type, 'status' => $status, 'comment' => $comment,
            'data' => $data, 'user_id' => $by->id, 'actor_holding_id' => $by->holding_id,
        ]);
    }

    /** @return string[] ids of the chain's own branches among $ids */
    private function ownBranches(User $by, array $ids): array
    {
        return Branch::where('holding_id', $by->holding_id)->whereIn('id', $ids)->pluck('id')->all();
    }

    // ---------------------------------------------------------------- maintenance by a center

    /**
     * Installed devices of client chains a center may test: links with
     * maintenance allowed, at the chosen branches.
     */
    public function maintainableAssets(User $centerUser): EloquentCollection
    {
        $links = ServiceLink::where('center_holding_id', $centerUser->holding_id)->active()->where('maintenance', true)->with('branches')->get();
        $branchIds = $links->flatMap(fn ($l) => $l->branches->pluck('id'))->unique()->values();

        return $branchIds->isEmpty()
            ? new EloquentCollection
            : Tenant::asSystem(fn () => Asset::whereIn('branch_id', $branchIds)->where('status', Asset::INSTALLED)
                ->with(['product.category', 'branch', 'spot', 'holding'])->get());
    }

    public function mayMaintain(User $centerUser, Asset $asset): bool
    {
        return $asset->status === Asset::INSTALLED
            && ServiceLink::where('center_holding_id', $centerUser->holding_id)->where('holding_id', $asset->holding_id)->active()->where('maintenance', true)
                ->whereHas('branches', fn ($b) => $b->where('locations.id', $asset->branch_id))->exists();
    }
}

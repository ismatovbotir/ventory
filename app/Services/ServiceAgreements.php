<?php

namespace App\Services;

use App\Models\Asset;
use App\Models\MaintenancePerformer;
use App\Models\Offer;
use App\Models\Product;
use App\Models\ServiceAgreement;
use App\Models\ServiceAgreementLine;
use App\Models\ServiceLink;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * From the client's request to the agreement.
 *
 * - The client asks a service center: its models, the services each needs, branches and dates (requested).
 * - The center ticks what it can do, sets a price per line and answers with its agreement (offered), or declines.
 * - The client accepts (accepted) or rejects with a reason (rejected); the center may then offer again.
 * - Accepting outsources the maintenance types of the offered lines.
 * - An accepted agreement never changes: new terms are a new request with "replaces_id". The old one stays in force until the
 *   new one starts. The client may end one early.
 * - A center outside Ventory can't answer: the client enters its agreement, which is accepted at once.
 *
 * The center sees model names and quantities, never the client's devices, until their maintenance is outsourced to it.
 */
class ServiceAgreements
{
    public function __construct(private MaintenanceService $maintenance) {}

    /**
     * What a client can ask for: its models with installed devices and the maintenance types for each. Repair is always possible.
     *
     * @return Collection<string, array{product: Product, quantity: int, templates: Collection}> by product id
     */
    public function options(string $holdingId, ?array $branchIds = null): Collection
    {
        $counts = Asset::where('holding_id', $holdingId)->where('status', Asset::INSTALLED)->when($branchIds !== null, fn ($q) => $q->whereIn('branch_id', $branchIds))
            ->selectRaw('product_id, count(*) as n')->groupBy('product_id')->pluck('n', 'product_id');
        $templates = $this->maintenance->activeTemplates($holdingId);

        return Product::where('holding_id', $holdingId)->whereKey($counts->keys())->with('category')->orderBy('name')->get()->keyBy('id')->map(fn (Product $p) => [
            'product' => $p, 'quantity' => (int) $counts[$p->id],
            'templates' => $this->maintenance->templatesFor((new Asset(['holding_id' => $holdingId]))->setRelation('product', $p), $templates),
        ]);
    }

    /**
     * The client sends a request, or corrects one the center hasn't answered or declined.
     *
     * @param  array  $data  starts_on, ends_on, all_branches, branches (ids), comment, items ("product id|template id" or "product id|repair")
     */
    public function request(?ServiceAgreement $agreement, array $data, User $by, ?ServiceLink $link = null, ?ServiceAgreement $replaces = null): ServiceAgreement
    {
        $all = (bool) $data['all_branches'];
        $branches = $all ? [] : $data['branches'];
        $options = $this->options($by->holding_id, $all ? null : $branches);
        $lines = collect($data['items'])->unique()->map(function (string $item) use ($options) {
            [$product, $service] = array_pad(explode('|', $item, 2), 2, '');
            $option = $options[$product] ?? null;
            $template = $option ? $option['templates']->firstWhere('id', $service) : null;
            if (! $option || ($service !== ServiceAgreementLine::REPAIR && ! $template)) {
                $this->fail(__('Some chosen services do not fit the devices at these branches. Check the list again.'), 'items');
            }

            return ['product_id' => $product, 'model' => $option['product']->name, 'quantity' => $option['quantity'],
                'service' => $template ? ServiceAgreementLine::MAINTENANCE : ServiceAgreementLine::REPAIR, 'maintenance_template_id' => $template?->id];
        });

        return DB::transaction(function () use ($agreement, $data, $by, $link, $replaces, $all, $branches, $lines) {
            $agreement = $agreement ? $this->locked($agreement) : new ServiceAgreement([
                'holding_id' => $by->holding_id, 'service_link_id' => $link->id, 'center_holding_id' => $link->center_holding_id, 'user_id' => $by->id,
                'replaces_id' => $replaces?->id, 'version' => 0,
            ]);
            if ($agreement->exists && ! $agreement->canEditRequest()) {
                $this->changed();
            }
            // Declined or ended meanwhile: the request asks for the connection again.
            if ($agreement->center_holding_id && ! in_array($agreement->link->status, [ServiceLink::ACTIVE, ServiceLink::PENDING], true)) {
                $agreement->link->update(['status' => ServiceLink::PENDING]);
            }
            $agreement->fill([
                'state' => ServiceAgreement::REQUESTED, 'version' => $agreement->version + 1, 'starts_on' => $data['starts_on'], 'ends_on' => $data['ends_on'],
                'all_branches' => $all, 'comment' => $data['comment'] ?? null, 'reason' => null,
            ])->save();
            $agreement->branches()->sync($branches);
            $agreement->lines()->delete();
            $agreement->lines()->createMany($lines->all());
            $this->tell($agreement, $agreement->center_holding_id, 'requested', $by);

            return $agreement;
        });
    }

    /**
     * The center's agreement; for a center outside Ventory the client enters it.
     *
     * @param  array  $data  number, starts_on, ends_on, note, lines: [line id => [offered, price]]
     * @return Collection<int, string> maintenance types accept() left as they were (outside centers only)
     */
    public function offer(ServiceAgreement $agreement, int $version, array $data, User $by): Collection
    {
        $this->assertCenter($agreement, $by);
        // A center on Ventory offers only once approved to give service (Company profile → We provide service).
        abort_if($agreement->center_holding_id && ! $by->holding?->services(), 403);

        return DB::transaction(function () use ($agreement, $version, $data, $by) {
            $agreement = $this->seen($agreement, $version, [ServiceAgreement::REQUESTED, ServiceAgreement::OFFERED, ServiceAgreement::REJECTED]);
            $this->assertConnected($agreement);
            $can = $agreement->lines->filter(fn ($l) => (bool) ($data['lines'][$l->id]['offered'] ?? false));
            if ($can->isEmpty()) {
                $this->fail(__('Tick at least one service you can do, or decline the request.'));
            }
            if ($can->contains(fn ($l) => ! is_numeric($data['lines'][$l->id]['price'] ?? null))) {
                $this->fail(__('Enter a price for every ticked service (0 if it is free).'));
            }
            foreach ($agreement->lines as $line) {
                $offered = $can->contains('id', $line->id);
                $line->update(['offered' => $offered, 'price' => $offered ? round((float) $data['lines'][$line->id]['price'], 2) : null]);
            }
            $agreement->update([
                'state' => ServiceAgreement::OFFERED, 'version' => $agreement->version + 1, 'number' => $data['number'], 'starts_on' => $data['starts_on'],
                'ends_on' => $data['ends_on'], 'note' => $data['note'] ?? null, 'reason' => null,
            ]);
            if (! $agreement->center_holding_id) {
                return $this->inForce($agreement, $by);
            }
            // Answering a new client's request also accepts the connection.
            if ($agreement->link->status === ServiceLink::PENDING) {
                $agreement->link->update(['status' => ServiceLink::ACTIVE]);
            }
            $this->tell($agreement, $agreement->holding_id, 'offered', $by);

            return collect();
        });
    }

    /** The center can't do any of it. */
    public function decline(ServiceAgreement $agreement, int $version, string $reason, User $by): void
    {
        $this->assertCenter($agreement, $by);
        DB::transaction(function () use ($agreement, $version, $reason, $by) {
            $agreement = $this->seen($agreement, $version, [ServiceAgreement::REQUESTED, ServiceAgreement::OFFERED, ServiceAgreement::REJECTED]);
            $agreement->update(['state' => ServiceAgreement::DECLINED, 'version' => $agreement->version + 1, 'reason' => $reason]);
            $this->tell($agreement, $agreement->holding_id, 'declined', $by);
        });
    }

    /** @return Collection<int, string> maintenance types that already run under another agreement and were left there */
    public function accept(ServiceAgreement $agreement, int $version, User $by): Collection
    {
        abort_unless($agreement->isChain($by->holding_id), 403);

        return DB::transaction(function () use ($agreement, $version, $by) {
            $agreement = $this->seen($agreement, $version, [ServiceAgreement::OFFERED]);
            $this->assertConnected($agreement);
            if ($agreement->ends_on->lt(today())) {
                $this->fail(__('The dates of this offer have passed. Reject it and ask for new ones.'));
            }
            $kept = $this->inForce($agreement, $by);
            $this->tell($agreement, $agreement->center_holding_id, 'accepted', $by);

            return $kept;
        });
    }

    public function reject(ServiceAgreement $agreement, int $version, string $reason, User $by): void
    {
        abort_unless($agreement->isChain($by->holding_id), 403);
        DB::transaction(function () use ($agreement, $version, $reason, $by) {
            $agreement = $this->seen($agreement, $version, [ServiceAgreement::OFFERED]);
            $agreement->update(['state' => ServiceAgreement::REJECTED, 'version' => $agreement->version + 1, 'reason' => $reason]);
            $this->tell($agreement, $agreement->center_holding_id, 'rejected', $by);
        });
    }

    /**
     * An agreement from a tender: the chain chose this supplier's services in its offer. The tender was the request and the
     * offer the terms, so it is in force at once (all branches, the tender's period, the offer's number and prices).
     *
     * @param  array  $lines  [product_id, model, quantity, service, maintenance_template_id, offered, price]
     */
    public function fromTender(Offer $offer, array $lines, CarbonInterface $from, CarbonInterface $to, User $by): ServiceAgreement
    {
        $link = ServiceLink::where('holding_id', $by->holding_id)->where('center_holding_id', $offer->holding_id)->where('status', ServiceLink::ACTIVE)->first()
            ?? $this->fail(__('This company is not connected to you.'), 'pick');
        $agreement = ServiceAgreement::create([
            'holding_id' => $by->holding_id, 'service_link_id' => $link->id, 'center_holding_id' => $offer->holding_id, 'user_id' => $by->id, 'version' => 1,
            'state' => ServiceAgreement::OFFERED, 'number' => $offer->code(), 'starts_on' => $from, 'ends_on' => $to, 'all_branches' => true,
            'comment' => $offer->request['code'] ?? null,
        ]);
        $agreement->lines()->createMany($lines);
        $this->inForce($agreement->load('lines'), $by);
        $this->tell($agreement, $agreement->center_holding_id, 'accepted', $by);

        return $agreement;
    }

    /** The client ends it early: $on is the last day. */
    public function end(ServiceAgreement $agreement, CarbonInterface $on, User $by): void
    {
        DB::transaction(function () use ($agreement, $on, $by) {
            $agreement = $this->locked($agreement);
            if ($agreement->state !== ServiceAgreement::ACCEPTED || $on->lt(today()) || $on->gt($agreement->ends_on) || $on->lt($agreement->starts_on)) {
                $this->fail(__('Choose a day from today to the current end date.'));
            }
            $agreement->update(['ends_on' => $on, 'version' => $agreement->version + 1]);
            $this->tell($agreement, $agreement->center_holding_id, 'ended', $by);
        });
    }

    /** The client takes back a request or offer that isn't accepted. Accepted ones stay as history. */
    public function delete(ServiceAgreement $agreement): void
    {
        DB::transaction(function () use ($agreement) {
            $agreement = $this->locked($agreement);
            if ($agreement->state === ServiceAgreement::ACCEPTED) {
                $this->fail(__('An accepted agreement can’t be deleted: end it instead.'));
            }
            $agreement->delete();
        });
    }

    /** The agreed price of a repair of this model by this center today; null = no agreement for it. */
    public function repairPrice(string $linkId, string $productId): ?float
    {
        return ServiceAgreement::where('service_link_id', $linkId)->where('state', ServiceAgreement::ACCEPTED)->with(['lines', 'link'])->latest('starts_on')->get()
            ->filter(fn (ServiceAgreement $a) => $a->inForce())->map(fn (ServiceAgreement $a) => $a->line(null, $productId)?->price)->filter(fn ($p) => $p !== null)
            ->map(fn ($p) => (float) $p)->first();
    }

    /** Accepted: its maintenance types are outsourced, and the agreement it replaces ends the day before. */
    private function inForce(ServiceAgreement $agreement, User $by): Collection
    {
        $agreement->update(['state' => ServiceAgreement::ACCEPTED, 'accepted_at' => now()]);
        if ($old = $agreement->replaces_id ? ServiceAgreement::lockForUpdate()->find($agreement->replaces_id) : null) {
            $before = $agreement->starts_on->copy()->subDay();
            $old->ends_on->gt($before) && $old->update(['ends_on' => $before]);
        }

        $kept = collect();
        $scopes = $agreement->all_branches ? [null] : $agreement->branches->pluck('id')->all();
        foreach ($agreement->lines->where('offered', true)->whereNotNull('maintenance_template_id')->unique('maintenance_template_id') as $line) {
            foreach ($scopes as $branch) {
                $key = ['holding_id' => $agreement->holding_id, 'maintenance_template_id' => $line->maintenance_template_id, 'branch_id' => $branch];
                $current = MaintenancePerformer::where($key)->first()?->service_agreement_id;
                $other = $current && $current !== $old?->id ? ServiceAgreement::with('link')->find($current) : null;
                if ($other && ! in_array($other->status(), ServiceAgreement::DEAD, true)) {
                    $kept->push($line->serviceLabel());
                } else {
                    MaintenancePerformer::updateOrCreate($key, ['service_agreement_id' => $agreement->id, 'user_id' => $by->id]);
                }
            }
        }

        return $kept->unique()->values();
    }

    private function assertCenter(ServiceAgreement $agreement, User $by): void
    {
        abort_unless($agreement->center_holding_id ? $agreement->isCenter($by->holding_id) : $agreement->isChain($by->holding_id), 403);
    }

    private function assertConnected(ServiceAgreement $agreement): void
    {
        if (! in_array($agreement->link->status, [ServiceLink::ACTIVE, ServiceLink::PENDING], true)) {
            $this->fail(__('This supplier is not connected.'));
        }
    }

    /** The version the user looked at, still waiting for this step. */
    private function seen(ServiceAgreement $agreement, int $version, array $states): ServiceAgreement
    {
        $agreement = $this->locked($agreement);
        if ($agreement->version !== $version || ! in_array($agreement->state, $states, true)) {
            $this->changed();
        }

        return $agreement->load(['lines', 'link', 'branches']);
    }

    private function locked(ServiceAgreement $agreement): ServiceAgreement
    {
        return ServiceAgreement::lockForUpdate()->findOrFail($agreement->id);
    }

    private function tell(ServiceAgreement $agreement, ?string $holdingId, string $what, User $by): void
    {
        if ($holdingId) {
            CompanyAlerts::send('agreement', $holdingId, $agreement, $what.':'.$agreement->version, $by);
        }
    }

    private function changed(): never
    {
        $this->fail(__('The other company has changed this meanwhile. Check it again.'));
    }

    private function fail(string $why, string $field = 'agreement'): never
    {
        throw ValidationException::withMessages([$field => $why]);
    }
}

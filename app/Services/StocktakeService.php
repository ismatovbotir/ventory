<?php

namespace App\Services;

use App\Models\Area;
use App\Models\Asset;
use App\Models\AssetMovement;
use App\Models\Branch;
use App\Models\Location;
use App\Models\Spot;
use App\Models\StockCorrection;
use App\Models\Stocktake;
use App\Models\StocktakeItem;
use App\Models\User;
use App\Support\PlaceCode;
use App\Support\Visibility;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Inventory count of one location: start (remember what should be there) ->
 * scan -> review -> finish. Nothing changes in stock before finish(): found
 * installed devices are verified, chosen devices from elsewhere are moved here,
 * and the missing ones go into a draft write-off that an administrator posts.
 * In a branch the counter may say at which area or spot they are; chosen devices
 * seen at another one than registered get it corrected.
 */
class StocktakeService
{
    public function __construct(private StockService $stock) {}

    public function start(Location $location, array $data, User $by): Stocktake
    {
        $this->assertReach($by, $location->id);

        return DB::transaction(function () use ($location, $data, $by) {
            Location::whereKey($location->id)->lockForUpdate()->first();
            $open = Stocktake::where('location_id', $location->id)->where('status', '!=', Stocktake::FINISHED)->first();
            if ($open) {
                throw ValidationException::withMessages(['location_id' => __('This location is already being counted: :code', ['code' => $open->code()])]);
            }

            $doc = Stocktake::create([
                'holding_id' => $location->holding_id, 'location_id' => $location->id, 'user_id' => $by->id,
                'date' => $data['date'] ?? today(), 'comment' => $data['comment'] ?? null,
                'number' => (int) Stocktake::withoutGlobalScope('tenant')->where('holding_id', $location->holding_id)->lockForUpdate()->max('number') + 1,
            ]);

            Asset::at($location->id)->pluck('id')
                ->map(fn ($id) => ['id' => strtolower((string) Str::ulid()), 'stocktake_id' => $doc->id, 'asset_id' => $id, 'expected' => true])
                ->chunk(500)->each(fn ($rows) => DB::table('stocktake_items')->insert($rows->values()->all()));

            return $doc;
        });
    }

    /** The area or spot whose QR code was scanned, or null if the code is something else. It must be in the counted branch. */
    public function placeOf(Stocktake $doc, string $code, User $by): Area|Spot|null
    {
        $place = PlaceCode::find($code, $by);
        if ($place && $place->branch_id !== $doc->location_id) {
            throw ValidationException::withMessages(['code' => __('This code belongs to :branch, but you are counting :location.', [
                'branch' => Branch::find($place->branch_id)->name.' · '.$place->name, 'location' => $doc->location->name,
            ])]);
        }

        return $place;
    }

    /**
     * $place: the area or spot where the counter is ("a:<id>" | "s:<id>", Area::split).
     * A scanned or typed code: serial, inventory number, ERP number, ID or our QR label (its link).
     *
     * @return array{state: string, again: bool, item: StocktakeItem}
     */
    public function scan(Stocktake $doc, string $code, User $by, ?string $place = null): array
    {
        $code = trim($code);
        if ($code === '') {
            throw ValidationException::withMessages(['code' => __('Scan or type a number.')]);
        }

        $matches = preg_match('~/d/([A-Za-z0-9]+)/?$~', $code, $m)
            ? Asset::where('label_token', $m[1])->get()
            : Asset::identifiedBy($code)->get();

        // The same serial may exist for two models: the one registered here wins.
        if ($matches->count() > 1) {
            $here = $matches->filter(fn (Asset $a) => $a->isAt($doc->location_id));
            if ($here->count() !== 1) {
                throw ValidationException::withMessages(['code' => __('Several devices have the number :code. Scan the QR label or the inventory number.', ['code' => $code])]);
            }
            $matches = $here;
        }

        return $this->mark($doc, $matches->first(), Str::limit($code, 97), $by, $place);
    }

    /** Mark a listed device as seen without scanning (e.g. its label can't be read). */
    public function see(Stocktake $doc, StocktakeItem $item, User $by, ?string $place = null): array
    {
        return $this->mark($doc, $item->asset, null, $by, $place);
    }

    /** Take back a scan. */
    public function undo(Stocktake $doc, StocktakeItem $item, User $by): void
    {
        DB::transaction(function () use ($doc, $item, $by) {
            $this->counting($doc, $by);
            $item->expected
                ? $item->update(['scanned_at' => null, 'user_id' => null, 'code' => null, 'area_id' => null, 'spot_id' => null])
                : $item->delete();
        });
    }

    /** Counting is done: an administrator reviews it. */
    public function submit(Stocktake $doc, User $by): void
    {
        DB::transaction(fn () => $this->counting($doc, $by)->update(['status' => Stocktake::REVIEW, 'submitted_at' => now()]));
    }

    /** Back to counting, e.g. to look for the missing devices again. */
    public function reopen(Stocktake $doc): void
    {
        DB::transaction(function () use ($doc) {
            $doc = $this->open($doc);
            $doc->update(['status' => Stocktake::COUNTING, 'submitted_at' => null]);
        });
    }

    /**
     * Fix the results. $move: ids of items registered elsewhere that belong here from now on.
     * $relocate: ids of items whose area or spot becomes the one where they were seen.
     */
    public function finish(Stocktake $doc, array $move, User $by, array $relocate = []): Stocktake
    {
        return DB::transaction(function () use ($doc, $move, $relocate, $by) {
            $doc = $this->open($doc);
            $location = $doc->location;
            $items = $this->items($doc);
            if ($items->whereNotNull('scanned_at')->isEmpty() && $items->isNotEmpty()) {
                throw ValidationException::withMessages(['finish' => __('Nothing has been counted yet.')]);
            }
            $groups = $items->groupBy(fn (StocktakeItem $i) => $i->state($location->id));
            $missing = $groups->get(StocktakeItem::MISSING, collect());

            $results = [];
            foreach ($groups as $state => $group) {
                foreach ($group as $item) {
                    $results[$item->id] = [$state, $item->asset ? Str::limit($item->asset->placeName(), 250) : null];
                }
            }

            // Seen at the branch: the same as an on-site check.
            $misplaced = $groups->get(StocktakeItem::MISPLACED, collect());
            $seen = $groups->get(StocktakeItem::FOUND, collect())->concat($misplaced)->pluck('asset')->where('status', Asset::INSTALLED);
            $this->stock->verify($seen, $by, $doc->code());

            foreach ($misplaced->whereIn('id', $relocate)->groupBy(fn ($i) => $i->area_id.'|'.$i->spot_id) as $group) {
                $this->stock->move($group->pluck('asset'), AssetMovement::RELOCATE, [...$group->first()->only(['area_id', 'spot_id']), 'comment' => $doc->code()], $by);
                foreach ($group as $item) {
                    $results[$item->id][0] = StocktakeItem::RELOCATED;
                }
            }

            foreach ($groups->get(StocktakeItem::ELSEWHERE, collect())->whereIn('id', $move) as $item) {
                $this->stock->placeByCount($item->asset, $location, $by, $doc->code(), $item->only(['area_id', 'spot_id']));
                $results[$item->id][0] = StocktakeItem::MOVED;
            }

            $correction = $missing->isEmpty() ? null : $this->stock->saveCorrection(null, StockCorrection::WRITE_OFF, [
                'date' => today(), 'comment' => __('Inventory count').' '.$doc->code().': '.$location->name,
            ], $missing->map(fn ($i) => ['asset_id' => $i->asset_id, 'reason' => __('Not found in inventory count :code', ['code' => $doc->code()])])->values()->all(), $by);

            foreach ($results as $id => [$result, $place]) {
                DB::table('stocktake_items')->where('id', $id)->update(['result' => $result, 'place' => $place]);
            }
            $doc->update(['status' => Stocktake::FINISHED, 'finished_at' => now(), 'finished_by' => $by->id, 'correction_id' => $correction?->id]);

            return $doc;
        });
    }

    /** A count that is not finished can be deleted: it has changed nothing. */
    public function delete(Stocktake $doc): void
    {
        DB::transaction(fn () => $this->open($doc)->delete());
    }

    /** @return Collection<int, StocktakeItem> with their devices */
    public function items(Stocktake $doc): Collection
    {
        return $doc->items()->with(['asset.product', 'asset.warehouse', 'asset.branch', 'asset.area', 'asset.spot', 'asset.parent', 'user', 'area', 'spot'])->get();
    }

    /** Items by result, in the order of StocktakeItem::RESULTS. */
    public function groups(Stocktake $doc): Collection
    {
        $groups = $this->items($doc)
            ->sortBy([fn ($a, $b) => strcmp((string) $b->scanned_at, (string) $a->scanned_at), fn ($a, $b) => strcmp((string) $a->asset?->product?->name, (string) $b->asset?->product?->name)])
            ->groupBy(fn (StocktakeItem $i) => $i->state($doc->location_id));

        return collect(StocktakeItem::RESULTS)->mapWithKeys(fn ($r) => [$r => $groups->get($r, collect())->values()]);
    }

    private function mark(Stocktake $doc, ?Asset $asset, ?string $code, User $by, ?string $place): array
    {
        return DB::transaction(function () use ($doc, $asset, $code, $by, $place) {
            $this->counting($doc, $by);
            [$areaId, $spotId] = filled($place) ? $this->stock->inside($doc->location_id, Area::split($place)) : [null, null];
            $item = $asset ? $doc->items()->firstOrNew(['asset_id' => $asset->id]) : $doc->items()->firstOrNew(['asset_id' => null, 'code' => $code]);
            $again = $item->scanned_at !== null;
            if (! $again) {
                $item->fill(['scanned_at' => now(), 'user_id' => $by->id, 'code' => $code, 'area_id' => $areaId, 'spot_id' => $spotId])->save();
            } elseif ($areaId && [$item->area_id, $item->spot_id] !== [$areaId, $spotId]) {
                // Scanned again at another place: the last one counts.
                $item->update(['area_id' => $areaId, 'spot_id' => $spotId]);
                $again = false;
            }
            $item->setRelation('asset', $asset);

            return ['state' => $item->state($doc->location_id), 'again' => $again, 'item' => $item];
        });
    }

    /** Locked, still being counted, and within the user's reach. */
    private function counting(Stocktake $doc, User $by): Stocktake
    {
        $this->assertReach($by, $doc->location_id);
        $doc = $this->open($doc);
        if (! $doc->isCounting()) {
            throw ValidationException::withMessages(['code' => __('Counting is closed. An administrator can return it to counting.')]);
        }

        return $doc;
    }

    private function open(Stocktake $doc): Stocktake
    {
        $doc = Stocktake::whereKey($doc->id)->lockForUpdate()->firstOrFail();
        if ($doc->isFinished()) {
            throw ValidationException::withMessages(['finish' => __('This count is already finished.')]);
        }

        return $doc;
    }

    private function assertReach(User $by, string $locationId): void
    {
        abort_if(Visibility::limited($by) && ! in_array($locationId, [...Visibility::branchIds($by), ...Visibility::warehouseIds($by)], true),
            403, __('This is outside your regions or branches.'));
    }
}

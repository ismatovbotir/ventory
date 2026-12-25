<?php

namespace App\Services;

use App\Models\Asset;
use App\Models\AssetMovement;
use App\Models\Product;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Depreciation of devices (decided 2026-12-25): a management figure, not accounting.
 *
 * Straight line: every month a device loses price × rate ÷ 12, from the month after it was put into use
 * (assets.in_use_from: the first install, or typed on the device page; the rule of Uzbekistan's NSBU 5) until nothing
 * is left or it leaves the company (written off, sent back to the supplier). The rate, % per year, is the
 * model's own (products.depreciation_rate) or else its category's, a subcategory falling back to its main
 * category (categories.rate, set by the super admin). Nothing is stored: every figure is counted from the
 * purchase price and the put-into-use date, so a changed rate shows at once.
 */
class Depreciation
{
    /** Statuses of a device the company no longer has: it stops losing value the day it left. */
    public const GONE = [Asset::WRITTEN_OFF, Asset::RETURNED];

    /** % per year for a device, or null when neither its model nor its category has one. */
    public function rate(Asset $asset): ?float
    {
        $product = $asset->product;
        $rate = $product?->depreciation_rate ?? $product?->category?->rate ?? $product?->category?->parent?->rate;

        return $rate === null ? null : (float) $rate;
    }

    /**
     * A device's figures on a day (default today), or null when it can't be counted: no purchase price,
     * not put into use yet, no rate, or a spare part.
     *
     * @return array{price: float, rate: float, from: Carbon, months: int, monthly: float, accumulated: float, residual: float, this_month: float}|null
     */
    public function of(Asset $asset, ?Carbon $on = null, ?Carbon $left = null): ?array
    {
        $rate = $this->rate($asset);
        if ($asset->purchase_price === null || ! $asset->in_use_from || $rate === null || $asset->product?->type === Product::PART) {
            return null;
        }
        $price = (float) $asset->purchase_price;
        $on = ($on ?? today())->copy()->startOfMonth();
        if (in_array($asset->status, self::GONE, true)) {
            $left ??= $this->leftOn(collect([$asset]))->get($asset->id);
        } else {
            $left = null;
        }
        // The last month that counts: the month asked for, or the month the device left if that was earlier.
        $last = $left && $left->copy()->startOfMonth()->lt($on) ? $left->copy()->startOfMonth() : $on;
        $from = $asset->in_use_from->copy()->startOfMonth()->addMonth();
        $months = $last->lt($from) ? 0 : (int) $from->diffInMonths($last) + 1;
        $monthly = round($price * $rate / 100 / 12, 2);
        $accumulated = min($price, round($monthly * $months, 2));
        $before = min($price, round($monthly * max(0, $months - 1), 2));

        return [
            'price' => $price, 'rate' => $rate, 'from' => $from, 'months' => $months, 'monthly' => $monthly,
            'accumulated' => $accumulated, 'residual' => round($price - $accumulated, 2),
            // What the asked month itself took: nothing before the start, after the end or after the device left.
            'this_month' => $last->equalTo($on) && $months > 0 ? round($accumulated - $before, 2) : 0.0,
        ];
    }

    /** @return Collection<string, Carbon> asset id => the day it was written off or sent back */
    public function leftOn(Collection $assets): Collection
    {
        $gone = $assets->filter(fn (Asset $a) => in_array($a->status, self::GONE, true))->pluck('id');

        return $gone->isEmpty() ? collect() : AssetMovement::whereIn('asset_id', $gone)->whereIn('type', ['writeoff', 'to_supplier', 'correction'])
            ->selectRaw('asset_id, max(created_at) as at')->groupBy('asset_id')->pluck('at', 'asset_id')->map(fn ($at) => Carbon::parse($at));
    }

    /**
     * The report for a month: every device the user may see and the company still has, with its figures.
     * Devices that can't be counted come back apart, so the page can say how many and why.
     *
     * @return array{rows: Collection, skipped: Collection, totals: array<string, float>}
     */
    public function report(User $user, Carbon $month): array
    {
        $assets = Asset::visibleTo($user)->whereNotIn('status', [...self::GONE, Asset::FITTED])
            ->whereHas('product', fn ($q) => $q->where('type', Product::EQUIPMENT))
            ->with(['product.category.parent', 'product.brand', 'warehouse', 'branch', 'responsible'])->orderBy('in_use_from')->get();
        $rows = collect();
        $skipped = collect();
        foreach ($assets as $asset) {
            $figures = $this->of($asset, $month);
            $figures ? $rows->push(['asset' => $asset] + $figures) : $skipped->push($asset);
        }

        return ['rows' => $rows, 'skipped' => $skipped, 'totals' => self::sum($rows)];
    }

    /** @return array{count: int, price: float, accumulated: float, residual: float, this_month: float} */
    public static function sum(Collection $rows): array
    {
        return ['count' => $rows->count(), 'price' => (float) $rows->sum('price'), 'accumulated' => (float) $rows->sum('accumulated'),
            'residual' => (float) $rows->sum('residual'), 'this_month' => (float) $rows->sum('this_month')];
    }
}

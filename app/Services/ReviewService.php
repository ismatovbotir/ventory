<?php

namespace App\Services;

use App\Models\Holding;
use App\Models\Sale;
use App\Models\ServiceLink;
use App\Models\SupplierReview;
use App\Models\User;
use App\Support\Tenant;
use Illuminate\Validation\ValidationException;

/** Supplier ratings: who may read, rate and reply. Web and API controllers call this. */
class ReviewService
{
    /** The supplier's page is open to itself, to companies that see it, and to its partners. */
    public function maySee(Holding $supplier, User $by): bool
    {
        $me = $by->holding;

        return $supplier->hasType('supplier') && ($supplier->id === $me->id || Holding::seenBy($me)->whereKey($supplier->id)->exists()
            || ServiceLink::where('holding_id', $me->id)->where('center_holding_id', $supplier->id)->exists());
    }

    /** Only a chain that accepted a sale from this supplier. */
    public function mayRate(Holding $supplier, User $by): bool
    {
        return (bool) $by->holding?->hasType('retail') && $supplier->id !== $by->holding_id
            && Tenant::asSystem(fn () => Sale::where('holding_id', $supplier->id)->where('buyer_holding_id', $by->holding_id)->where('status', Sale::ACCEPTED)->exists());
    }

    /** Rate, or change the chain's rating. */
    public function rate(Holding $supplier, int $stars, ?string $comment, User $by): SupplierReview
    {
        if (! $this->mayRate($supplier, $by)) {
            throw ValidationException::withMessages(['stars' => __('You can rate a supplier after you accept a sale from it.')]);
        }

        return SupplierReview::updateOrCreate(['supplier_holding_id' => $supplier->id, 'holding_id' => $by->holding_id],
            ['stars' => max(1, min(5, $stars)), 'comment' => $comment, 'user_id' => $by->id]);
    }

    /** The supplier answers a rating of itself. */
    public function reply(SupplierReview $review, ?string $text, User $by): SupplierReview
    {
        abort_unless($review->supplier_holding_id === $by->holding_id, 404);
        $review->update(['reply' => $text, 'replied_at' => filled($text) ? now() : null]);

        return $review;
    }
}

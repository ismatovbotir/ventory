<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Collection;

/**
 * A retail chain's rating of a supplier (no tenant scope: other companies read it). Written only through
 * App\Services\ReviewService, which checks the chain bought from the supplier.
 */
class SupplierReview extends Model
{
    use HasUlids;

    protected $fillable = ['supplier_holding_id', 'holding_id', 'stars', 'comment', 'reply', 'replied_at', 'user_id'];

    protected function casts(): array
    {
        return ['stars' => 'integer', 'replied_at' => 'datetime'];
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(Holding::class, 'holding_id');
    }

    /** Average and count per supplier: [holding id => ['avg' => 4.5, 'count' => 2]]. */
    public static function summary(array|Collection $supplierIds): Collection
    {
        return self::whereIn('supplier_holding_id', collect($supplierIds)->all())->selectRaw('supplier_holding_id, avg(stars) as avg, count(*) as n')
            ->groupBy('supplier_holding_id')->get()->mapWithKeys(fn ($r) => [$r->supplier_holding_id => ['avg' => round((float) $r->avg, 1), 'count' => (int) $r->n]]);
    }
}

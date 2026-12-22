<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;

/** A seller the client (holding_id) chose. The seller asks for its clients only through SaleService::clients(). */
class SellerLink extends Model
{
    use BelongsToTenant, HasUlids;

    protected $fillable = ['holding_id', 'seller_holding_id', 'user_id'];
}

<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One message of a support request (reached through the tenant-scoped SupportRequest). */
class SupportMessage extends Model
{
    use HasUlids;

    public const UPDATED_AT = null;

    protected $fillable = ['support_request_id', 'user_id', 'from_admin', 'body'];

    protected function casts(): array
    {
        return ['from_admin' => 'boolean'];
    }

    public function request(): BelongsTo
    {
        return $this->belongsTo(SupportRequest::class, 'support_request_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}

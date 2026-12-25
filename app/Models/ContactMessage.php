<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;

/** A message a guest sent from the public Contacts page. Only the super admin reads it. */
class ContactMessage extends Model
{
    use HasUlids;

    protected $fillable = ['name', 'phone', 'email', 'message', 'locale', 'handled_at', 'handled_by'];

    protected function casts(): array
    {
        return ['handled_at' => 'datetime'];
    }
}

<?php

namespace App\Models;

use App\Models\Concerns\HasTranslatedName;
use Illuminate\Database\Eloquent\Model;

class Role extends Model
{
    use HasTranslatedName;

    public const SUPER_ADMIN = 'super_admin';

    public const OWNER = 'owner';

    public const ADMIN = 'admin';

    public const WAREHOUSE = 'warehouse';

    public const BRANCH = 'branch';

    public const REGIONAL = 'regional';

    public const TECHNICIAN = 'technician';

    public const VIEWER = 'viewer';

    public const PURCHASER = 'purchaser';

    public const SALES = 'sales';

    /** Roles the owner (or an admin) can give to company users. */
    public const COMPANY_ROLES = [self::ADMIN, self::REGIONAL, self::WAREHOUSE, self::BRANCH, self::TECHNICIAN, self::PURCHASER, self::SALES, self::VIEWER];

    protected $fillable = ['key', 'uz', 'ru', 'en'];

    /** Make sure every role from config/ventory.php exists. */
    public static function ensureDefaults(): void
    {
        foreach (config('ventory.roles') as $role) {
            static::updateOrCreate(['key' => $role['key']], $role);
        }
    }

    /** Id of the role with this key, creating the default roles if needed. */
    public static function idFor(string $key): int
    {
        $id = static::where('key', $key)->value('id');

        if (! $id) {
            static::ensureDefaults();
            $id = static::where('key', $key)->value('id');
        }

        return $id;
    }
}

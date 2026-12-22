<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Facades\DB;

/**
 * A tenant: a retail chain, a service center, an equipment seller, or a
 * mix (for example a seller that also repairs). `types` holds one or more of
 * the keys in config/ventory.php → company_types. It can use the panel only
 * after the super admin approves it.
 */
class Holding extends Model
{
    use HasUlids;

    /** Signed up, company profile not sent yet. */
    public const DRAFT = 'draft';

    /** Profile sent, waiting for the super admin. */
    public const PENDING = 'pending';

    /** Approved: full access to the panel. */
    public const ACTIVE = 'active';

    /** Declined by the super admin; the owner can fix the profile and send it again. */
    public const REJECTED = 'rejected';

    protected $fillable = ['name', 'types', 'status', 'approved_at', 'handover_badge', 'hidden', 'telegram_group_id', 'telegram_alerts'];

    protected $attributes = ['handover_badge' => false, 'hidden' => false];

    protected function casts(): array
    {
        return ['approved_at' => 'datetime', 'types' => 'array', 'telegram_alerts' => 'array', 'handover_badge' => 'boolean', 'hidden' => 'boolean'];
    }

    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }

    /** The main legal company, filled in on the company profile page. */
    public function company(): HasOne
    {
        return $this->hasOne(Company::class)->oldestOfMany();
    }

    public function isActive(): bool
    {
        return $this->status === self::ACTIVE;
    }

    /** Approved companies that others may find. */
    public function scopeVisible(Builder $query): void
    {
        $query->where('status', self::ACTIVE)->where('hidden', false);
    }

    /**
     * Other companies this one may find: visible ones, and never a retail chain for a retail chain
     * (chains are competitors). A chain that is also a supplier is still found as a supplier.
     */
    public function scopeSeenBy(Builder $query, Holding $viewer): void
    {
        $query->visible()->whereKeyNot($viewer->id)
            ->when($viewer->hasType('retail'), fn ($q) => $q->whereJsonContains('types', 'supplier'));
    }

    public function scopeOfType(Builder $query, string $type): void
    {
        $query->whereJsonContains('types', $type);
    }

    public function branches(): HasMany
    {
        return $this->hasMany(Branch::class);
    }

    /**
     * Approve the company. The first time, also create its head office
     * branch in the profile's region and city, so the panel starts with one
     * branch (the owner can rename it). One place for web and API.
     */
    public function approve(): void
    {
        DB::transaction(function () {
            $this->update(['status' => self::ACTIVE, 'approved_at' => now()]);

            // Every company has one central warehouse; it serves branches by default.
            $company = $this->company;
            if ($company?->region_id && ! Location::centralFor($this->id)) {
                $central = Warehouse::withoutGlobalScope('tenant')->create([
                    'holding_id' => $this->id,
                    'name' => __('Central warehouse', [], User::whereKey($company->user_id)->value('locale') ?? 'uz'), // the owner's language, not the approver's
                    'region_id' => $company->region_id,
                    'city_id' => $company->city_id,
                    'district' => $company->district,
                    'address' => $company->address,
                    'location' => $company->location,
                    'map_url' => $company->map_url,
                    'is_central' => true,
                    'user_id' => $company->user_id,
                ]);
                Branch::withoutGlobalScope('tenant')->where('holding_id', $this->id)->whereNull('warehouse_id')->update(['warehouse_id' => $central->id]);
            }
        });
    }

    public function hasType(string $type): bool
    {
        return in_array($type, $this->types ?? [], true);
    }

    /**
     * Only retail chains keep stock: devices (units with inventory numbers) and consumables by warehouse. For a supplier
     * models and consumables are products it sells: no stock, receipts or labels; serials are entered only in its sales.
     */
    public function keepsStock(): bool
    {
        return $this->hasType('retail');
    }

    /** Company types in the current language, e.g. "Equipment seller, Service center". */
    public function typeLabel(): string
    {
        return collect($this->types ?? [])
            ->map(fn ($type) => __(config('ventory.company_types.'.$type, $type)))
            ->implode(', ');
    }
}

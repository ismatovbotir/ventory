<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Facades\DB;

/**
 * A tenant: one kind of company (decided 2026-12-22) that manages its equipment and buys. It can use the panel
 * only after the super admin approves it. Selling and service for other companies are asked for separately on
 * Company profile and approved by the super admin too (`sells`, `services`; App\Services\Capabilities).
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

    /** What a company may do for others: Company profile asks, the super admin approves. */
    public const CAPABILITIES = ['sells', 'services'];

    protected $fillable = ['sells', 'sells_note', 'services', 'services_note', 'name', 'types', 'status', 'approved_at', 'handover_badge', 'hidden', 'telegram_group_id', 'telegram_alerts', 'market_from', 'market_paid_until'];

    protected $attributes = ['handover_badge' => false, 'hidden' => false];

    protected function casts(): array
    {
        return ['approved_at' => 'datetime', 'types' => 'array', 'telegram_alerts' => 'array', 'handover_badge' => 'boolean', 'hidden' => 'boolean', 'market_from' => 'date', 'market_paid_until' => 'date'];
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

    /** Other companies this one may find: every visible one but itself (one kind of company, decided 2026-12-22). */
    public function scopeSeenBy(Builder $query, Holding $viewer): void
    {
        $query->visible()->whereKeyNot($viewer->id);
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

    /** Approved to sell: Marketplace, tenders and offers, sale documents. */
    public function sells(): bool
    {
        return $this->sells === self::ACTIVE;
    }

    /** Approved to repair and maintain other companies' equipment. */
    public function services(): bool
    {
        return $this->services === self::ACTIVE;
    }

    /** A supplier for other companies: it sells or gives service (Suppliers, connections, ratings). */
    public function supplies(): bool
    {
        return $this->sells() || $this->services();
    }

    /** Companies approved for a capability (sells, services). */
    public function scopeApprovedFor(Builder $query, string $capability): void
    {
        abort_unless(in_array($capability, self::CAPABILITIES, true), 500);
        $query->where($capability, self::ACTIVE);
    }

    public function hasType(string $type): bool
    {
        // One kind of company (decided 2026-12-22): every company manages its equipment and may also sell,
        // answer tenders and sign service agreements. The roles stay as names in code ("retail" = the buying
        // side, "supplier" = the selling side), so every company has both.
        return array_key_exists($type, config('ventory.company_types'));
    }

    /**
     * Every company keeps stock of its own devices. What it sells are products of its catalog: a sale has no stock,
     * its serials are typed in the sale; a product becomes a device only when received with an inventory number.
     */
    public function keepsStock(): bool
    {
        return true;
    }

    /** Company types in the current language, e.g. "Equipment seller, Service center". */
    public function typeLabel(): string
    {
        return __('Company');
    }
}

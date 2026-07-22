<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ManagedDomain extends Model
{
    use HasFactory;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'store_id',
        'domain_name',
        'registrar_provider',
        'registrar_domain_id',
        'registrar_customer_id',
        'lifecycle_status',
        'expiry_status',
        'is_storefront_ready',
        'auto_renew_enabled',
        'privacy_enabled',
        'activated_at',
        'registration_expires_at',
        'expiring_soon_at',
        'grace_period_ends_at',
        'redemption_ends_at',
        'last_renewed_at',
        'last_renewal_failed_at',
        'last_restored_at',
        'last_synced_at',
        'failure_reason',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_storefront_ready' => 'boolean',
            'auto_renew_enabled' => 'boolean',
            'privacy_enabled' => 'boolean',
            'activated_at' => 'datetime',
            'registration_expires_at' => 'datetime',
            'expiring_soon_at' => 'datetime',
            'grace_period_ends_at' => 'datetime',
            'redemption_ends_at' => 'datetime',
            'last_renewed_at' => 'datetime',
            'last_renewal_failed_at' => 'datetime',
            'last_restored_at' => 'datetime',
            'last_synced_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Store, $this>
     */
    public function store(): BelongsTo
    {
        return $this->belongsTo(Store::class);
    }

    /**
     * @return HasMany<ManagedDomainOrder, $this>
     */
    public function orders(): HasMany
    {
        return $this->hasMany(ManagedDomainOrder::class);
    }

    /**
     * @return HasMany<ManagedDomainContact, $this>
     */
    public function contacts(): HasMany
    {
        return $this->hasMany(ManagedDomainContact::class);
    }

    /**
     * @return HasMany<ManagedDomainDocument, $this>
     */
    public function documents(): HasMany
    {
        return $this->hasMany(ManagedDomainDocument::class);
    }

    /**
     * @return HasMany<ManagedDomainEvent, $this>
     */
    public function events(): HasMany
    {
        return $this->hasMany(ManagedDomainEvent::class);
    }

    /**
     * @return HasMany<ManagedDomainBillingCycle, $this>
     */
    public function billingCycles(): HasMany
    {
        return $this->hasMany(ManagedDomainBillingCycle::class);
    }
}

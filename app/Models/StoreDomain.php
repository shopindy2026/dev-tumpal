<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

class StoreDomain extends Model
{
    use HasFactory;

    public const TYPE_IDENTITY = 'identity';

    public const TYPE_CUSTOM = 'custom';

    public const STATUS_PENDING_DNS = 'pending_dns';

    public const STATUS_PENDING_SSL = 'pending_ssl';

    public const STATUS_ACTIVE = 'active';

    public const STATUS_FAILED = 'failed';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'store_id',
        'hostname',
        'type',
        'managed_domain_id',
        'is_primary',
        'status',
        'is_apex',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_primary' => 'boolean',
            'is_apex' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (self $storeDomain): void {
            if ($storeDomain->managed_domain_id === null) {
                return;
            }

            $managedDomain = ManagedDomain::query()->findOrFail($storeDomain->managed_domain_id);

            if ($storeDomain->store_id !== null && (int) $storeDomain->store_id !== (int) $managedDomain->store_id) {
                throw new LogicException('Managed domains must stay linked to the owning store.');
            }

            $allowedHostnames = [
                $managedDomain->domain_name,
                'www.'.$managedDomain->domain_name,
            ];

            if (! in_array($storeDomain->hostname, $allowedHostnames, true)) {
                throw new LogicException('Managed domains must use the apex or www hostname for the owning managed domain.');
            }

            $storeDomain->forceFill([
                'store_id' => $managedDomain->store_id,
                'type' => self::TYPE_CUSTOM,
                'is_apex' => $storeDomain->hostname === $managedDomain->domain_name,
            ]);
        });
    }

    /**
     * @return BelongsTo<Store, $this>
     */
    public function store(): BelongsTo
    {
        return $this->belongsTo(Store::class);
    }

    /**
     * @return BelongsTo<ManagedDomain, $this>
     */
    public function managedDomain(): BelongsTo
    {
        return $this->belongsTo(ManagedDomain::class);
    }

    public function isIdentityDomain(): bool
    {
        return $this->type === self::TYPE_IDENTITY;
    }

    public function sourceLabel(): string
    {
        if ($this->isIdentityDomain()) {
            return 'Identity domain';
        }

        return $this->managed_domain_id !== null ? 'Purchased through Shopindy' : 'Connected external domain';
    }
}

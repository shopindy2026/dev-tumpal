<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ManagedDomainBillingCycle extends Model
{
    use HasFactory;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'store_id',
        'managed_domain_id',
        'cycle_type',
        'period_start_at',
        'period_end_at',
        'renewal_due_at',
        'reminder_status',
        'billing_status',
        'retry_count',
        'last_retry_at',
        'next_retry_at',
        'closed_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'period_start_at' => 'datetime',
            'period_end_at' => 'datetime',
            'renewal_due_at' => 'datetime',
            'retry_count' => 'integer',
            'last_retry_at' => 'datetime',
            'next_retry_at' => 'datetime',
            'closed_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (self $billingCycle): void {
            if ($billingCycle->managed_domain_id === null) {
                return;
            }

            $managedDomain = ManagedDomain::query()->findOrFail($billingCycle->managed_domain_id);

            $billingCycle->forceFill([
                'store_id' => $managedDomain->store_id,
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
}

<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ManagedDomainOrder extends Model
{
    use HasFactory;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'store_id',
        'managed_domain_id',
        'domain_name',
        'order_type',
        'payment_provider',
        'currency',
        'amount',
        'payment_status',
        'order_status',
        'payment_reference',
        'payment_link_reference',
        'payment_link_url',
        'registrar_invoice_reference',
        'provider_invoice_reference',
        'due_at',
        'completed_at',
        'provider_payload_json',
        'paid_at',
        'failed_at',
        'failure_reason',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'amount' => 'integer',
            'provider_payload_json' => 'array',
            'due_at' => 'datetime',
            'completed_at' => 'datetime',
            'paid_at' => 'datetime',
            'failed_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (self $order): void {
            if ($order->managed_domain_id === null) {
                return;
            }

            $managedDomain = ManagedDomain::query()->findOrFail($order->managed_domain_id);

            $order->forceFill([
                'store_id' => $managedDomain->store_id,
                'domain_name' => $managedDomain->domain_name,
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

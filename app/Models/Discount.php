<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Discount extends Model
{
    use HasFactory;

    public const TYPE_PERCENT = 'percent';

    public const TYPE_FIXED = 'fixed';

    public const STATUS_DRAFT = 'draft';

    public const STATUS_ACTIVE = 'active';

    public const STATUS_INACTIVE = 'inactive';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'store_id',
        'code',
        'type',
        'value',
        'applies_to',
        'minimum_subtotal',
        'usage_limit_total',
        'status',
        'notes',
        'starts_at',
        'ends_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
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
     * @return HasMany<DiscountRedemption, $this>
     */
    public function redemptions(): HasMany
    {
        return $this->hasMany(DiscountRedemption::class);
    }

    public function displayStatusKey(): string
    {
        if ($this->status === self::STATUS_DRAFT) {
            return 'draft';
        }

        if ($this->status === self::STATUS_INACTIVE) {
            return 'inactive';
        }

        if ($this->starts_at?->isFuture()) {
            return 'scheduled';
        }

        if ($this->ends_at?->isPast()) {
            return 'expired';
        }

        return 'active';
    }

    public function displayStatusLabel(): string
    {
        return match ($this->displayStatusKey()) {
            'draft' => __('Draft'),
            'scheduled' => __('Scheduled'),
            'inactive' => __('Inactive'),
            'expired' => __('Expired'),
            default => __('Active'),
        };
    }

    public function displayStatusColor(): string
    {
        return match ($this->displayStatusKey()) {
            'active' => 'success',
            'scheduled' => 'warning',
            'expired' => 'gray',
            'inactive' => 'gray',
            default => 'gray',
        };
    }

    public function typeLabel(): string
    {
        return $this->type === self::TYPE_PERCENT ? __('Percent') : __('Fixed amount');
    }

    public function valueLabel(): string
    {
        return $this->type === self::TYPE_PERCENT
            ? $this->value.'%'
            : 'IDR '.number_format((int) $this->value);
    }

    public function usageSummaryLabel(): string
    {
        $used = (int) ($this->redemptions_count ?? $this->redemptions()->count());

        if ($this->usage_limit_total === null) {
            return __('No limit');
        }

        return $used.' / '.$this->usage_limit_total;
    }
}

<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StoreRiskState extends Model
{
    use HasFactory;

    public const LEVEL_LOW = 'low';
    public const LEVEL_MEDIUM = 'medium';
    public const LEVEL_HIGH = 'high';

    public const STATE_MONITORING = 'monitoring';
    public const STATE_RESTRICTED = 'restricted';
    public const STATE_CHECKOUT_BLOCKED = 'checkout_blocked';
    public const STATE_SUSPENDED = 'suspended';

    protected $fillable = [
        'store_id',
        'score',
        'risk_level',
        'operator_state',
        'last_flagged_at',
        'last_reviewed_at',
        'last_reviewed_by',
    ];

    protected function casts(): array
    {
        return [
            'last_flagged_at' => 'datetime',
            'last_reviewed_at' => 'datetime',
        ];
    }

    public function store(): BelongsTo
    {
        return $this->belongsTo(Store::class);
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'last_reviewed_by');
    }

    public function riskLevelLabel(): string
    {
        return ucfirst((string) $this->risk_level);
    }

    public function riskLevelColor(): string
    {
        return match ((string) $this->risk_level) {
            self::LEVEL_HIGH => 'danger',
            self::LEVEL_MEDIUM => 'warning',
            default => 'success',
        };
    }

    public function operatorStateLabel(): string
    {
        return match ((string) $this->operator_state) {
            self::STATE_CHECKOUT_BLOCKED => 'Checkout blocked',
            self::STATE_SUSPENDED => 'Suspended',
            self::STATE_RESTRICTED => 'Restricted',
            default => 'Monitoring',
        };
    }

    public function operatorStateColor(): string
    {
        return match ((string) $this->operator_state) {
            self::STATE_SUSPENDED => 'danger',
            self::STATE_CHECKOUT_BLOCKED => 'warning',
            self::STATE_RESTRICTED => 'gray',
            default => 'success',
        };
    }
}

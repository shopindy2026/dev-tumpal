<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StoreRiskAction extends Model
{
    use HasFactory;

    protected $fillable = [
        'store_id',
        'actor_id',
        'action',
        'old_operator_state',
        'new_operator_state',
        'reason',
        'context_json',
    ];

    protected function casts(): array
    {
        return [
            'context_json' => 'array',
        ];
    }

    public function store(): BelongsTo
    {
        return $this->belongsTo(Store::class);
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id');
    }

    public function actionLabel(): string
    {
        return match ((string) $this->action) {
            'set_monitoring' => 'Set to monitoring',
            'checkout_blocked' => 'Checkout blocked',
            'suspended' => 'Store suspended',
            default => ucfirst(str_replace('_', ' ', (string) $this->action)),
        };
    }
}

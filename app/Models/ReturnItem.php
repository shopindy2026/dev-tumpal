<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ReturnItem extends Model
{
    use HasFactory;

    protected $fillable = [
        'return_id',
        'order_item_id',
        'quantity',
        'reason',
        'notes',
        'restock_to_sellable',
        'processed_at',
    ];

    protected function casts(): array
    {
        return [
            'restock_to_sellable' => 'boolean',
            'processed_at' => 'datetime',
        ];
    }

    public function returnRecord(): BelongsTo
    {
        return $this->belongsTo(OrderReturn::class, 'return_id');
    }

    public function orderItem(): BelongsTo
    {
        return $this->belongsTo(OrderItem::class);
    }
}

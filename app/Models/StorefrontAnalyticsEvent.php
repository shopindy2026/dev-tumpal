<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StorefrontAnalyticsEvent extends Model
{
    public const UPDATED_AT = null;

    public const CREATED_AT = null;

    /** @var list<string> */
    protected $fillable = [
        'store_id',
        'visitor_hash',
        'event_type',
        'subject_id',
        'event_key',
        'occurred_at',
    ];

    /** @var list<string> */
    protected $hidden = [
        'visitor_hash',
        'event_key',
    ];

    protected function casts(): array
    {
        return [
            'occurred_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Store, $this> */
    public function store(): BelongsTo
    {
        return $this->belongsTo(Store::class);
    }
}

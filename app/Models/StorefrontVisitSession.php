<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class StorefrontVisitSession extends Model
{
    public $timestamps = false;

    /** @var list<string> */
    protected $fillable = [
        'store_id',
        'visitor_hash',
        'session_key',
        'started_at',
        'last_seen_at',
    ];

    /** @var list<string> */
    protected $hidden = [
        'visitor_hash',
        'session_key',
    ];

    protected function casts(): array
    {
        return [
            'started_at' => 'datetime',
            'last_seen_at' => 'datetime',
        ];
    }
}

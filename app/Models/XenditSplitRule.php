<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class XenditSplitRule extends Model
{
    use HasFactory;

    public const PROVIDER_NAME_XENDIT = 'xendit';

    public const DESTINATION_MODE_PLATFORM = 'platform';

    public const STATUS_READY = 'ready';
    public const STATUS_PENDING_SYNC = 'pending_sync';
    public const STATUS_SYNC_FAILED = 'sync_failed';

    public const SYNC_STATUS_READY = self::STATUS_READY;
    public const SYNC_STATUS_PENDING_SYNC = self::STATUS_PENDING_SYNC;
    public const SYNC_STATUS_SYNC_FAILED = self::STATUS_SYNC_FAILED;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'provider_name',
        'environment_key',
        'method_code',
        'commission_percent',
        'currency',
        'destination_mode',
        'provider_split_rule_id',
        'sync_status',
        'last_synced_at',
        'last_error_message',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'commission_percent' => 'decimal:2',
            'last_synced_at' => 'datetime',
        ];
    }
}

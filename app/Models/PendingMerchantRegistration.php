<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PendingMerchantRegistration extends Model
{
    protected $fillable = [
        'public_token',
        'email',
        'name',
        'store_name',
        'password_hash',
        'verification_code_hash',
        'owner_token_hash',
        'attempt_count',
        'resend_count',
        'verification_code_expires_at',
        'last_code_sent_at',
        'terms_accepted_at',
        'expires_at',
    ];

    protected $hidden = [
        'password_hash',
        'verification_code_hash',
        'owner_token_hash',
    ];

    protected function casts(): array
    {
        return [
            'attempt_count' => 'integer',
            'resend_count' => 'integer',
            'verification_code_expires_at' => 'immutable_datetime',
            'last_code_sent_at' => 'immutable_datetime',
            'terms_accepted_at' => 'immutable_datetime',
            'expires_at' => 'immutable_datetime',
        ];
    }
}

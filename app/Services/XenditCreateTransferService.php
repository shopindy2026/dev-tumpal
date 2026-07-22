<?php

namespace App\Services;

class XenditCreateTransferService
{
    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    public function create(array $payload): array
    {
        return [
            'status' => 'deferred',
            'payload' => $payload,
        ];
    }
}

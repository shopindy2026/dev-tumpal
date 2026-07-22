<?php

namespace App\Services\Platform;

use App\Models\Store;
use App\Models\StoreRiskNote;
use App\Models\StoreRiskState;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class StoreRiskNoteService
{
    public function __construct(
        private readonly PlatformAuditService $platformAuditService,
    ) {
    }

    public function add(Store $store, User $actor, string $body): StoreRiskNote
    {
        $body = trim($body);

        if ($body === '') {
            throw ValidationException::withMessages([
                'note_body' => 'A note is required.',
            ]);
        }

        return DB::transaction(function () use ($store, $actor, $body): StoreRiskNote {
            $note = StoreRiskNote::query()->create([
                'store_id' => $store->id,
                'author_id' => $actor->id,
                'body' => $body,
            ]);

            StoreRiskState::query()->updateOrCreate(
                ['store_id' => $store->id],
                [
                    'last_reviewed_at' => now(),
                    'last_reviewed_by' => $actor->id,
                ],
            );

            $this->platformAuditService->logRiskNoteAdded($store, $actor, [
                'note_id' => $note->id,
                'body' => $body,
            ]);

            return $note;
        });
    }
}

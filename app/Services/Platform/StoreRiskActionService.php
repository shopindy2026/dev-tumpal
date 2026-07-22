<?php

namespace App\Services\Platform;

use App\Models\Store;
use App\Models\StoreRiskAction;
use App\Models\StoreRiskState;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class StoreRiskActionService
{
    public function __construct(
        private readonly StoreRiskReviewService $storeRiskReviewService,
        private readonly PlatformAuditService $platformAuditService,
    ) {
    }

    /**
     * @return array{changed:bool,state:StoreRiskState,action:?StoreRiskAction}
     */
    public function apply(Store $store, User $actor, string $action, ?string $reason = null): array
    {
        $state = $this->storeRiskReviewService->refreshStore($store, $actor);
        $reason = filled($reason) ? trim((string) $reason) : null;
        $targetState = match ($action) {
            'monitoring' => StoreRiskState::STATE_MONITORING,
            'checkout_blocked' => StoreRiskState::STATE_CHECKOUT_BLOCKED,
            'suspended' => StoreRiskState::STATE_SUSPENDED,
            default => throw ValidationException::withMessages([
                'action' => 'This risk action is not supported.',
            ]),
        };

        if (in_array($targetState, [StoreRiskState::STATE_CHECKOUT_BLOCKED, StoreRiskState::STATE_SUSPENDED], true) && blank($reason)) {
            throw ValidationException::withMessages([
                'reason' => 'A reason is required for this risk action.',
            ]);
        }

        if ($state->operator_state === $targetState) {
            return [
                'changed' => false,
                'state' => $state,
                'action' => null,
            ];
        }

        if ($state->operator_state === StoreRiskState::STATE_SUSPENDED && $targetState === StoreRiskState::STATE_CHECKOUT_BLOCKED) {
            throw ValidationException::withMessages([
                'action' => 'Suspended stores must be restored to monitoring before checkout-only blocking can be applied.',
            ]);
        }

        return DB::transaction(function () use ($store, $actor, $state, $reason, $targetState, $action): array {
            $previousStoreStatus = $store->status;

            if ($targetState === StoreRiskState::STATE_SUSPENDED) {
                $store->status = 'suspended';
                $store->save();
            }

            if ($targetState === StoreRiskState::STATE_MONITORING && $state->operator_state === StoreRiskState::STATE_SUSPENDED) {
                $restorableStatus = $this->restorableStoreStatus($store);

                if ($restorableStatus === null) {
                    throw ValidationException::withMessages([
                        'action' => 'This store was suspended outside the risk controls flow and cannot be restored from here.',
                    ]);
                }

                $store->status = $restorableStatus;
                $store->save();
            }

            $oldOperatorState = $state->operator_state;
            $state->operator_state = $targetState;
            $state->last_reviewed_at = now();
            $state->last_reviewed_by = $actor->id;
            $state->save();

            $riskAction = StoreRiskAction::query()->create([
                'store_id' => $store->id,
                'actor_id' => $actor->id,
                'action' => $targetState === StoreRiskState::STATE_MONITORING ? 'set_monitoring' : $targetState,
                'old_operator_state' => $oldOperatorState,
                'new_operator_state' => $targetState,
                'reason' => $reason,
                'context_json' => [
                    'request_action' => $action,
                    'previous_store_status' => $previousStoreStatus !== 'suspended' ? $previousStoreStatus : null,
                    'new_store_status' => $store->status,
                ],
            ]);

            $this->platformAuditService->logRiskOperatorStateUpdated($store, $actor, [
                'old_operator_state' => $oldOperatorState,
                'new_operator_state' => $targetState,
                'reason' => $reason,
                'old_store_status' => $previousStoreStatus,
                'new_store_status' => $store->status,
                'risk_action_id' => $riskAction->id,
            ]);

            return [
                'changed' => true,
                'state' => $state->fresh(['reviewer']) ?? $state,
                'action' => $riskAction,
            ];
        });
    }

    private function restorableStoreStatus(Store $store): ?string
    {
        $latestSuspendAction = StoreRiskAction::query()
            ->where('store_id', $store->id)
            ->where('new_operator_state', StoreRiskState::STATE_SUSPENDED)
            ->latest('created_at')
            ->first();

        $previousStoreStatus = data_get($latestSuspendAction?->context_json, 'previous_store_status');

        return filled($previousStoreStatus) ? (string) $previousStoreStatus : null;
    }
}

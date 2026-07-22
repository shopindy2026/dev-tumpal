<?php

namespace App\Services;

use App\Jobs\SubmitManagedDomainRegistrationJob;
use App\Jobs\SubmitManagedDomainRenewalJob;
use App\Models\ManagedDomainOrder;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class FinalizeManagedDomainOrderPaymentService
{
    public function finalize(ManagedDomainOrder $order, array $providerPayload = []): ManagedDomainOrder
    {
        return DB::transaction(function () use ($order, $providerPayload): ManagedDomainOrder {
            /** @var ManagedDomainOrder $lockedOrder */
            $lockedOrder = ManagedDomainOrder::query()
                ->with('managedDomain')
                ->whereKey($order->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($lockedOrder->managedDomain === null) {
                throw new \RuntimeException('Managed domain orders must be linked to a managed domain before payment finalization.');
            }

            if ($lockedOrder->payment_status === 'paid') {
                return $lockedOrder;
            }

            if (! $this->matchesActivePaymentLink($lockedOrder, $providerPayload)) {
                return $lockedOrder;
            }

            $paidAt = $this->paidAt($providerPayload);

            $lockedOrder->forceFill([
                'payment_status' => 'paid',
                'order_status' => 'paid',
                'paid_at' => $paidAt,
                'payment_link_reference' => Arr::get($providerPayload, 'provider_payment_request_id', $lockedOrder->payment_link_reference),
                'provider_payload_json' => array_merge($lockedOrder->provider_payload_json ?? [], [
                    'payment_finalize_payload' => $providerPayload,
                ]),
            ])->save();

            if ($lockedOrder->order_type === 'initial_purchase') {
                $lockedOrder->managedDomain->forceFill([
                    'lifecycle_status' => 'pending_registration',
                ])->save();
            }

            $this->dispatchSubmissionJob($lockedOrder);

            return $lockedOrder->fresh('managedDomain');
        });
    }

    private function matchesActivePaymentLink(ManagedDomainOrder $order, array $providerPayload): bool
    {
        $providerPaymentRequestId = Arr::get($providerPayload, 'provider_payment_request_id')
            ?? Arr::get($providerPayload, 'provider_payload.data.payment_request_id');
        $referenceId = Arr::get($providerPayload, 'provider_payload.data.reference_id');
        $storedReferenceId = (string) data_get($order->provider_payload_json, 'request_payload.reference_id');
        $checkedIdentifier = false;

        if (filled($providerPaymentRequestId)) {
            $checkedIdentifier = true;

            if ((string) $order->payment_link_reference !== (string) $providerPaymentRequestId) {
                return false;
            }
        }

        if (filled($referenceId) && (blank($providerPaymentRequestId) || $storedReferenceId !== '')) {
            $checkedIdentifier = true;

            if ($storedReferenceId !== (string) $referenceId) {
                return false;
            }
        }

        return $checkedIdentifier;
    }

    private function paidAt(array $providerPayload): Carbon
    {
        $paidAt = Arr::get($providerPayload, 'paid_at')
            ?? Arr::get($providerPayload, 'provider_payload.data.updated')
            ?? Arr::get($providerPayload, 'provider_payload.updated');

        return filled($paidAt) ? Carbon::parse((string) $paidAt) : now();
    }

    private function dispatchSubmissionJob(ManagedDomainOrder $order): void
    {
        match ($order->order_type) {
            'renewal', 'restore' => SubmitManagedDomainRenewalJob::dispatch($order->id)->afterCommit(),
            default => SubmitManagedDomainRegistrationJob::dispatch($order->id)->afterCommit(),
        };
    }
}

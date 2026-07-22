<?php

namespace App\Services;

use App\Contracts\RegistrarGateway;
use App\Models\ManagedDomain;
use App\Models\ManagedDomainOrder;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;

class ManagedDomainRenewalService
{
    private const STALE_SUBMISSION_WINDOW_MINUTES = 5;

    public function __construct(
        private readonly RegistrarGateway $gateway,
        private readonly EnqueueDomainNotificationOutboxService $enqueueDomainNotificationOutboxService,
    ) {}

    public function submit(ManagedDomainOrder $order): ManagedDomainOrder
    {
        /** @var array{order: ManagedDomainOrder, domain: ManagedDomain, payload: array<string, mixed>, stale_submission: bool} $prepared */
        $prepared = DB::transaction(function () use ($order): array {
            /** @var ManagedDomainOrder $lockedOrder */
            $lockedOrder = ManagedDomainOrder::query()
                ->with('managedDomain')
                ->whereKey($order->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($lockedOrder->managedDomain === null) {
                throw new \RuntimeException('Managed domain renewal orders must be linked to a managed domain before submission.');
            }

            if (! in_array($lockedOrder->order_type, ['renewal', 'restore'], true)) {
                throw new \RuntimeException('Managed domain renewal submission only supports renewal or restore orders.');
            }

            if ($lockedOrder->completed_at !== null) {
                return [
                    'order' => $lockedOrder->fresh('managedDomain'),
                    'domain' => $lockedOrder->managedDomain,
                    'payload' => [],
                    'stale_submission' => false,
                ];
            }

            if ($this->hasActiveSubmissionAttempt($lockedOrder)) {
                return [
                    'order' => $lockedOrder->fresh('managedDomain'),
                    'domain' => $lockedOrder->managedDomain,
                    'payload' => [],
                    'stale_submission' => false,
                ];
            }

            if ($this->hasStaleSubmissionAttempt($lockedOrder)) {
                return [
                    'order' => $lockedOrder->fresh('managedDomain'),
                    'domain' => $lockedOrder->managedDomain,
                    'payload' => [],
                    'stale_submission' => true,
                ];
            }

            if ($lockedOrder->payment_status !== 'paid') {
                throw new \RuntimeException('Managed domain renewal submission can only run after payment is confirmed.');
            }

            if ($lockedOrder->order_status === 'failed') {
                throw new \RuntimeException('Managed domain renewal submission requires reconciliation before retry.');
            }

            if (! in_array($lockedOrder->order_status, ['paid', 'submitting'], true)) {
                throw new \RuntimeException('Managed domain renewal submission can only run after payment is confirmed.');
            }

            $managedDomain = $lockedOrder->managedDomain;

            if (! filled($managedDomain->registrar_domain_id)) {
                throw new \RuntimeException('Managed domain renewal submission requires an existing registrar domain id.');
            }

            $payload = [
                'domain_id' => $managedDomain->registrar_domain_id,
                'domain_name' => $managedDomain->domain_name,
                'customer_id' => $managedDomain->registrar_customer_id,
                'order_reference' => 'managed-domain-order-'.$lockedOrder->id,
            ];

            $lockedOrder->forceFill([
                'order_status' => 'submitting',
                'failure_reason' => null,
                'failed_at' => null,
                'provider_payload_json' => array_merge($lockedOrder->provider_payload_json ?? [], [
                    'renewal_submission_payload' => $payload,
                ]),
            ])->save();

            return [
                'order' => $lockedOrder->fresh('managedDomain'),
                'domain' => $managedDomain,
                'payload' => $payload,
                'stale_submission' => false,
            ];
        });

        if ($prepared['stale_submission']) {
            $this->recordStaleSubmissionFailure($prepared['order'], $prepared['domain']);

            $freshOrder = $prepared['order']->fresh('managedDomain');

            if ($freshOrder instanceof ManagedDomainOrder && $freshOrder->completed_at !== null) {
                return $freshOrder;
            }

            throw new \RuntimeException('Managed domain renewal submission timed out and requires reconciliation before retry.');
        }

        if ($prepared['payload'] === []) {
            return $prepared['order'];
        }

        $managedDomainOrder = $prepared['order'];
        $managedDomain = $prepared['domain'];
        $payload = $prepared['payload'];

        try {
            $result = match ($managedDomainOrder->order_type) {
                'restore' => $this->gateway->restoreDomain($payload),
                default => $this->gateway->renewDomain($payload),
            };
        } catch (\Throwable $throwable) {
            $this->recordSubmissionFailure($managedDomainOrder, $managedDomain, $throwable);

            throw $throwable;
        }

        $providerInvoiceReference = (string) Arr::get(
            $result,
            'invoice_id',
            Arr::get($result, 'reference_id', Arr::get($result, 'id', ''))
        );

        return DB::transaction(function () use ($managedDomainOrder, $managedDomain, $result, $providerInvoiceReference): ManagedDomainOrder {
            /** @var ManagedDomainOrder $lockedOrder */
            $lockedOrder = ManagedDomainOrder::query()
                ->whereKey($managedDomainOrder->id)
                ->lockForUpdate()
                ->firstOrFail();

            /** @var ManagedDomain $lockedManagedDomain */
            $lockedManagedDomain = ManagedDomain::query()
                ->whereKey($managedDomain->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($lockedOrder->completed_at !== null) {
                return $lockedOrder->fresh('managedDomain');
            }

            $lockedOrder->forceFill([
                'order_status' => 'completed',
                'completed_at' => now(),
                'provider_invoice_reference' => $providerInvoiceReference !== '' ? $providerInvoiceReference : $lockedOrder->provider_invoice_reference,
                'provider_payload_json' => array_merge($lockedOrder->provider_payload_json ?? [], [
                    'renewal_submission_response' => $result,
                ]),
                'failure_reason' => null,
                'failed_at' => null,
            ])->save();

            $lockedManagedDomain->forceFill([
                'last_renewed_at' => $lockedOrder->order_type === 'renewal' ? now() : $lockedManagedDomain->last_renewed_at,
                'last_restored_at' => $lockedOrder->order_type === 'restore' ? now() : $lockedManagedDomain->last_restored_at,
                'last_synced_at' => now(),
                'failure_reason' => null,
            ])->save();

            return $lockedOrder->fresh('managedDomain');
        });
    }

    private function recordSubmissionFailure(ManagedDomainOrder $order, ManagedDomain $managedDomain, \Throwable $throwable): void
    {
        $shouldEnqueueNotification = DB::transaction(function () use ($order, $managedDomain, $throwable): bool {
            /** @var ManagedDomainOrder $lockedOrder */
            $lockedOrder = ManagedDomainOrder::query()
                ->whereKey($order->id)
                ->lockForUpdate()
                ->firstOrFail();

            /** @var ManagedDomain $lockedManagedDomain */
            $lockedManagedDomain = ManagedDomain::query()
                ->whereKey($managedDomain->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($lockedOrder->completed_at !== null || $lockedOrder->order_status !== 'submitting') {
                return false;
            }

            $safeFailureReason = $this->safeSubmissionFailureReason($lockedOrder);

            $lockedOrder->forceFill([
                'order_status' => 'failed',
                'failed_at' => now(),
                'failure_reason' => $safeFailureReason,
                'provider_payload_json' => array_merge($lockedOrder->provider_payload_json ?? [], [
                    'renewal_submission_failure' => [
                        'exception_class' => $throwable::class,
                        'message' => $throwable->getMessage(),
                        'occurred_at' => now()->toIso8601String(),
                    ],
                ]),
            ])->save();

            $lockedManagedDomain->forceFill([
                'failure_reason' => $safeFailureReason,
                'last_renewal_failed_at' => $lockedOrder->order_type === 'renewal' ? now() : $lockedManagedDomain->last_renewal_failed_at,
                'last_synced_at' => now(),
            ])->save();

            return true;
        });

        if (! $shouldEnqueueNotification) {
            return;
        }

        $this->enqueueDomainNotificationOutboxService->renewalFailed(
            $order->fresh(['managedDomain']),
            $this->safeSubmissionNextStep($order),
        );
    }

    private function hasActiveSubmissionAttempt(ManagedDomainOrder $order): bool
    {
        if ($order->order_status !== 'submitting' || $order->updated_at === null) {
            return false;
        }

        return $order->updated_at->greaterThan(now()->subMinutes(self::STALE_SUBMISSION_WINDOW_MINUTES));
    }

    private function hasStaleSubmissionAttempt(ManagedDomainOrder $order): bool
    {
        if ($order->order_status !== 'submitting' || $order->updated_at === null) {
            return false;
        }

        return ! $this->hasActiveSubmissionAttempt($order);
    }

    private function recordStaleSubmissionFailure(ManagedDomainOrder $order, ManagedDomain $managedDomain): void
    {
        $shouldEnqueueNotification = DB::transaction(function () use ($order, $managedDomain): bool {
            /** @var ManagedDomainOrder $lockedOrder */
            $lockedOrder = ManagedDomainOrder::query()
                ->whereKey($order->id)
                ->lockForUpdate()
                ->firstOrFail();

            /** @var ManagedDomain $lockedManagedDomain */
            $lockedManagedDomain = ManagedDomain::query()
                ->whereKey($managedDomain->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($lockedOrder->order_status !== 'submitting' || $lockedOrder->completed_at !== null) {
                return false;
            }

            $failureReason = 'Managed domain renewal submission timed out and requires reconciliation before retry.';

            $lockedOrder->forceFill([
                'order_status' => 'failed',
                'failed_at' => now(),
                'failure_reason' => $failureReason,
            ])->save();

            $lockedManagedDomain->forceFill([
                'failure_reason' => $failureReason,
                'last_renewal_failed_at' => $lockedOrder->order_type === 'renewal' ? now() : $lockedManagedDomain->last_renewal_failed_at,
                'last_synced_at' => now(),
            ])->save();

            return true;
        });

        if (! $shouldEnqueueNotification) {
            return;
        }

        $this->enqueueDomainNotificationOutboxService->renewalFailed(
            $order->fresh(['managedDomain']),
            'Review the registrar submission before retrying the renewal.',
        );
    }

    private function safeSubmissionFailureReason(ManagedDomainOrder $order): string
    {
        return match ($order->order_type) {
            'restore' => 'Managed domain restore submission failed.',
            default => 'Managed domain renewal submission failed.',
        };
    }

    private function safeSubmissionNextStep(ManagedDomainOrder $order): string
    {
        return match ($order->order_type) {
            'restore' => 'Review the registrar response and retry the restore submission.',
            default => 'Review the registrar response and retry the renewal submission.',
        };
    }
}

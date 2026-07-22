<?php

namespace App\Services;

use App\Contracts\RegistrarGateway;
use App\Models\ManagedDomain;
use App\Models\ManagedDomainContact;
use App\Models\ManagedDomainOrder;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;

class ManagedDomainRegistrationService
{
    private const STALE_SUBMISSION_WINDOW_MINUTES = 10;

    public function __construct(
        private readonly RegistrarGateway $gateway,
    ) {}

    public function submit(ManagedDomainOrder $order): ManagedDomain
    {
        /** @var array{order: ManagedDomainOrder, domain: ManagedDomain, registrant: ManagedDomainContact, active_submission: bool} $prepared */
        $prepared = DB::transaction(function () use ($order): array {
            /** @var ManagedDomainOrder $lockedOrder */
            $lockedOrder = ManagedDomainOrder::query()
                ->with([
                    'managedDomain.contacts',
                    'managedDomain.documents',
                ])
                ->whereKey($order->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($lockedOrder->managedDomain === null) {
                throw new \RuntimeException('Managed domain orders must be linked to a managed domain before registration submission.');
            }

            /** @var ManagedDomain $managedDomain */
            $managedDomain = ManagedDomain::query()
                ->whereKey($lockedOrder->managedDomain->id)
                ->lockForUpdate()
                ->firstOrFail();

            if (filled($managedDomain->registrar_domain_id) && $managedDomain->lifecycle_status !== 'pending_registration') {
                return [
                    'order' => $lockedOrder->fresh('managedDomain.contacts', 'managedDomain.documents'),
                    'domain' => $managedDomain->fresh(),
                    'registrant' => $lockedOrder->managedDomain->contacts->firstWhere('contact_type', 'registrant'),
                    'active_submission' => true,
                ];
            }

            if ($this->hasActiveSubmissionAttempt($lockedOrder)) {
                return [
                    'order' => $lockedOrder->fresh('managedDomain.contacts', 'managedDomain.documents'),
                    'domain' => $managedDomain->fresh(),
                    'registrant' => $lockedOrder->managedDomain->contacts->firstWhere('contact_type', 'registrant'),
                    'active_submission' => true,
                ];
            }

            if ($lockedOrder->payment_status !== 'paid' || ! in_array($lockedOrder->order_status, ['paid', 'submitting'], true)) {
                throw new \RuntimeException('Managed domain registration can only be submitted after payment is confirmed.');
            }

            $registrant = $lockedOrder->managedDomain->contacts
                ->firstWhere('contact_type', 'registrant');

            if (! $registrant instanceof ManagedDomainContact) {
                throw new \RuntimeException('Managed domain registration requires a registrant contact.');
            }

            $lockedOrder->forceFill([
                'order_status' => 'submitting',
                'failed_at' => null,
                'failure_reason' => null,
                'provider_payload_json' => array_merge($lockedOrder->provider_payload_json ?? [], [
                    'registration_submission_started_at' => now()->toIso8601String(),
                ]),
            ])->save();

            $managedDomain->forceFill([
                'lifecycle_status' => 'pending_registration',
                'failure_reason' => null,
            ])->save();

            return [
                'order' => $lockedOrder->fresh('managedDomain.contacts', 'managedDomain.documents'),
                'domain' => $managedDomain->fresh(),
                'registrant' => $registrant->fresh(),
                'active_submission' => false,
            ];
        });

        if ($prepared['active_submission']) {
            return $prepared['domain']->fresh();
        }

        $managedDomainOrder = $prepared['order'];
        $managedDomain = $managedDomainOrder->managedDomain;

        if (! $managedDomain instanceof ManagedDomain) {
            throw new \RuntimeException('Managed domain orders must be linked to a managed domain before registration submission.');
        }

        $registrant = $managedDomain->contacts->firstWhere('contact_type', 'registrant');

        if (! $registrant instanceof ManagedDomainContact) {
            throw new \RuntimeException('Managed domain registration requires a registrant contact.');
        }

        $registrantPayload = [
            'name' => $registrant->full_name,
            'email' => $registrant->email,
            'phone' => $registrant->phone,
            'company_name' => $registrant->company_name,
            'country_code' => $registrant->country_code,
            'address_line_1' => $registrant->address_line_1,
            'address_line_2' => $registrant->address_line_2,
            'city' => $registrant->city,
            'province' => $registrant->province,
            'postal_code' => $registrant->postal_code,
            'identity_document_type' => $registrant->identity_document_type,
            'identity_document_number' => $registrant->identity_document_number,
            'metadata' => $registrant->metadata,
        ];

        $customerId = filled($managedDomain->registrar_customer_id)
            ? (string) $managedDomain->registrar_customer_id
            : $this->gateway->createCustomer($registrantPayload);

        $this->recordCustomerId($managedDomain, $customerId);

        $contactId = filled($registrant->registrar_contact_id)
            ? (string) $registrant->registrar_contact_id
            : $this->gateway->createContact($customerId, $registrantPayload);

        $this->recordContactId($registrant, $contactId);

        foreach ($managedDomain->documents as $document) {
            $this->gateway->uploadDomainDocument(
                domainName: $managedDomain->domain_name,
                documentType: $document->document_type,
                storagePath: $document->storage_path,
            );
        }

        $result = $this->gateway->registerDomain([
            'domain_name' => $managedDomain->domain_name,
            'customer_reference' => $customerId,
            'contact_reference' => $contactId,
            'order_reference' => 'managed-domain-order-'.$managedDomainOrder->id,
        ]);

        return DB::transaction(function () use ($managedDomainOrder, $managedDomain, $result, $customerId, $contactId, $registrant): ManagedDomain {
            /** @var ManagedDomain $lockedManagedDomain */
            $lockedManagedDomain = ManagedDomain::query()
                ->whereKey($managedDomain->id)
                ->lockForUpdate()
                ->firstOrFail();

            /** @var ManagedDomainOrder $lockedOrder */
            $lockedOrder = ManagedDomainOrder::query()
                ->whereKey($managedDomainOrder->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($lockedOrder->completed_at !== null) {
                return $lockedManagedDomain->fresh();
            }

            $lockedManagedDomain->forceFill([
                'registrar_domain_id' => (string) data_get($result, 'domain_id', data_get($result, 'id', $lockedManagedDomain->registrar_domain_id)),
                'registrar_customer_id' => $customerId,
                'registrar_provider' => 'resellercamp',
                'lifecycle_status' => 'pending_review',
                'last_synced_at' => now(),
                'failure_reason' => null,
            ])->save();

            $lockedOrder->forceFill([
                'order_status' => 'completed',
                'completed_at' => now(),
                'provider_invoice_reference' => (string) Arr::get($result, 'invoice_id', Arr::get($result, 'reference_id', $lockedOrder->provider_invoice_reference)),
                'provider_payload_json' => array_merge($lockedOrder->provider_payload_json ?? [], [
                    'registration_submission_response' => $result,
                ]),
                'failure_reason' => null,
                'failed_at' => null,
            ])->save();

            $registrant->forceFill([
                'registrar_contact_id' => $contactId,
            ])->save();

            return $lockedManagedDomain->fresh();
        });
    }

    private function hasActiveSubmissionAttempt(ManagedDomainOrder $order): bool
    {
        return $order->order_status === 'submitting'
            && $order->updated_at !== null
            && $order->updated_at->gt(now()->subMinutes(self::STALE_SUBMISSION_WINDOW_MINUTES));
    }

    private function recordCustomerId(ManagedDomain $managedDomain, string $customerId): void
    {
        DB::transaction(function () use ($managedDomain, $customerId): void {
            /** @var ManagedDomain $lockedManagedDomain */
            $lockedManagedDomain = ManagedDomain::query()
                ->whereKey($managedDomain->id)
                ->lockForUpdate()
                ->firstOrFail();

            if (blank($lockedManagedDomain->registrar_customer_id)) {
                $lockedManagedDomain->forceFill([
                    'registrar_customer_id' => $customerId,
                ])->save();
            }
        });
    }

    private function recordContactId(ManagedDomainContact $registrant, string $contactId): void
    {
        DB::transaction(function () use ($registrant, $contactId): void {
            /** @var ManagedDomainContact $lockedRegistrant */
            $lockedRegistrant = ManagedDomainContact::query()
                ->whereKey($registrant->id)
                ->lockForUpdate()
                ->firstOrFail();

            if (blank($lockedRegistrant->registrar_contact_id)) {
                $lockedRegistrant->forceFill([
                    'registrar_contact_id' => $contactId,
                ])->save();
            }
        });
    }
}

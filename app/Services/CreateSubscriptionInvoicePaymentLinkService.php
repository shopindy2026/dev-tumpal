<?php

namespace App\Services;

use App\Models\SubscriptionInvoice;
use Illuminate\Support\Carbon;

class CreateSubscriptionInvoicePaymentLinkService
{
    private const LOCAL_FAKE_PROVIDER_CODE = 'local_fake';

    private const XENDIT_SESSION_EXPIRY_SAFETY_DAYS = 29;

    public function __construct(
        private readonly XenditApiClient $xenditApiClient,
    ) {}

    public function ensure(SubscriptionInvoice $invoice): SubscriptionInvoice
    {
        if ($invoice->payment_link_url !== null && $invoice->payment_link_reference !== null) {
            if ($invoice->payment_provider === null && $this->hasXenditLink($invoice)) {
                $invoice->forceFill([
                    'payment_provider' => EnsureStorePaymentCoreDefaultsService::DEFAULT_PROVIDER,
                ])->save();

                return $invoice->fresh();
            }

            return $invoice;
        }

        if ($this->isLocalFakeMode()) {
            $invoice->forceFill([
                'payment_provider' => self::LOCAL_FAKE_PROVIDER_CODE,
                'payment_link_reference' => 'local-billing-'.$invoice->id,
                'payment_link_url' => url('/admin/billing/invoices/'.$invoice->id).'?local_fake_payment=1',
                'provider_payload_json' => [
                    'mode' => self::LOCAL_FAKE_PROVIDER_CODE,
                    'message' => 'Local fake billing payment mode is enabled. Real provider payment link creation was skipped.',
                ],
            ])->save();

            return $invoice->fresh();
        }

        $invoice->loadMissing('store');

        $payload = [
            'reference_id' => 'subscription-invoice-'.$invoice->id,
            'session_type' => 'PAY',
            'mode' => 'PAYMENT_LINK',
            'amount' => (int) $invoice->total_amount,
            'currency' => $invoice->currency,
            'country' => (string) config('services.xendit.country', 'ID'),
            'customer' => [
                'reference_id' => 'merchant-store-'.$invoice->store_id.'-invoice-'.$invoice->id,
                'type' => 'INDIVIDUAL',
                'email' => $invoice->store->contact_email ?: 'billing-'.$invoice->store_id.'@shopindy.test',
                'mobile_number' => $this->normalizePhoneForProvider($invoice->store->contact_phone),
                'individual_detail' => [
                    'given_names' => $this->givenNames($invoice),
                    'surname' => $this->surname($invoice),
                ],
            ],
            'description' => 'Subscription invoice '.$invoice->invoice_number,
            'success_return_url' => url('/admin/billing/invoices/'.$invoice->id),
            'cancel_return_url' => url('/admin/billing/invoices/'.$invoice->id),
            'expires_at' => $this->expiresAt($invoice)->toIso8601String(),
            'metadata' => $this->stringMetadata([
                'store_id' => $invoice->store_id,
                'subscription_invoice_id' => $invoice->id,
                'invoice_number' => $invoice->invoice_number,
            ]),
        ];

        $response = $this->xenditApiClient->post('/sessions', $payload, null, [
            'Idempotency-key' => 'subscription-invoice-'.$invoice->id,
        ]);

        $data = $this->xenditApiClient->ensureSuccessful($response, 'subscription invoice payment link creation');
        $paymentLinkUrl = (string) ($data['payment_link_url'] ?? '');
        $paymentReferenceId = (string) ($data['payment_request_id'] ?? $data['payment_session_id'] ?? $data['id'] ?? '');

        if ($paymentLinkUrl === '' || $paymentReferenceId === '') {
            throw new \RuntimeException('Xendit subscription invoice session response was missing a payment link or reference id.');
        }

        $invoice->forceFill([
            'payment_provider' => EnsureStorePaymentCoreDefaultsService::DEFAULT_PROVIDER,
            'payment_link_reference' => $paymentReferenceId,
            'payment_link_url' => $paymentLinkUrl,
            'provider_payload_json' => array_merge($invoice->provider_payload_json ?? [], [
                'session_id' => $data['payment_session_id'] ?? $data['id'] ?? null,
                'payment_request_id' => $data['payment_request_id'] ?? null,
                'request_payload' => $payload,
                'response_payload' => $data,
            ]),
        ])->save();

        return $invoice->fresh();
    }

    private function expiresAt(SubscriptionInvoice $invoice): Carbon
    {
        $maximumExpiry = now()->addDays(self::XENDIT_SESSION_EXPIRY_SAFETY_DAYS);

        if ($invoice->due_at instanceof Carbon && $invoice->due_at->gt(now())) {
            return $invoice->due_at->copy()->addDays(7)->min($maximumExpiry);
        }

        return now()->addDays(7)->min($maximumExpiry);
    }

    private function normalizePhoneForProvider(?string $phone): string
    {
        $phone = preg_replace('/\D+/', '', (string) $phone) ?? '';

        if ($phone === '') {
            return '+620000000000';
        }

        if (str_starts_with($phone, '0')) {
            $phone = '62'.substr($phone, 1);
        }

        if (! str_starts_with($phone, '62')) {
            $phone = '62'.$phone;
        }

        return '+'.$phone;
    }

    private function givenNames(SubscriptionInvoice $invoice): string
    {
        $parts = preg_split('/\s+/', trim((string) $invoice->store->name)) ?: [];

        return $this->providerSafeName((string) ($parts[0] ?? ''), 'Shopindy');
    }

    private function surname(SubscriptionInvoice $invoice): string
    {
        $parts = preg_split('/\s+/', trim((string) $invoice->store->name)) ?: [];
        $surname = count($parts) > 1 ? implode(' ', array_slice($parts, 1)) : '';

        return $this->providerSafeName($surname, 'Merchant');
    }

    private function providerSafeName(string $name, string $fallback): string
    {
        $name = preg_replace('/[^A-Za-z0-9 ]+/', '', $name) ?? '';
        $name = preg_replace('/\s+/', ' ', trim($name)) ?? '';

        if ($name === '') {
            return $fallback;
        }

        return mb_substr($name, 0, 50);
    }

    private function hasXenditLink(SubscriptionInvoice $invoice): bool
    {
        return str_starts_with((string) $invoice->payment_link_reference, 'ps-')
            || str_starts_with((string) $invoice->payment_link_reference, 'pr-')
            || str_contains((string) $invoice->payment_link_url, 'xendit.')
            || str_contains((string) $invoice->payment_link_url, 'xen.to')
            || filled(data_get($invoice->provider_payload_json, 'session_id'))
            || filled(data_get($invoice->provider_payload_json, 'payment_request_id'));
    }

    /**
     * @param  array<string, mixed>  $metadata
     * @return array<string, string>
     */
    private function stringMetadata(array $metadata): array
    {
        return collect($metadata)
            ->map(fn (mixed $value): string => (string) $value)
            ->all();
    }

    private function isLocalFakeMode(): bool
    {
        return app()->environment(['local', 'testing', 'development'])
            && config('payments.provider_mode', 'xendit') === self::LOCAL_FAKE_PROVIDER_CODE;
    }
}

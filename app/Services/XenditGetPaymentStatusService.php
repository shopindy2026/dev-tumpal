<?php

namespace App\Services;

use App\Models\PaymentAttempt;

class XenditGetPaymentStatusService
{
    public function __construct(
        private readonly XenditApiClient $xenditApiClient,
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    public function get(PaymentAttempt $paymentAttempt): array
    {
        if (filled($paymentAttempt->xendit_session_id)) {
            $response = $this->xenditApiClient->get(
                '/sessions/'.$paymentAttempt->xendit_session_id,
                $paymentAttempt->paymentProviderAccount,
            );

            return $this->xenditApiClient->ensureSuccessful($response, 'payment session status lookup');
        }

        $paymentRequestId = $paymentAttempt->provider_payment_request_id
            ?: ($paymentAttempt->payment_method_code === PaymentAttempt::METHOD_XENDIT_PAYMENT_REQUEST
                ? $paymentAttempt->provider_reference_id
                : null);

        if (! filled($paymentRequestId)) {
            throw new \RuntimeException('Payment attempt does not have a Xendit session or payment request reference.');
        }

        $response = $this->xenditApiClient->get(
            '/v3/payment_requests/'.$paymentRequestId,
            $paymentAttempt->paymentProviderAccount,
            [],
            [
                'api-version' => (string) config('services.xendit.payment_request_api_version', '2024-11-11'),
            ],
        );

        return $this->xenditApiClient->ensureSuccessful($response, 'payment request status lookup');
    }
}

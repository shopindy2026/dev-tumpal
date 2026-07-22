<?php

namespace App\Services;

use App\Models\Order;
use App\Models\PaymentAttempt;
use chillerlan\QRCode\QRCode;
use chillerlan\QRCode\QROptions;
use Illuminate\Http\Request;

class StorefrontOrderPaymentPresentationService
{
    public function __construct(
        private readonly XenditOwnedPaymentMethodCatalogService $methodCatalogService,
    ) {
    }

    /**
     * @return array{
     *     page_mode: string,
     *     redirect_url: ?string,
     *     instruction: ?array<string, mixed>,
     *     selected_channel_code: ?string,
     *     selected_channel_label: ?string
     * }
     */
    public function build(
        Order $order,
        ?PaymentAttempt $attempt,
        Request $request,
        bool $allowAutoRedirect = true,
    ): array {
        $selectedChannelCode = $attempt?->xendit_channel_code;
        $selectedChannelLabel = $this->selectedChannelLabel($selectedChannelCode, $attempt);

        if (
            $attempt?->customer_instruction_mode === PaymentAttempt::CUSTOMER_INSTRUCTION_MODE_LOCAL_INSTRUCTION
            && $this->isPayableOrderState($order, $attempt)
        ) {
            return [
                'page_mode' => 'local_instruction',
                'redirect_url' => null,
                'instruction' => $this->instructionPayload($order, $attempt, $selectedChannelLabel),
                'selected_channel_code' => $selectedChannelCode,
                'selected_channel_label' => $selectedChannelLabel,
            ];
        }

        if ($allowAutoRedirect && $this->shouldAutoRedirect($order, $attempt, $request)) {
            return [
                'page_mode' => 'redirect_processing',
                'redirect_url' => $attempt?->provider_checkout_url,
                'instruction' => null,
                'selected_channel_code' => $selectedChannelCode,
                'selected_channel_label' => $selectedChannelLabel,
            ];
        }

        return [
            'page_mode' => 'standard_status',
            'redirect_url' => $attempt?->provider_checkout_url,
            'instruction' => null,
            'selected_channel_code' => $selectedChannelCode,
            'selected_channel_label' => $selectedChannelLabel,
        ];
    }

    private function shouldAutoRedirect(Order $order, ?PaymentAttempt $attempt, Request $request): bool
    {
        if (! $this->isPayableOrderState($order, $attempt)) {
            return false;
        }

        if (! $attempt instanceof PaymentAttempt) {
            return false;
        }

        if ($attempt->customer_instruction_mode !== PaymentAttempt::CUSTOMER_INSTRUCTION_MODE_REDIRECT) {
            return false;
        }

        if (! filled($attempt->provider_checkout_url)) {
            return false;
        }

        if (! in_array($attempt->status, [PaymentAttempt::STATUS_PENDING, PaymentAttempt::STATUS_MANUAL_REVIEW], true)) {
            return false;
        }

        $sessionKey = sprintf('storefront.order-payment.redirected.%d.%d', $order->id, $attempt->id);

        if ((bool) $request->session()->get($sessionKey, false)) {
            return false;
        }

        $request->session()->put($sessionKey, true);

        return true;
    }

    private function selectedChannelLabel(?string $channelCode, ?PaymentAttempt $attempt): ?string
    {
        if (is_string($channelCode) && $channelCode !== '') {
            $method = $this->methodCatalogService->method($channelCode);

            if ($method !== null) {
                return $method['label'];
            }

            return ucfirst(strtolower(str_replace('_', ' ', $channelCode)));
        }

        return $attempt?->paymentMethodLabel();
    }

    private function isPayableOrderState(Order $order, ?PaymentAttempt $attempt): bool
    {
        if (! $attempt instanceof PaymentAttempt) {
            return false;
        }

        return $order->storefrontStatusKey() === 'pending'
            && in_array($attempt->status, [PaymentAttempt::STATUS_PENDING, PaymentAttempt::STATUS_MANUAL_REVIEW], true);
    }

    /**
     * @return array<string, mixed>
     */
    private function instructionPayload(Order $order, PaymentAttempt $attempt, ?string $selectedChannelLabel): array
    {
        $payload = $attempt->customer_instruction_payload_json ?? [];

        return array_merge($payload, [
            'amount' => $order->total_amount,
            'currency' => $order->currency,
            'selected_channel_label' => $selectedChannelLabel,
            'expires_at' => $payload['expires_at'] ?? optional($attempt->expires_at)?->toIso8601String(),
            'qr_svg' => ($payload['type'] ?? null) === 'qris' && is_string($payload['value'] ?? null)
                ? $this->renderQrSvg($payload['value'])
                : null,
        ]);
    }

    private function renderQrSvg(string $value): string
    {
        return (new QRCode(new QROptions([
            'outputType' => QRCode::OUTPUT_MARKUP_SVG,
        ])))->render($value);
    }
}

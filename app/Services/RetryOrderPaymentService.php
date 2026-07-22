<?php

namespace App\Services;

use App\Models\Order;
use App\Models\PaymentAttempt;
use App\Models\PaymentIntent;
use App\Models\ProductVariant;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class RetryOrderPaymentService
{
    public function __construct(
        private readonly EnsureStorePaymentCoreDefaultsService $paymentCoreDefaultsService,
        private readonly CreatePaymentAttemptService $createPaymentAttemptService,
        private readonly StorePaymentMethodAvailabilityService $storePaymentMethodAvailabilityService,
        private readonly StorefrontPaymentRuntimeResolverService $storefrontPaymentRuntimeResolverService,
        private readonly ProjectOrderPaymentStatusService $projectOrderPaymentStatusService,
        private readonly StockMovementRecorder $stockMovementRecorder,
    ) {}

    public function retry(Order $order, ?int $actorUserId = null): PaymentAttempt
    {
        return DB::transaction(function () use ($order, $actorUserId): PaymentAttempt {
            /** @var Order $lockedOrder */
            $lockedOrder = Order::query()->with(['items', 'store', 'paymentIntent'])->whereKey($order->id)->lockForUpdate()->firstOrFail();

            if ($lockedOrder->transactions()->exists()) {
                throw ValidationException::withMessages([
                    'order' => 'This order has already been paid and cannot generate a new payment link.',
                ]);
            }

            /** @var PaymentIntent|null $paymentIntent */
            $paymentIntent = $lockedOrder->paymentIntent;

            if ($paymentIntent === null) {
                throw ValidationException::withMessages([
                    'order' => 'This order does not have a payment intent to retry.',
                ]);
            }

            $this->ensureReservationIsActive($lockedOrder, $actorUserId);
            $defaults = $this->paymentCoreDefaultsService->ensureForStore($lockedOrder->store, true);
            $latestVisiblePaymentAttempt = $lockedOrder->latestVisiblePaymentAttempt();
            $selectedChannelCode = $this->resolveSelectedChannelCodeForRetry($lockedOrder, $latestVisiblePaymentAttempt);

            if ($selectedChannelCode === null) {
                throw ValidationException::withMessages([
                    'order' => 'A payment method must be available before a new payment link can be generated.',
                ]);
            }

            $runtimePlan = $this->storefrontPaymentRuntimeResolverService->resolve($selectedChannelCode);
            $paymentAttempt = $this->createPaymentAttemptService->create(
                $lockedOrder,
                $paymentIntent,
                $defaults['provider_account'] ?? throw new \RuntimeException('Store payment provider account is unavailable.'),
                null,
                $runtimePlan,
            );
            $this->projectOrderPaymentStatusService->sync($lockedOrder);

            return $paymentAttempt;
        });
    }

    private function ensureReservationIsActive(Order $order, ?int $actorUserId = null): void
    {
        $hasActivePendingAttempt = $order->paymentAttempts()
            ->where('payment_attempts.status', PaymentAttempt::STATUS_PENDING)
            ->exists();

        if ($hasActivePendingAttempt) {
            return;
        }

        foreach ($order->items as $item) {
            if ($item->variant_id === null) {
                continue;
            }

            $variant = ProductVariant::query()->whereKey($item->variant_id)->lockForUpdate()->firstOrFail();
            $availableQuantity = max(0, (int) $variant->stock_on_hand - (int) $variant->reserved_quantity);

            if ($availableQuantity < (int) $item->quantity) {
                throw ValidationException::withMessages([
                    'order' => 'A new payment link cannot be generated because one or more items are now out of stock.',
                ]);
            }

            $product = $item->product ?? $variant->product;

            if ($product === null) {
                continue;
            }

            $stockBefore = (int) $variant->stock_on_hand;
            $reservedBefore = (int) $variant->reserved_quantity;

            $variant->forceFill([
                'reserved_quantity' => $reservedBefore + (int) $item->quantity,
            ])->save();

            $this->stockMovementRecorder->record(
                product: $product,
                variant: $variant,
                eventType: 'reservation_reactivated',
                quantityDelta: 0,
                stockBefore: $stockBefore,
                stockAfter: (int) $variant->stock_on_hand,
                reservedBefore: $reservedBefore,
                reservedAfter: (int) $variant->reserved_quantity,
                actorUserId: $actorUserId,
                referenceType: Order::class,
                referenceId: $order->id,
                metadata: [
                    'order_item_quantity' => (int) $item->quantity,
                ],
            );
        }
    }

    private function resolveSelectedChannelCodeForRetry(Order $order, ?PaymentAttempt $latestVisiblePaymentAttempt): ?string
    {
        $storedChannelCode = $this->normalizeChannelCode($latestVisiblePaymentAttempt?->xendit_channel_code);

        if ($storedChannelCode !== null) {
            return $storedChannelCode;
        }

        $metadataChannelCode = $this->normalizeChannelCode(data_get(
            $latestVisiblePaymentAttempt?->request_payload_json,
            'metadata.selected_channel_code',
        ));

        if ($metadataChannelCode !== null) {
            return $metadataChannelCode;
        }

        $payloadChannelCode = $this->normalizeChannelCode(data_get(
            $latestVisiblePaymentAttempt?->request_payload_json,
            'channel_code',
        ));

        if ($payloadChannelCode !== null) {
            return $payloadChannelCode;
        }

        $singleAllowedChannel = collect(data_get($latestVisiblePaymentAttempt?->request_payload_json, 'allowed_payment_channels', []))
            ->filter(fn (mixed $code): bool => is_string($code) && trim($code) !== '')
            ->map(fn (string $code): string => trim($code))
            ->values();

        if ($singleAllowedChannel->count() === 1) {
            return $singleAllowedChannel->first();
        }

        $availableMethodCodes = $this->storePaymentMethodAvailabilityService->checkoutAvailableMethodCodes($order->store);

        if ($availableMethodCodes === []) {
            return null;
        }

        $preferredRuntimeFlow = $this->preferredRuntimeFlow($latestVisiblePaymentAttempt);

        if ($preferredRuntimeFlow !== null) {
            foreach ($availableMethodCodes as $availableMethodCode) {
                if (($this->storefrontPaymentRuntimeResolverService->resolve($availableMethodCode)['runtime_flow'] ?? null) === $preferredRuntimeFlow) {
                    return $availableMethodCode;
                }
            }
        }

        // TODO: Remove this legacy retry fallback once all pre-selected-method attempts have aged out.
        return $availableMethodCodes[0] ?? null;
    }

    private function preferredRuntimeFlow(?PaymentAttempt $paymentAttempt): ?string
    {
        return match (true) {
            $paymentAttempt === null => null,
            $paymentAttempt->payment_method_code === PaymentAttempt::METHOD_XENDIT_PAYMENT_LINK,
            $paymentAttempt->customer_instruction_mode === PaymentAttempt::CUSTOMER_INSTRUCTION_MODE_REDIRECT => PaymentAttempt::RUNTIME_FLOW_SESSION,
            $paymentAttempt->payment_method_code === PaymentAttempt::METHOD_XENDIT_PAYMENT_REQUEST,
            $paymentAttempt->customer_instruction_mode === PaymentAttempt::CUSTOMER_INSTRUCTION_MODE_LOCAL_INSTRUCTION => PaymentAttempt::RUNTIME_FLOW_PAYMENT_REQUEST,
            default => null,
        };
    }

    private function normalizeChannelCode(mixed $channelCode): ?string
    {
        if (! is_string($channelCode) || trim($channelCode) === '') {
            return null;
        }

        return trim($channelCode);
    }
}

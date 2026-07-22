<?php

namespace App\Services;

use App\Models\Customer;
use App\Models\DiscountRedemption;
use App\Models\Order;
use App\Models\OrderAddress;
use App\Models\OrderItem;
use App\Models\OrderShippingLine;
use App\Models\PaymentAttempt;
use App\Models\ProductVariant;
use App\Models\Store;
use App\Support\PhoneNormalizer;
use App\Support\StorefrontCart;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class CheckoutSubmitService
{
    public function __construct(
        private readonly StorefrontCart $cart,
        private readonly StorePaymentReadinessService $storePaymentReadinessService,
        private readonly EnsureStorePaymentCoreDefaultsService $paymentCoreDefaultsService,
        private readonly CreatePaymentIntentService $createPaymentIntentService,
        private readonly CreatePaymentAttemptService $createPaymentAttemptService,
        private readonly StorefrontPaymentRuntimeResolverService $storefrontPaymentRuntimeResolverService,
        private readonly ProjectOrderPaymentStatusService $projectOrderPaymentStatusService,
        private readonly CheckoutShippingSelectionService $checkoutShippingSelectionService,
        private readonly CheckoutDiscountService $checkoutDiscountService,
        private readonly EnqueueNotificationOutboxService $enqueueNotificationOutboxService,
        private readonly StockMovementRecorder $stockMovementRecorder,
    ) {}

    public function submit(Store $store, array $validated, array $requestContext = []): Order
    {
        $cartSummary = $this->cart->summary($store);

        if ($cartSummary['items'] === []) {
            throw ValidationException::withMessages([
                'cart' => 'Your cart is empty.',
            ]);
        }

        if ($cartSummary['has_unavailable_items']) {
            throw ValidationException::withMessages([
                'cart' => 'One or more cart items are no longer available.',
            ]);
        }

        $this->storePaymentReadinessService->assertCheckoutReady($store);
        $shippingSelection = $this->checkoutShippingSelectionService->resolve($store, $validated, $cartSummary);

        return DB::transaction(function () use ($store, $validated, $requestContext, $cartSummary, $shippingSelection): Order {
            $customer = $this->resolveCheckoutCustomer($store, $validated);
            $shippingAmount = (int) data_get($shippingSelection, 'selected_rate.cost_amount', 0);
            $appliedDiscount = $this->checkoutDiscountService->resolveForOrderOrFail($store, $cartSummary);
            $discountAmount = (int) data_get($appliedDiscount, 'amount', 0);
            $discountedItemsSubtotal = (int) data_get($appliedDiscount, 'subtotal_after_discount', $cartSummary['subtotal_amount']);

            $order = Order::query()->create([
                'store_id' => $store->id,
                'customer_id' => $customer->id,
                'order_number' => $this->generateOrderNumber(),
                'customer_email_snapshot' => strtolower(trim((string) $validated['email'])),
                'customer_phone_snapshot' => trim((string) $validated['phone']),
                'currency' => 'IDR',
                'status' => 'open',
                'payment_status' => Order::PAYMENT_STATUS_PENDING,
                'fulfillment_status' => 'unfulfilled',
                'items_subtotal_amount' => (int) $cartSummary['subtotal_amount'],
                'discount_code_snapshot' => data_get($appliedDiscount, 'code'),
                'discount_type_snapshot' => data_get($appliedDiscount, 'type'),
                'discount_value_snapshot' => data_get($appliedDiscount, 'value'),
                'discount_amount' => $discountAmount,
                'items_subtotal_after_discount_amount' => $discountedItemsSubtotal,
                'shipping_amount' => $shippingAmount,
                'total_amount' => $discountedItemsSubtotal + $shippingAmount,
                'utm_source' => Arr::get($requestContext, 'utm_source'),
                'utm_medium' => Arr::get($requestContext, 'utm_medium'),
                'utm_campaign' => Arr::get($requestContext, 'utm_campaign'),
                'referrer' => Arr::get($requestContext, 'referrer'),
            ]);

            $visitorHash = Arr::get($requestContext, 'analytics_visitor_hash');

            if (is_string($visitorHash) && preg_match('/^[a-f0-9]{64}$/', $visitorHash) === 1) {
                $order->forceFill(['analytics_visitor_hash_snapshot' => $visitorHash])->save();
            }

            $this->reserveInventoryAndCreateOrderItems($order, $cartSummary['items']);
            $this->createShippingSnapshots($order, $validated, $shippingSelection);
            $this->createDiscountSnapshot($order, $customer, $appliedDiscount);

            $defaults = $this->paymentCoreDefaultsService->ensureForStore($store, true);
            $paymentIntent = $this->createPaymentIntentService->create($order, $customer);
            $selectedPaymentMethodCode = Arr::get($requestContext, 'selected_payment_method_code');
            $runtimePlan = is_string($selectedPaymentMethodCode) && $selectedPaymentMethodCode !== ''
                ? $this->storefrontPaymentRuntimeResolverService->resolve($selectedPaymentMethodCode)
                : ['runtime_flow' => PaymentAttempt::RUNTIME_FLOW_SESSION];
            $paymentAttempt = $this->createPaymentAttemptService->create(
                $order,
                $paymentIntent,
                $defaults['provider_account'] ?? throw new \RuntimeException('Store payment provider account is unavailable.'),
                null,
                $runtimePlan,
            );
            $this->projectOrderPaymentStatusService->sync($order);
            $this->enqueueNotificationOutboxService->orderCreated($order, $paymentAttempt);
            $this->enqueueNotificationOutboxService->merchantOrderCreated($order, $paymentAttempt);
            $this->cart->clear($store);

            return $order->fresh();
        });
    }

    private function resolveCheckoutCustomer(Store $store, array $validated): Customer
    {
        $normalizedEmail = strtolower(trim((string) $validated['email']));
        $normalizedPhone = PhoneNormalizer::normalize((string) $validated['phone']);
        $authenticatedCustomer = Auth::guard('customer')->user();

        $customerByEmail = Customer::query()
            ->where('store_id', $store->id)
            ->whereRaw('LOWER(email) = ?', [$normalizedEmail])
            ->first();

        $customerByPhone = $normalizedPhone === ''
            ? null
            : Customer::query()
                ->where('store_id', $store->id)
                ->where('phone_normalized', $normalizedPhone)
                ->first();

        if ($authenticatedCustomer instanceof Customer && (int) $authenticatedCustomer->store_id === (int) $store->id) {
            $customer = $authenticatedCustomer;
        } elseif ($customerByEmail !== null && $customerByPhone !== null && $customerByEmail->id !== $customerByPhone->id) {
            throw ValidationException::withMessages([
                'phone' => 'This phone number is already linked to another customer profile for this store.',
            ]);
        } else {
            $customer = $customerByEmail ?? $customerByPhone ?? new Customer([
                'store_id' => $store->id,
                'password' => null,
                'remember_token' => null,
                'email_verified_at' => null,
            ]);
        }

        $customer->forceFill([
            'name' => trim((string) $validated['name']),
            'email' => $normalizedEmail,
            'phone_raw' => trim((string) $validated['phone']),
            'phone_normalized' => $normalizedPhone,
        ])->save();

        return $customer->fresh();
    }

    /**
     * @param  array<int, array<string, mixed>>  $items
     */
    private function reserveInventoryAndCreateOrderItems(Order $order, array $items): void
    {
        foreach ($items as $item) {
            $variant = ProductVariant::query()
                ->whereKey((int) $item['variant_id'])
                ->whereHas('product', fn ($query) => $query->where('store_id', $order->store_id))
                ->lockForUpdate()
                ->firstOrFail();

            $availableQuantity = max(0, (int) $variant->stock_on_hand - (int) $variant->reserved_quantity);

            if ($availableQuantity < (int) $item['quantity']) {
                throw ValidationException::withMessages([
                    'cart' => 'One or more cart items no longer have enough stock available.',
                ]);
            }

            $reservedBefore = (int) $variant->reserved_quantity;
            $variant->forceFill([
                'reserved_quantity' => $reservedBefore + (int) $item['quantity'],
            ])->save();
            $variant->loadMissing('product');

            $this->stockMovementRecorder->record(
                product: $variant->product,
                variant: $variant,
                eventType: 'reservation_created',
                quantityDelta: 0,
                stockBefore: (int) $variant->stock_on_hand,
                stockAfter: (int) $variant->stock_on_hand,
                reservedBefore: $reservedBefore,
                reservedAfter: (int) $variant->reserved_quantity,
                actorUserId: null,
                referenceType: Order::class,
                referenceId: $order->id,
                metadata: [
                    'order_item_quantity' => (int) $item['quantity'],
                ],
            );

            OrderItem::query()->create([
                'order_id' => $order->id,
                'product_id' => $item['product_id'],
                'product_id_snapshot' => $item['product_id'],
                'variant_id' => $item['variant_id'],
                'title_snapshot' => $item['product_title'],
                'variant_snapshot' => $item['variant_label'],
                'unit_price_amount' => $item['price_amount'],
                'unit_cost_amount_snapshot' => $variant->cost_price ?? $variant->product->cost_price,
                'quantity' => $item['quantity'],
                'line_subtotal_amount' => $item['line_total_amount'],
                'sku_snapshot' => $variant->sku,
                'weight_grams_snapshot' => (int) ($item['weight_grams'] ?? 0),
                'length_mm_snapshot' => $item['length_mm'] ?? null,
                'width_mm_snapshot' => $item['width_mm'] ?? null,
                'height_mm_snapshot' => $item['height_mm'] ?? null,
            ]);
        }
    }

    /**
     * @param  array{destination: array<string, mixed>, selected_rate: array<string, mixed>}  $shippingSelection
     */
    private function createShippingSnapshots(Order $order, array $validated, array $shippingSelection): void
    {
        $destination = $shippingSelection['destination'];
        $selectedRate = $shippingSelection['selected_rate'];

        OrderAddress::query()->create([
            'order_id' => $order->id,
            'type' => 'shipping',
            'recipient_name' => trim((string) $validated['name']),
            'phone' => trim((string) $validated['phone']),
            'address_line1' => trim((string) $validated['address_line1']),
            'address_line2' => trim((string) ($validated['address_line2'] ?? '')) ?: null,
            'province_id' => (int) ($destination['province_id'] ?? 0),
            'province_name' => $destination['province_name'] ?? null,
            'city_id' => (int) ($destination['city_id'] ?? 0),
            'city_name' => $destination['city_name'] ?? null,
            'district_id' => (int) ($destination['district_id'] ?? 0),
            'district_name' => $destination['district_name'] ?? null,
            'subdistrict_id' => (int) ($destination['subdistrict_id'] ?? 0),
            'subdistrict_name' => $destination['subdistrict_name'] ?? null,
            'postal_code' => $destination['postal_code'] ?? null,
            'destination_snapshot_json' => $destination,
        ]);

        OrderShippingLine::query()->create([
            'order_id' => $order->id,
            'provider_code' => $selectedRate['provider_code'] ?? 'rajaongkir',
            'courier_code' => $selectedRate['courier_code'],
            'courier_name' => $selectedRate['courier_name'] ?? null,
            'service_code' => $selectedRate['service_code'],
            'service_name' => $selectedRate['service_name'],
            'service_description' => $selectedRate['service_description'] ?? null,
            'shipping_type' => $selectedRate['shipping_type'] ?? 'domestic',
            'etd_min_days' => $selectedRate['etd_min_days'] ?? null,
            'etd_max_days' => $selectedRate['etd_max_days'] ?? null,
            'etd_text' => $selectedRate['etd_text'] ?? null,
            'cost_amount' => (int) $selectedRate['cost_amount'],
            'currency' => $selectedRate['currency'] ?? 'IDR',
            'origin_snapshot_json' => $selectedRate['origin_snapshot_json'] ?? null,
            'destination_snapshot_json' => $selectedRate['destination_snapshot_json'] ?? $destination,
            'rate_payload_json' => $selectedRate['rate_payload_json'] ?? null,
            'quote_key' => data_get($shippingSelection, 'quote.quote_key'),
            'rate_key' => $selectedRate['rate_key'] ?? null,
            'provider_environment' => data_get($shippingSelection, 'quote.provider_environment'),
            'provider_destination_id' => $destination['provider_destination_id'] ?? null,
            'service_category' => $selectedRate['service_category'] ?? null,
            'shipping_cost_gross_amount' => $selectedRate['cost_amount'] ?? null,
            'shipping_cashback_amount' => $selectedRate['shipping_cashback_amount'] ?? 0,
            'shipping_cost_net_amount' => $selectedRate['shipping_cost_net_amount'] ?? null,
            'service_fee_amount' => $selectedRate['service_fee_amount'] ?? 0,
            'additional_cost_amount' => $selectedRate['additional_cost_amount'] ?? 0,
            'insurance_amount' => $selectedRate['insurance_amount'] ?? 0,
            'provider_rate_snapshot_json' => $selectedRate,
        ]);

    }

    /**
     * @param  array<string, mixed>|null  $appliedDiscount
     */
    private function createDiscountSnapshot(Order $order, Customer $customer, ?array $appliedDiscount): void
    {
        if (! is_array($appliedDiscount) || ! isset($appliedDiscount['discount'])) {
            return;
        }

        DiscountRedemption::query()->create([
            'discount_id' => $appliedDiscount['discount']->id,
            'store_id' => $order->store_id,
            'order_id' => $order->id,
            'customer_id' => $customer->id,
            'code_snapshot' => (string) $appliedDiscount['code'],
            'discount_type_snapshot' => (string) $appliedDiscount['type'],
            'discount_value_snapshot' => (int) $appliedDiscount['value'],
            'discount_amount_snapshot' => (int) $appliedDiscount['amount'],
            'redeemed_at' => now(),
        ]);
    }

    private function generateOrderNumber(): string
    {
        return 'ORD-'.strtoupper(Str::random(10));
    }
}

@php
    /** @var \App\Models\Order $order */
    $shipment = $fulfillmentSummary['shipment'] ?? null;
    $managedDelivery = (bool) data_get($enterpriseDelivery, 'managed', false);
    $enterpriseEligibility = data_get($enterpriseDelivery, 'eligibility', ['eligible' => false, 'reasons' => []]);
    $label = data_get($enterpriseDelivery, 'latest_label');
    $pickup = data_get($enterpriseDelivery, 'latest_pickup');
    $pickupItem = data_get($enterpriseDelivery, 'latest_pickup_item');
    $latestAttempt = data_get($enterpriseDelivery, 'latest_attempt');
@endphp

<x-filament-panels::page>
    <div class="mx-auto grid max-w-5xl gap-6">
        <x-filament::section heading="Delivery summary card" description="Keep the shipment execution state visible before packing or tracking updates.">
            <x-slot name="afterHeader">
                <div class="flex flex-wrap justify-end gap-3">
                    <x-filament::button tag="a" href="{{ route('admin.orders.print.packing-slip', ['order' => $order->id]) }}" color="gray" outlined target="_blank">Print packing slip</x-filament::button>
                    <x-filament::button tag="a" href="{{ route('admin.orders.print.address-label', ['order' => $order->id]) }}" color="gray" outlined target="_blank">Print address label</x-filament::button>
                </div>
            </x-slot>

            <div class="grid gap-4 md:grid-cols-2 xl:grid-cols-6">
                <article class="rounded-xl border border-gray-200 bg-white p-4 dark:border-white/10 dark:bg-white/5 xl:col-span-2">
                    <p class="text-xs uppercase tracking-[0.14em] text-gray-500 dark:text-gray-400">Order</p>
                    <p class="mt-2 text-sm font-semibold text-gray-950 dark:text-white">{{ $order->order_number }}</p>
                    <p class="mt-2 text-sm text-gray-600 dark:text-gray-300">{{ $order->created_at->format('Y-m-d H:i') }}</p>
                </article>
                <article class="rounded-xl border border-gray-200 bg-white p-4 dark:border-white/10 dark:bg-white/5">
                    <p class="text-xs uppercase tracking-[0.14em] text-gray-500 dark:text-gray-400">Payment status</p>
                    <div class="mt-2"><x-filament::badge :color="$order->paymentStatusColor()" :icon="$order->paymentStatusIcon()">{{ $order->paymentStatusLabel() }}</x-filament::badge></div>
                </article>
                <article class="rounded-xl border border-gray-200 bg-white p-4 dark:border-white/10 dark:bg-white/5">
                    <p class="text-xs uppercase tracking-[0.14em] text-gray-500 dark:text-gray-400">Fulfillment status</p>
                    <div class="mt-2"><x-filament::badge :color="$fulfillmentSummary['status_color']">{{ $fulfillmentSummary['status_label'] }}</x-filament::badge></div>
                </article>
                <article class="rounded-xl border border-gray-200 bg-white p-4 dark:border-white/10 dark:bg-white/5">
                    <p class="text-xs uppercase tracking-[0.14em] text-gray-500 dark:text-gray-400">Packed at</p>
                    <p class="mt-2 text-sm font-semibold text-gray-950 dark:text-white">{{ $fulfillmentSummary['packed_at']?->format('Y-m-d H:i') ?? 'Not packed yet' }}</p>
                </article>
                <article class="rounded-xl border border-gray-200 bg-white p-4 dark:border-white/10 dark:bg-white/5">
                    <p class="text-xs uppercase tracking-[0.14em] text-gray-500 dark:text-gray-400">Shipped at</p>
                    <p class="mt-2 text-sm font-semibold text-gray-950 dark:text-white">{{ $fulfillmentSummary['shipped_at']?->format('Y-m-d H:i') ?? 'Not shipped yet' }}</p>
                </article>
            </div>
        </x-filament::section>

        <x-filament::section heading="Selected shipping service" description="This checkout snapshot is the authority for delivery execution; live rate changes do not alter it.">
            @if ($order->shippingLine)
                <div class="grid gap-4 md:grid-cols-3">
                    <article class="rounded-xl border border-gray-200 bg-white p-4 dark:border-white/10 dark:bg-white/5">
                        <p class="text-xs uppercase tracking-[0.14em] text-gray-500 dark:text-gray-400">Courier / service</p>
                        <p class="mt-2 text-sm font-semibold text-gray-950 dark:text-white">{{ $order->shippingLine->displayServiceSummary() ?: 'Shipping service unavailable' }}</p>
                        <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">{{ $managedDelivery ? 'Managed Enterprise delivery' : 'Manual delivery workflow' }}</p>
                    </article>
                    <article class="rounded-xl border border-gray-200 bg-white p-4 dark:border-white/10 dark:bg-white/5">
                        <p class="text-xs uppercase tracking-[0.14em] text-gray-500 dark:text-gray-400">ETA</p>
                        <p class="mt-2 text-sm font-semibold text-gray-950 dark:text-white">{{ $order->shippingLine->etd_text ?: 'ETA unavailable' }}</p>
                    </article>
                    <article class="rounded-xl border border-gray-200 bg-white p-4 dark:border-white/10 dark:bg-white/5">
                        <p class="text-xs uppercase tracking-[0.14em] text-gray-500 dark:text-gray-400">Shipping amount</p>
                        <p class="mt-2 text-sm font-semibold text-gray-950 dark:text-white">IDR {{ number_format((int) $order->shippingLine->cost_amount) }}</p>
                    </article>
                </div>
            @endif
        </x-filament::section>

        @if ($managedDelivery)
            <x-filament::section heading="Managed courier shipment" description="Shopindy creates one provider delivery order, one pickup, and one AWB for this order.">
                <div class="grid gap-4 md:grid-cols-2 xl:grid-cols-4">
                    <article class="rounded-xl border border-gray-200 bg-white p-4 dark:border-white/10 dark:bg-white/5">
                        <p class="text-xs uppercase tracking-[0.14em] text-gray-500 dark:text-gray-400">Booking</p>
                        <p class="mt-2 text-sm font-semibold text-gray-950 dark:text-white">{{ str($shipment?->booking_status ?? 'not_booked')->replace('_', ' ')->title() }}</p>
                    </article>
                    <article class="rounded-xl border border-gray-200 bg-white p-4 dark:border-white/10 dark:bg-white/5">
                        <p class="text-xs uppercase tracking-[0.14em] text-gray-500 dark:text-gray-400">Pickup</p>
                        <p class="mt-2 text-sm font-semibold text-gray-950 dark:text-white">{{ str($shipment?->pickup_status ?? 'not_requested')->replace('_', ' ')->title() }}</p>
                    </article>
                    <article class="rounded-xl border border-gray-200 bg-white p-4 dark:border-white/10 dark:bg-white/5">
                        <p class="text-xs uppercase tracking-[0.14em] text-gray-500 dark:text-gray-400">AWB</p>
                        <p class="mt-2 break-all text-sm font-semibold text-gray-950 dark:text-white">{{ $shipment?->awb_number ?: 'Pending' }}</p>
                    </article>
                    <article class="rounded-xl border border-gray-200 bg-white p-4 dark:border-white/10 dark:bg-white/5">
                        <p class="text-xs uppercase tracking-[0.14em] text-gray-500 dark:text-gray-400">Delivery</p>
                        <p class="mt-2 text-sm font-semibold text-gray-950 dark:text-white">{{ str($shipment?->delivery_status ?? 'pending')->replace('_', ' ')->title() }}</p>
                    </article>
                </div>

                <div class="mt-4 grid gap-4 md:grid-cols-2">
                    <article class="rounded-xl border border-gray-200 p-4 dark:border-white/10">
                        <p class="text-xs uppercase tracking-[0.14em] text-gray-500 dark:text-gray-400">Official label</p>
                        <p class="mt-2 text-sm font-semibold text-gray-950 dark:text-white">{{ str($label?->status ?? 'pending')->replace('_', ' ')->title() }}</p>
                        @if ($label?->status === 'ambiguous')
                            <p class="mt-2 text-sm text-danger-700 dark:text-danger-200">The label result is unknown. It is locked to prevent duplicate provider generation.</p>
                        @elseif ($label?->status === 'failed')
                            <p class="mt-2 text-sm text-danger-700 dark:text-danger-200">Label generation failed after the pickup was scheduled.</p>
                        @endif
                    </article>
                    <article class="rounded-xl border border-gray-200 p-4 dark:border-white/10">
                        <p class="text-xs uppercase tracking-[0.14em] text-gray-500 dark:text-gray-400">Provider sync</p>
                        <p class="mt-2 text-sm font-semibold text-gray-950 dark:text-white">{{ $shipment?->last_provider_sync_at?->format('Y-m-d H:i') ?? 'Not synced yet' }}</p>
                        <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">Latest operation: {{ str($latestAttempt?->operation ?? 'none')->replace('_', ' ')->title() }} · {{ str($latestAttempt?->status ?? 'not started')->replace('_', ' ')->title() }}</p>
                    </article>
                </div>

                @if ($pickup)
                    <div class="mt-4 rounded-xl border border-gray-200 p-4 dark:border-white/10">
                        <div class="flex flex-wrap items-start justify-between gap-3">
                            <div>
                                <p class="text-sm font-semibold text-gray-950 dark:text-white">Pickup batch #{{ $pickup->id }}</p>
                                <p class="mt-1 text-sm text-gray-600 dark:text-gray-300">{{ $pickup->pickup_date?->format('Y-m-d') }} at {{ $pickup->pickup_time }} ({{ $pickup->pickup_timezone }}) · {{ $pickup->pickup_vehicle }}</p>
                            </div>
                            <x-filament::badge :color="in_array($pickupItem?->status, ['scheduled'], true) ? 'success' : (in_array($pickupItem?->status, ['booking_failed', 'pickup_failed', 'pickup_unknown'], true) ? 'danger' : 'warning')">
                                {{ str($pickupItem?->status ?? $pickup->status)->replace('_', ' ')->title() }}
                            </x-filament::badge>
                        </div>
                    </div>
                @endif

                @if ($shipment?->last_provider_error)
                    <div class="mt-4 rounded-lg border border-danger-200 bg-danger-50 p-4 text-sm text-danger-700 dark:border-danger-400/20 dark:bg-danger-500/10 dark:text-danger-200">
                        The latest courier operation needs attention. Its saved state has been preserved; review the guidance below before retrying.
                    </div>
                @endif

                @if (data_get($enterpriseDelivery, 'ambiguous'))
                    <div class="mt-4 rounded-lg border border-warning-200 bg-warning-50 p-4 text-sm text-warning-800 dark:border-warning-400/20 dark:bg-warning-500/10 dark:text-warning-100">
                        <p class="font-semibold">Reconciliation required</p>
                        <p class="mt-1">The provider may have accepted the previous request. Automatic and manual retries are disabled to prevent duplicate bookings, pickups, or cancellations. Refresh the delivery when a provider order number is available; otherwise escalate this shipment to platform operations.</p>
                    </div>
                @endif

                <div class="mt-5 flex flex-wrap gap-3">
                    @if ($enterpriseEligibility['eligible'])
                        <form method="POST" action="{{ route('admin.orders.shipping.enterprise-pickup', ['order' => $order->id]) }}" class="flex flex-wrap items-end gap-3">
                            @csrf
                            <input type="hidden" name="return_to" value="delivery" />
                            <div class="grid gap-1">
                                <label class="text-xs font-medium text-gray-600 dark:text-gray-300">Pickup date</label>
                                <x-filament::input type="date" name="pickup_date" min="{{ now()->format('Y-m-d') }}" value="{{ now()->addDay()->format('Y-m-d') }}" required />
                            </div>
                            <div class="grid gap-1">
                                <label class="text-xs font-medium text-gray-600 dark:text-gray-300">Pickup time</label>
                                <x-filament::input type="time" name="pickup_time" value="10:00" required />
                            </div>
                            <div class="grid gap-1">
                                <label class="text-xs font-medium text-gray-600 dark:text-gray-300">Vehicle</label>
                                <x-filament::input.select name="pickup_vehicle" required>
                                    <option value="Motor">Motor</option>
                                    <option value="Mobil">Mobil</option>
                                    <option value="Truk">Truk</option>
                                </x-filament::input.select>
                            </div>
                            <x-filament::button type="submit">Generate AWB &amp; request pickup</x-filament::button>
                        </form>
                    @endif

                    @if (filled($shipment?->provider_order_number))
                        <form method="POST" action="{{ route('admin.orders.shipping.refresh', ['order' => $order->id]) }}">
                            @csrf
                            <input type="hidden" name="return_to" value="delivery" />
                            <x-filament::button type="submit" color="gray" outlined>Refresh delivery status</x-filament::button>
                        </form>
                    @endif

                    @if ($label?->status === 'generated')
                        <x-filament::button tag="a" href="{{ route('admin.orders.shipping.label.download', ['order' => $order->id, 'label' => $label->id]) }}" target="_blank">Print courier label</x-filament::button>
                    @endif

                    @if (filled($shipment?->provider_order_number) && $shipment?->booking_status !== 'cancel_pending' && ! in_array($shipment?->delivery_status, ['picked_up', 'in_transit', 'out_for_delivery', 'delivered', 'canceled'], true))
                        <form method="POST" action="{{ route('admin.orders.shipping.cancel', ['order' => $order->id]) }}">
                            @csrf
                            <input type="hidden" name="return_to" value="delivery" />
                            <x-filament::button type="submit" color="danger" outlined>Cancel courier shipment</x-filament::button>
                        </form>
                    @endif
                </div>

                @if (! $enterpriseEligibility['eligible'] && ! filled($shipment?->awb_number))
                    <div class="mt-5 rounded-lg border border-gray-200 bg-gray-50 p-4 dark:border-white/10 dark:bg-white/5">
                        <p class="text-sm font-semibold text-gray-950 dark:text-white">AWB &amp; pickup are not ready yet</p>
                        <ul class="mt-2 list-disc space-y-1 pl-5 text-sm text-gray-600 dark:text-gray-300">
                            @foreach ($enterpriseEligibility['reasons'] as $reason)
                                <li>{{ $reason }}</li>
                            @endforeach
                        </ul>
                    </div>
                @endif

                @if ($shipment?->trackingEvents?->isNotEmpty())
                    <div class="mt-6 grid gap-3">
                        @foreach ($shipment->trackingEvents as $event)
                            <article class="rounded-lg border border-gray-200 p-4 dark:border-white/10">
                                <div class="flex flex-wrap justify-between gap-2">
                                    <p class="text-sm font-semibold text-gray-950 dark:text-white">{{ str($event->normalized_status)->replace('_', ' ')->title() }}</p>
                                    <p class="text-xs text-gray-500 dark:text-gray-400">{{ $event->occurred_at?->format('Y-m-d H:i') ?: 'Time unavailable' }}</p>
                                </div>
                                @if ($event->description)<p class="mt-2 text-sm text-gray-600 dark:text-gray-300">{{ $event->description }}</p>@endif
                            </article>
                        @endforeach
                    </div>
                @else
                    <div class="mt-6 rounded-lg border border-dashed border-gray-300 p-4 text-sm text-gray-600 dark:border-white/10 dark:text-gray-300">
                        Courier tracking events will appear after pickup. Use Refresh delivery status when a provider order exists.
                    </div>
                @endif
            </x-filament::section>
        @endif

        @if (! $managedDelivery)
        <x-filament::section heading="Tracking section" description="Manual tracking is available only for orders that are not handled by the managed Enterprise workflow.">
            <form method="POST" action="{{ route('admin.orders.fulfillment.tracking', ['order' => $order->id]) }}" class="grid gap-4">
                @csrf
                <input type="hidden" name="return_to" value="delivery" />

                <div class="grid gap-4 md:grid-cols-2">
                    <div class="space-y-2">
                        <label for="courier_name" class="text-sm font-medium text-gray-700 dark:text-gray-300">Courier name</label>
                        <x-filament::input.wrapper>
                            <x-filament::input id="courier_name" type="text" name="courier_name" value="{{ old('courier_name', $fulfillmentSummary['courier_name']) }}" placeholder="JNE, SiCepat, J&T, etc." />
                        </x-filament::input.wrapper>
                    </div>
                    <div class="space-y-2">
                        <label for="tracking_number" class="text-sm font-medium text-gray-700 dark:text-gray-300">Tracking number</label>
                        <x-filament::input.wrapper>
                            <x-filament::input id="tracking_number" type="text" name="tracking_number" value="{{ old('tracking_number', $fulfillmentSummary['tracking_number']) }}" placeholder="Enter tracking number" />
                        </x-filament::input.wrapper>
                    </div>
                </div>

                <div class="space-y-2">
                    <label for="tracking_url" class="text-sm font-medium text-gray-700 dark:text-gray-300">Tracking URL</label>
                    <x-filament::input.wrapper>
                        <x-filament::input id="tracking_url" type="url" name="tracking_url" value="{{ old('tracking_url', $fulfillmentSummary['tracking_url']) }}" placeholder="Optional tracking URL" />
                    </x-filament::input.wrapper>
                </div>

                <div class="space-y-2">
                    <label for="notes" class="text-sm font-medium text-gray-700 dark:text-gray-300">Notes</label>
                    <x-filament::input.wrapper>
                        <x-filament::input id="notes" type="text" name="notes" value="{{ old('notes', $fulfillmentSummary['notes']) }}" placeholder="Optional internal delivery note" />
                    </x-filament::input.wrapper>
                </div>

                <p class="text-sm text-gray-600 dark:text-gray-300">{{ $fulfillmentSummary['helper'] }}</p>

                <div class="flex flex-wrap gap-3">
                    @if ($fulfillmentSummary['can_save_tracking'])
                        <x-filament::button type="submit" color="gray" outlined>Save tracking</x-filament::button>
                    @endif
                    @if ($fulfillmentSummary['can_mark_shipped'])
                        <x-filament::button type="submit" name="mark_as_shipped" value="1">Save &amp; mark as shipped</x-filament::button>
                    @endif
                </div>
            </form>
        </x-filament::section>
        @endif

        <x-filament::section heading="Recipient / address summary" description="Use the stored shipping snapshot so packing and label work stays stable.">
            @if ($order->shippingAddress)
                <div class="grid gap-4 md:grid-cols-2">
                    <article class="rounded-xl border border-gray-200 bg-white p-4 dark:border-white/10 dark:bg-white/5">
                        <p class="text-xs uppercase tracking-[0.14em] text-gray-500 dark:text-gray-400">Recipient</p>
                        <p class="mt-2 text-sm font-semibold text-gray-950 dark:text-white">{{ $order->shippingAddress->recipient_name }}</p>
                        <p class="mt-1 text-sm text-gray-600 dark:text-gray-300">{{ $order->shippingAddress->phone }}</p>
                    </article>
                    <article class="rounded-xl border border-gray-200 bg-white p-4 dark:border-white/10 dark:bg-white/5">
                        <p class="text-xs uppercase tracking-[0.14em] text-gray-500 dark:text-gray-400">Shipping address</p>
                        <div class="mt-2 space-y-1 text-sm text-gray-600 dark:text-gray-300">
                            <p>{{ $order->shippingAddress->address_line1 }}</p>
                            @if ($order->shippingAddress->address_line2)
                                <p>{{ $order->shippingAddress->address_line2 }}</p>
                            @endif
                            <p>{{ $order->shippingAddress->subdistrict_name ?: 'Subdistrict unavailable' }}, {{ $order->shippingAddress->district_name ?: 'District unavailable' }}, {{ $order->shippingAddress->city_name ?: 'City '.$order->shippingAddress->city_id }}, {{ $order->shippingAddress->province_name ?: 'Province '.$order->shippingAddress->province_id }}</p>
                            <p>{{ $order->shippingAddress->postal_code ?: 'Postal code unavailable' }}</p>
                        </div>
                    </article>
                </div>
            @else
                <div class="rounded-xl border border-dashed border-gray-300 bg-white/70 p-6 text-sm text-gray-600 dark:border-white/10 dark:bg-white/5 dark:text-gray-300">
                    Shipping address snapshot is not available for this order.
                </div>
            @endif
        </x-filament::section>

        <x-filament::section heading="Order items for packing" description="Keep this section packing-oriented so the merchant can check quantities before shipment.">
            <div class="grid gap-3">
                @foreach ($order->items as $item)
                    <article class="rounded-xl border border-gray-200 bg-white p-4 dark:border-white/10 dark:bg-white/5">
                        <div class="grid gap-3 md:grid-cols-[minmax(0,1.5fr)_minmax(120px,0.45fr)_minmax(180px,0.6fr)] md:items-start">
                            <div>
                                <p class="text-sm font-semibold text-gray-950 dark:text-white">{{ $item->title_snapshot }}</p>
                                @if ($item->variant_snapshot)
                                    <p class="mt-1 text-sm text-gray-600 dark:text-gray-300">{{ $item->variant_snapshot }}</p>
                                @endif
                            </div>
                            <div>
                                <p class="text-xs uppercase tracking-[0.14em] text-gray-500 dark:text-gray-400">Quantity</p>
                                <p class="mt-2 text-sm font-semibold text-gray-950 dark:text-white">{{ $item->quantity }}</p>
                            </div>
                            <div>
                                <p class="text-xs uppercase tracking-[0.14em] text-gray-500 dark:text-gray-400">SKU</p>
                                <p class="mt-2 text-sm font-semibold text-gray-950 dark:text-white">{{ $item->sku_snapshot ?: 'SKU unavailable' }}</p>
                            </div>
                        </div>
                    </article>
                @endforeach
            </div>
        </x-filament::section>

        <x-filament::section heading="Shipping method summary" description="Use the stored shipping method snapshot instead of live provider data.">
            @if ($order->shippingLine)
                <div class="grid gap-4 md:grid-cols-3">
                    <article class="rounded-xl border border-gray-200 bg-white p-4 dark:border-white/10 dark:bg-white/5">
                        <p class="text-xs uppercase tracking-[0.14em] text-gray-500 dark:text-gray-400">Courier / service</p>
                        <p class="mt-2 text-sm font-semibold text-gray-950 dark:text-white">{{ $order->shippingLine->displayServiceSummary() ?: 'Shipping service unavailable' }}</p>
                    </article>
                    <article class="rounded-xl border border-gray-200 bg-white p-4 dark:border-white/10 dark:bg-white/5">
                        <p class="text-xs uppercase tracking-[0.14em] text-gray-500 dark:text-gray-400">ETA</p>
                        <p class="mt-2 text-sm font-semibold text-gray-950 dark:text-white">{{ $order->shippingLine->etd_text ?: 'ETA unavailable' }}</p>
                    </article>
                    <article class="rounded-xl border border-gray-200 bg-white p-4 dark:border-white/10 dark:bg-white/5">
                        <p class="text-xs uppercase tracking-[0.14em] text-gray-500 dark:text-gray-400">Shipping amount</p>
                        <p class="mt-2 text-sm font-semibold text-gray-950 dark:text-white">IDR {{ number_format((int) $order->shippingLine->cost_amount) }}</p>
                    </article>
                </div>
            @else
                <div class="rounded-xl border border-dashed border-gray-300 bg-white/70 p-6 text-sm text-gray-600 dark:border-white/10 dark:bg-white/5 dark:text-gray-300">
                    Shipping method snapshot is not available for this order.
                </div>
            @endif
        </x-filament::section>

        <x-filament::section heading="Fulfillment actions" description="Shipment actions should appear only when the current payment and order state actually allows them.">
            <div class="flex flex-wrap gap-3">
                @if ($fulfillmentSummary['can_mark_packed'])
                    <form method="POST" action="{{ route('admin.orders.fulfillment.packed', ['order' => $order->id]) }}">
                        @csrf
                        <input type="hidden" name="return_to" value="delivery" />
                        <x-filament::button type="submit" color="gray" outlined>Mark as packed</x-filament::button>
                    </form>
                @endif

                @if ($fulfillmentSummary['can_mark_shipped'])
                    <form method="POST" action="{{ route('admin.orders.fulfillment.shipped', ['order' => $order->id]) }}">
                        @csrf
                        <input type="hidden" name="return_to" value="delivery" />
                        <x-filament::button type="submit" color="gray" outlined>Mark as shipped</x-filament::button>
                    </form>
                @endif
            </div>
        </x-filament::section>
    </div>
</x-filament-panels::page>

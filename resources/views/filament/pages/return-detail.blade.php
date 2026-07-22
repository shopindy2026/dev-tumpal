@php
    $money = static fn (int|string|null $value): string => 'IDR '.number_format((int) $value);
    /** @var \App\Models\OrderReturn $returnRecord */
    /** @var \App\Models\Order $order */
@endphp

<x-filament-panels::page>
    <div class="space-y-6">
        <x-filament::section :heading="__('Top summary')" :description="__('Review the return lifecycle at a glance.')">
            <div class="grid gap-4 md:grid-cols-2 xl:grid-cols-5">
                <article class="rounded-xl border border-gray-200 bg-white p-4 dark:border-white/10 dark:bg-white/5 xl:col-span-2">
                    <p class="text-xs uppercase tracking-[0.14em] text-gray-500 dark:text-gray-400">{{ __('Return') }}</p>
                    <p class="mt-2 text-sm font-semibold text-gray-950 dark:text-white">{{ $returnRecord->return_number }}</p>
                </article>
                <article class="rounded-xl border border-gray-200 bg-white p-4 dark:border-white/10 dark:bg-white/5">
                    <p class="text-xs uppercase tracking-[0.14em] text-gray-500 dark:text-gray-400">{{ __('Status') }}</p>
                    <div class="mt-2"><x-filament::badge :color="$returnRecord->statusColor()">{{ $returnRecord->statusLabel() }}</x-filament::badge></div>
                </article>
                <article class="rounded-xl border border-gray-200 bg-white p-4 dark:border-white/10 dark:bg-white/5">
                    <p class="text-xs uppercase tracking-[0.14em] text-gray-500 dark:text-gray-400">{{ __('Items') }}</p>
                    <p class="mt-2 text-sm font-semibold text-gray-950 dark:text-white">{{ $returnRecord->items->sum('quantity') }} {{ __('item(s)') }}</p>
                </article>
                <article class="rounded-xl border border-gray-200 bg-white p-4 dark:border-white/10 dark:bg-white/5">
                    <p class="text-xs uppercase tracking-[0.14em] text-gray-500 dark:text-gray-400">{{ __('Created') }}</p>
                    <p class="mt-2 text-sm font-semibold text-gray-950 dark:text-white">{{ $returnRecord->created_at?->format('Y-m-d H:i') ?? __('Not available') }}</p>
                </article>
            </div>
        </x-filament::section>

        <x-filament::section :heading="__('Linked order summary')" :description="__('Keep the return connected to the original order record.')">
            <div class="grid gap-4 md:grid-cols-3">
                <article class="rounded-xl border border-gray-200 bg-white p-4 dark:border-white/10 dark:bg-white/5">
                    <p class="text-xs uppercase tracking-[0.14em] text-gray-500 dark:text-gray-400">{{ __('Order') }}</p>
                    <p class="mt-2 text-sm font-semibold text-gray-950 dark:text-white">{{ $order->order_number }}</p>
                </article>
                <article class="rounded-xl border border-gray-200 bg-white p-4 dark:border-white/10 dark:bg-white/5">
                    <p class="text-xs uppercase tracking-[0.14em] text-gray-500 dark:text-gray-400">{{ __('Customer') }}</p>
                    <p class="mt-2 text-sm font-semibold text-gray-950 dark:text-white">{{ $order->shippingAddress?->recipient_name ?? $order->customer?->name ?? __('Customer unavailable') }}</p>
                </article>
                <article class="rounded-xl border border-gray-200 bg-white p-4 dark:border-white/10 dark:bg-white/5">
                    <p class="text-xs uppercase tracking-[0.14em] text-gray-500 dark:text-gray-400">{{ __('Order date') }}</p>
                    <p class="mt-2 text-sm font-semibold text-gray-950 dark:text-white">{{ $order->created_at?->format('Y-m-d H:i') ?? __('Not available') }}</p>
                </article>
            </div>
        </x-filament::section>

        <x-filament::section :heading="__('Returned items')" :description="__('Returned line items should stay easy to scan for restock and refund review.')">
            @if ($returnRecord->items->isNotEmpty())
                <div class="grid gap-3">
                    @foreach ($returnRecord->items as $item)
                        @php $orderItem = $item->orderItem; @endphp
                        <article class="rounded-xl border border-gray-200 bg-white p-4 dark:border-white/10 dark:bg-white/5">
                            <div class="grid gap-3 md:grid-cols-[minmax(0,1.8fr)_repeat(4,minmax(140px,0.45fr))]">
                                <div>
                                    <p class="text-sm font-semibold text-gray-950 dark:text-white">{{ $orderItem?->title_snapshot ?? __('Item unavailable') }}</p>
                                    <p class="mt-1 text-sm text-gray-600 dark:text-gray-300">{{ $orderItem?->variant_snapshot ?: __('Variant unavailable') }}</p>
                                    @if ($orderItem?->variant?->sku)
                                        <p class="mt-1 text-xs uppercase tracking-[0.14em] text-gray-500 dark:text-gray-400">SKU {{ $orderItem->variant->sku }}</p>
                                    @endif
                                </div>
                                <div>
                                    <p class="text-xs uppercase tracking-[0.14em] text-gray-500 dark:text-gray-400">{{ __('Returned quantity') }}</p>
                                    <p class="mt-2 text-sm font-semibold text-gray-950 dark:text-white">{{ $item->quantity }}</p>
                                </div>
                                <div>
                                    <p class="text-xs uppercase tracking-[0.14em] text-gray-500 dark:text-gray-400">{{ __('Restock') }}</p>
                                    <p class="mt-2 text-sm font-semibold text-gray-950 dark:text-white">{{ $item->restock_to_sellable ? __('Yes') : __('No') }}</p>
                                </div>
                                <div>
                                    <p class="text-xs uppercase tracking-[0.14em] text-gray-500 dark:text-gray-400">{{ __('Reason') }}</p>
                                    <p class="mt-2 text-sm font-semibold text-gray-950 dark:text-white">{{ $item->reason ?: __('Not provided') }}</p>
                                </div>
                                <div>
                                    <p class="text-xs uppercase tracking-[0.14em] text-gray-500 dark:text-gray-400">{{ __('Notes') }}</p>
                                    <p class="mt-2 text-sm font-semibold text-gray-950 dark:text-white">{{ $item->notes ?: __('Not provided') }}</p>
                                </div>
                            </div>
                        </article>
                    @endforeach
                </div>
            @else
                <div class="rounded-xl border border-dashed border-gray-300 bg-white/70 p-6 text-sm text-gray-600 dark:border-white/10 dark:bg-white/5 dark:text-gray-300">
                    {{ __('No returned items have been recorded on this return.') }}
                </div>
            @endif
        </x-filament::section>

        <x-filament::section :heading="__('Return notes / reason')" :description="__('Keep merchant notes visible without adding extra workflow complexity.')">
            <div class="rounded-xl border border-gray-200 bg-white p-4 dark:border-white/10 dark:bg-white/5">
                <p class="text-sm text-gray-600 dark:text-gray-300">{{ $returnRecord->reason ?: __('No return reason has been recorded yet.') }}</p>
                <p class="mt-2 text-sm text-gray-600 dark:text-gray-300">{{ $returnRecord->notes ?: __('No return notes have been recorded yet.') }}</p>
            </div>
        </x-filament::section>

        <x-filament::section :heading="__('Refund section')" :description="__('Refund progress stays separate from the return record so asynchronous provider work remains honest.')">
            <div class="grid gap-4 md:grid-cols-2 xl:grid-cols-5">
                <article class="rounded-xl border border-gray-200 bg-white p-4 dark:border-white/10 dark:bg-white/5 xl:col-span-2">
                    <p class="text-xs uppercase tracking-[0.14em] text-gray-500 dark:text-gray-400">{{ __('Refund status') }}</p>
                    <div class="mt-2"><x-filament::badge :color="$refundSummary['status_color'] ?? 'gray'">{{ $refundSummary['status_label'] ?? __('No refund') }}</x-filament::badge></div>
                    <p class="mt-2 text-sm text-gray-600 dark:text-gray-300">{{ $refundSummary['helper'] ?? __('No refund has been requested yet.') }}</p>
                </article>
                <article class="rounded-xl border border-gray-200 bg-white p-4 dark:border-white/10 dark:bg-white/5">
                    <p class="text-xs uppercase tracking-[0.14em] text-gray-500 dark:text-gray-400">{{ __('Refunded amount') }}</p>
                    <p class="mt-2 text-sm font-semibold text-gray-950 dark:text-white">{{ $money($refundSummary['refunded_amount'] ?? 0) }}</p>
                </article>
                <article class="rounded-xl border border-gray-200 bg-white p-4 dark:border-white/10 dark:bg-white/5">
                    <p class="text-xs uppercase tracking-[0.14em] text-gray-500 dark:text-gray-400">{{ __('Latest refund') }}</p>
                    <p class="mt-2 text-sm font-semibold text-gray-950 dark:text-white">{{ $refundSummary['latestRefund']?->refund_number ?? __('Not available') }}</p>
                </article>
                <article class="rounded-xl border border-gray-200 bg-white p-4 dark:border-white/10 dark:bg-white/5">
                    <p class="text-xs uppercase tracking-[0.14em] text-gray-500 dark:text-gray-400">{{ __('Refund mode') }}</p>
                    <p class="mt-2 text-sm font-semibold text-gray-950 dark:text-white">{{ $refundSummary['latest_refund_mode'] ?? __('No refund mode yet') }}</p>
                </article>
                <article class="rounded-xl border border-gray-200 bg-white p-4 dark:border-white/10 dark:bg-white/5">
                    <p class="text-xs uppercase tracking-[0.14em] text-gray-500 dark:text-gray-400">{{ __('Latest refund amount') }}</p>
                    <p class="mt-2 text-sm font-semibold text-gray-950 dark:text-white">{{ $money($refundSummary['latest_refund_amount'] ?? 0) }}</p>
                </article>
            </div>
            @if (($refundSummary['latest_failure_message'] ?? null) || ($refundSummary['latest_payment_request_id'] ?? null))
                <div class="mt-4 grid gap-4 md:grid-cols-2">
                    <article class="rounded-xl border border-gray-200 bg-white p-4 text-sm text-gray-600 dark:border-white/10 dark:bg-white/5 dark:text-gray-300">
                        <p class="font-semibold text-gray-950 dark:text-white">{{ __('Provider-backed linkage') }}</p>
                        <p class="mt-2">{{ $refundSummary['latest_payment_request_id'] ? __('Original payment request: :id', ['id' => $refundSummary['latest_payment_request_id']]) : __('No provider payment-request link was recorded for this refund.') }}</p>
                    </article>
                    <article class="rounded-xl border border-gray-200 bg-white p-4 text-sm text-gray-600 dark:border-white/10 dark:bg-white/5 dark:text-gray-300">
                        <p class="font-semibold text-gray-950 dark:text-white">{{ __('Failure detail') }}</p>
                        <p class="mt-2">{{ $refundSummary['latest_failure_message'] ?? __('No failure detail recorded.') }}</p>
                    </article>
                </div>
            @endif
        </x-filament::section>

        <x-filament::section :heading="__('Actions')" :description="__('Return and refund actions should remain easy to reach from the detail view.')">
            <div class="flex flex-wrap gap-3">
                <x-filament::button tag="a" href="{{ url('/admin/returns') }}" color="gray" outlined size="sm">{{ __('Back to returns') }}</x-filament::button>
                @if ($canViewOrders ?? false)
                    <x-filament::button tag="a" href="{{ url('/admin/orders/'.$order->id) }}" color="gray" outlined size="sm">{{ __('View full order details') }}</x-filament::button>
                @endif
                @if (in_array((string) $returnRecord->status, [\App\Models\OrderReturn::STATUS_OPEN, \App\Models\OrderReturn::STATUS_PROCESSING], true))
                    <form method="POST" action="{{ route('admin.returns.complete', ['returnRecord' => $returnRecord->id]) }}">
                        @csrf
                        <x-filament::button type="submit" size="sm">{{ __('Mark completed') }}</x-filament::button>
                    </form>
                    <form method="POST" action="{{ route('admin.returns.cancel', ['returnRecord' => $returnRecord->id]) }}">
                        @csrf
                        <x-filament::button type="submit" size="sm" color="gray" outlined>{{ __('Cancel return') }}</x-filament::button>
                    </form>
                @endif
                @if (($orderRefundContext['transaction'] ?? null) && ($orderRefundContext['remaining_refundable_amount'] ?? 0) > 0)
                    @if ($orderRefundContext['automatic_supported'] ?? false)
                        <x-filament::button tag="a" href="{{ url('/admin/orders/'.$order->id.'/refunds/create?return_id='.$returnRecord->id) }}" size="sm">{{ __('Request refund') }}</x-filament::button>
                    @endif
                    @if ($orderRefundContext['manual_supported'] ?? false)
                        <x-filament::button tag="a" href="{{ url('/admin/orders/'.$order->id.'/refunds/create?return_id='.$returnRecord->id.'&mode=manual') }}" size="sm" color="gray" outlined>{{ __('Record manual refund') }}</x-filament::button>
                    @endif
                @endif
            </div>
        </x-filament::section>
    </div>
</x-filament-panels::page>

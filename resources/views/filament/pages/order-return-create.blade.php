@php
    $money = static fn (int|string|null $value): string => 'IDR '.number_format((int) $value);
    /** @var \App\Models\Order $order */
@endphp

<x-filament-panels::page>
    <form method="POST" action="{{ route('admin.orders.returns.store', ['order' => $order->id]) }}" class="space-y-6">
        @csrf

        @if ($errors->any())
            <x-filament::section>
                <div class="rounded-xl border border-danger-200 bg-danger-50 p-4 text-sm text-danger-700 dark:border-danger-500/30 dark:bg-danger-500/10 dark:text-danger-300">
                    <p class="font-semibold">{{ __('Please fix the highlighted return details.') }}</p>
                    <ul class="mt-2 list-disc space-y-1 pl-5">
                        @foreach ($errors->all() as $error)
                            <li>{{ $error }}</li>
                        @endforeach
                    </ul>
                </div>
            </x-filament::section>
        @endif

        <div class="flex flex-wrap items-center justify-between gap-3">
            <x-filament::button tag="a" href="{{ url('/admin/orders/'.$order->id) }}" color="gray" outlined icon="heroicon-m-arrow-left" size="sm">
                {{ __('Back to order') }}
            </x-filament::button>
            <x-filament::badge color="gray">{{ __('Return flow') }}</x-filament::badge>
        </div>

        <x-filament::section :heading="__('Order summary')" :description="__('Use the stored order snapshot before selecting items to return.')">
            <div class="grid gap-4 md:grid-cols-2 xl:grid-cols-4">
                <article class="rounded-xl border border-gray-200 bg-white p-4 dark:border-white/10 dark:bg-white/5 xl:col-span-2">
                    <p class="text-xs uppercase tracking-[0.14em] text-gray-500 dark:text-gray-400">{{ __('Order') }}</p>
                    <p class="mt-2 text-sm font-semibold text-gray-950 dark:text-white">{{ $order->order_number }}</p>
                    <p class="mt-2 text-sm text-gray-600 dark:text-gray-300">{{ $order->created_at?->format('Y-m-d H:i') ?? __('Not available') }}</p>
                </article>
                <article class="rounded-xl border border-gray-200 bg-white p-4 dark:border-white/10 dark:bg-white/5">
                    <p class="text-xs uppercase tracking-[0.14em] text-gray-500 dark:text-gray-400">{{ __('Payment status') }}</p>
                    <div class="mt-2"><x-filament::badge :color="$order->paymentStatusColor()" :icon="$order->paymentStatusIcon()">{{ $order->paymentStatusLabel() }}</x-filament::badge></div>
                </article>
                <article class="rounded-xl border border-gray-200 bg-white p-4 dark:border-white/10 dark:bg-white/5">
                    <p class="text-xs uppercase tracking-[0.14em] text-gray-500 dark:text-gray-400">{{ __('Order total') }}</p>
                    <p class="mt-2 text-sm font-semibold text-gray-950 dark:text-white">{{ $money($order->total_amount) }}</p>
                </article>
            </div>
        </x-filament::section>

        <x-filament::section :heading="__('Return items selection')" :description="__('Choose the quantities that are actually being returned, then decide whether each line should be restocked.')">
            @php $returnableItems = collect($eligibleItems)->where('is_returnable', true); @endphp
            @if ($returnableItems->isNotEmpty())
                <div class="grid gap-3">
                    @foreach ($eligibleItems as $item)
                        @php
                            /** @var \App\Models\OrderItem $orderItem */
                            $orderItem = $item['order_item'];
                            $fieldPrefix = 'items.'.$orderItem->id;
                            $remainingQuantity = (int) $item['remaining_returnable_quantity'];
                        @endphp
                        @if ($remainingQuantity > 0)
                            <article class="rounded-xl border border-gray-200 bg-white p-4 dark:border-white/10 dark:bg-white/5">
                                <div class="grid gap-4 md:grid-cols-[minmax(0,1.8fr)_repeat(4,minmax(150px,0.45fr))]">
                                    <div>
                                        <p class="text-sm font-semibold text-gray-950 dark:text-white">{{ $orderItem->title_snapshot }}</p>
                                        <p class="mt-1 text-sm text-gray-600 dark:text-gray-300">{{ $orderItem->variant_snapshot ?: __('Variant unavailable') }}</p>
                                        @if ($orderItem->variant?->sku)
                                            <p class="mt-1 text-xs uppercase tracking-[0.14em] text-gray-500 dark:text-gray-400">SKU {{ $orderItem->variant->sku }}</p>
                                        @endif
                                    </div>

                                    <div>
                                        <p class="text-xs uppercase tracking-[0.14em] text-gray-500 dark:text-gray-400">{{ __('Purchased quantity') }}</p>
                                        <p class="mt-2 text-sm font-semibold text-gray-950 dark:text-white">{{ $orderItem->quantity }}</p>
                                    </div>

                                    <div>
                                        <p class="text-xs uppercase tracking-[0.14em] text-gray-500 dark:text-gray-400">{{ __('Already returned') }}</p>
                                        <p class="mt-2 text-sm font-semibold text-gray-950 dark:text-white">{{ $item['already_returned_quantity'] }}</p>
                                    </div>

                                    <div>
                                        <p class="text-xs uppercase tracking-[0.14em] text-gray-500 dark:text-gray-400">{{ __('Remaining returnable') }}</p>
                                        <p class="mt-2 text-sm font-semibold text-gray-950 dark:text-white">{{ $remainingQuantity }}</p>
                                    </div>

                                    <div class="space-y-2">
                                        <label for="return_quantity_{{ $orderItem->id }}" class="text-sm font-medium text-gray-700 dark:text-gray-300">{{ __('Return quantity') }}</label>
                                        <x-filament::input.wrapper>
                                            <x-filament::input
                                                id="return_quantity_{{ $orderItem->id }}"
                                                type="number"
                                                name="items[{{ $orderItem->id }}][quantity]"
                                                min="0"
                                                max="{{ $remainingQuantity }}"
                                                value="{{ old($fieldPrefix.'.quantity', 0) }}"
                                                placeholder="0"
                                            />
                                        </x-filament::input.wrapper>
                                        @error($fieldPrefix.'.quantity')
                                            <p class="text-sm text-danger-600 dark:text-danger-400">{{ $message }}</p>
                                        @enderror
                                    </div>
                                </div>

                                <div class="mt-4 grid gap-4 md:grid-cols-[minmax(0,0.8fr)_repeat(2,minmax(0,1fr))] md:items-start">
                                    <div>
                                        <input type="hidden" name="items[{{ $orderItem->id }}][restock_to_sellable]" value="0">
                                        <label class="flex items-start gap-3 rounded-xl border border-gray-200 bg-gray-50 p-3 text-sm text-gray-600 dark:border-white/10 dark:bg-white/5 dark:text-gray-300">
                                            <input type="checkbox" name="items[{{ $orderItem->id }}][restock_to_sellable]" value="1" class="mt-1 rounded border-gray-300 text-primary-600 focus:ring-primary-600" @checked(old($fieldPrefix.'.restock_to_sellable', false))>
                                            <span>
                                                <span class="font-medium text-gray-950 dark:text-white">{{ __('Restock this item') }}</span>
                                                <span class="mt-1 block">{{ __('Turn this on if the returned item should go back into sellable stock.') }}</span>
                                            </span>
                                        </label>
                                    </div>

                                    <div class="space-y-2">
                                        <label for="item_reason_{{ $orderItem->id }}" class="text-sm font-medium text-gray-700 dark:text-gray-300">{{ __('Item reason') }}</label>
                                        <x-filament::input.wrapper>
                                            <x-filament::input id="item_reason_{{ $orderItem->id }}" type="text" name="items[{{ $orderItem->id }}][reason]" value="{{ old($fieldPrefix.'.reason') }}" :placeholder="__('Optional item reason')" />
                                        </x-filament::input.wrapper>
                                    </div>

                                    <div class="space-y-2">
                                        <label for="item_notes_{{ $orderItem->id }}" class="text-sm font-medium text-gray-700 dark:text-gray-300">{{ __('Item notes') }}</label>
                                        <x-filament::input.wrapper>
                                            <x-filament::input id="item_notes_{{ $orderItem->id }}" type="text" name="items[{{ $orderItem->id }}][notes]" value="{{ old($fieldPrefix.'.notes') }}" :placeholder="__('Optional item notes')" />
                                        </x-filament::input.wrapper>
                                    </div>
                                </div>
                            </article>
                        @endif
                    @endforeach
                </div>
            @else
                <div class="rounded-xl border border-dashed border-gray-300 bg-white/70 p-6 text-sm text-gray-600 dark:border-white/10 dark:bg-white/5 dark:text-gray-300">
                    {{ __('This order has no returnable items yet.') }}
                </div>
            @endif
        </x-filament::section>

        <x-filament::section :heading="__('Return details')" :description="__('Capture the merchant-facing return reason and internal notes.')">
            <div class="grid gap-4 md:grid-cols-2">
                <div class="space-y-2">
                    <label for="return_reason" class="text-sm font-medium text-gray-700 dark:text-gray-300">{{ __('Return reason') }}</label>
                    <x-filament::input.wrapper>
                        <x-filament::input id="return_reason" type="text" name="reason" value="{{ old('reason') }}" :placeholder="__('Optional return reason')" />
                    </x-filament::input.wrapper>
                </div>
                <div class="space-y-2">
                    <label for="return_notes" class="text-sm font-medium text-gray-700 dark:text-gray-300">{{ __('Return notes') }}</label>
                    <x-filament::input.wrapper>
                        <x-filament::input id="return_notes" type="text" name="notes" value="{{ old('notes') }}" :placeholder="__('Optional internal notes')" />
                    </x-filament::input.wrapper>
                </div>
            </div>
        </x-filament::section>

        <x-filament::section :heading="__('Refund section entry')" :description="__('Refund handling stays separate so the merchant can decide whether to request a refund now or later.')">
            <div class="grid gap-4 md:grid-cols-2">
                <article class="rounded-xl border border-gray-200 bg-white p-4 dark:border-white/10 dark:bg-white/5">
                    <p class="text-xs uppercase tracking-[0.14em] text-gray-500 dark:text-gray-400">{{ __('Refund handling') }}</p>
                    <p class="mt-2 text-sm font-semibold text-gray-950 dark:text-white">{{ __('Create return first, then decide whether to refund now') }}</p>
                    <p class="mt-2 text-sm text-gray-600 dark:text-gray-300">{{ $refundContext['helper'] ?? __('Refund handling will be available after the return is created.') }}</p>
                </article>
                <article class="rounded-xl border border-gray-200 bg-white p-4 dark:border-white/10 dark:bg-white/5">
                    <p class="text-xs uppercase tracking-[0.14em] text-gray-500 dark:text-gray-400">{{ __('Payment context') }}</p>
                    <p class="mt-2 text-sm font-semibold text-gray-950 dark:text-white">{{ ($refundContext['transaction'] ?? null) ? __('A payment transaction exists for this order') : __('No payment transaction yet') }}</p>
                    <p class="mt-2 text-sm text-gray-600 dark:text-gray-300">{{ __('Automatic refund remains provider-dependent and should only be requested after the return record is created.') }}</p>
                </article>
            </div>
        </x-filament::section>

        <x-filament::section :heading="__('Review / actions')" :description="__('Confirm the return details before saving.')">
            <div class="flex flex-wrap gap-3">
                <x-filament::button type="submit" size="sm" name="continue_to_refund" value="0">{{ __('Create return') }}</x-filament::button>
                <x-filament::button type="submit" size="sm" color="gray" outlined name="continue_to_refund" value="1">{{ __('Create return & continue to refund') }}</x-filament::button>
                <x-filament::button tag="a" href="{{ url('/admin/orders/'.$order->id) }}" size="sm" color="gray" outlined>{{ __('Cancel') }}</x-filament::button>
            </div>
        </x-filament::section>
    </form>
</x-filament-panels::page>

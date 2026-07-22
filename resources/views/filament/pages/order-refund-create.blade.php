@php
    $money = static fn (int|string|null $value): string => 'IDR '.number_format((int) $value);
    /** @var \App\Models\Order $order */
    /** @var \App\Models\Transaction|null $transaction */
    $remainingRefundableAmount = (int) ($refundContext['remaining_refundable_amount'] ?? 0);
    $automaticSupported = (bool) ($refundContext['automatic_supported'] ?? false);
    $manualSupported = (bool) ($refundContext['manual_supported'] ?? false);
@endphp

<x-filament-panels::page>
    <form method="POST" action="{{ $transaction ? route('admin.transactions.refund-requests.store', ['transaction' => $transaction->id]) : '#' }}" class="space-y-6">
        @csrf

        @if ($errors->any())
            <x-filament::section>
                <div class="rounded-xl border border-danger-200 bg-danger-50 p-4 text-sm text-danger-700 dark:border-danger-500/30 dark:bg-danger-500/10 dark:text-danger-300">
                    <p class="font-semibold">{{ __('Please fix the refund details.') }}</p>
                    <ul class="mt-2 list-disc space-y-1 pl-5">
                        @foreach ($errors->all() as $error)
                            <li>{{ $error }}</li>
                        @endforeach
                    </ul>
                </div>
            </x-filament::section>
        @endif

        <div class="flex flex-wrap items-center justify-between gap-3">
            <x-filament::button tag="a" href="{{ $linkedReturn ? url('/admin/returns/'.$linkedReturn->id) : url('/admin/orders/'.$order->id) }}" color="gray" outlined icon="heroicon-m-arrow-left" size="sm">
                {{ $linkedReturn ? __('Back to return') : __('Back to order') }}
            </x-filament::button>
            <x-filament::badge color="gray">{{ __('Refund flow') }}</x-filament::badge>
        </div>

        @if ($transaction)
            <input type="hidden" name="return_id" value="{{ $linkedReturn?->id }}">
            <input type="hidden" name="redirect_context" value="{{ $linkedReturn ? 'return' : 'order' }}">
        @endif

        <x-filament::section :heading="__('Transaction / payment summary')" :description="__('Use the payment record as the source of truth for refund handling.')">
            <div class="grid gap-4 md:grid-cols-2 xl:grid-cols-4">
                <article class="rounded-xl border border-gray-200 bg-white p-4 dark:border-white/10 dark:bg-white/5 xl:col-span-2">
                    <p class="text-xs uppercase tracking-[0.14em] text-gray-500 dark:text-gray-400">{{ __('Transaction') }}</p>
                    <p class="mt-2 text-sm font-semibold text-gray-950 dark:text-white">{{ $transaction?->transaction_number ?? __('No transaction available') }}</p>
                    <p class="mt-2 text-sm text-gray-600 dark:text-gray-300">{{ $order->order_number }}</p>
                </article>
                <article class="rounded-xl border border-gray-200 bg-white p-4 dark:border-white/10 dark:bg-white/5">
                    <p class="text-xs uppercase tracking-[0.14em] text-gray-500 dark:text-gray-400">{{ __('Gross amount') }}</p>
                    <p class="mt-2 text-sm font-semibold text-gray-950 dark:text-white">{{ $money($transaction?->gross_amount ?? $order->total_amount) }}</p>
                </article>
                <article class="rounded-xl border border-gray-200 bg-white p-4 dark:border-white/10 dark:bg-white/5">
                    <p class="text-xs uppercase tracking-[0.14em] text-gray-500 dark:text-gray-400">{{ __('Refund status') }}</p>
                    <div class="mt-2"><x-filament::badge :color="$refundContext['status_color'] ?? 'gray'">{{ $refundContext['status_label'] ?? __('No refund') }}</x-filament::badge></div>
                </article>
            </div>
            <div class="mt-4 grid gap-4 md:grid-cols-2 xl:grid-cols-3">
                <article class="rounded-xl border border-gray-200 bg-white p-4 dark:border-white/10 dark:bg-white/5">
                    <p class="text-xs uppercase tracking-[0.14em] text-gray-500 dark:text-gray-400">{{ __('Already refunded') }}</p>
                    <p class="mt-2 text-sm font-semibold text-gray-950 dark:text-white">{{ $money($refundContext['refunded_amount'] ?? 0) }}</p>
                </article>
                <article class="rounded-xl border border-gray-200 bg-white p-4 dark:border-white/10 dark:bg-white/5">
                    <p class="text-xs uppercase tracking-[0.14em] text-gray-500 dark:text-gray-400">{{ __('Remaining refundable') }}</p>
                    <p class="mt-2 text-sm font-semibold text-gray-950 dark:text-white">{{ $money($remainingRefundableAmount) }}</p>
                </article>
                <article class="rounded-xl border border-gray-200 bg-white p-4 dark:border-white/10 dark:bg-white/5">
                    <p class="text-xs uppercase tracking-[0.14em] text-gray-500 dark:text-gray-400">{{ __('Linked return') }}</p>
                    <p class="mt-2 text-sm font-semibold text-gray-950 dark:text-white">{{ $linkedReturn?->return_number ?? __('No linked return') }}</p>
                </article>
                <article class="rounded-xl border border-gray-200 bg-white p-4 dark:border-white/10 dark:bg-white/5">
                    <p class="text-xs uppercase tracking-[0.14em] text-gray-500 dark:text-gray-400">{{ __('Original payment request') }}</p>
                    <p class="mt-2 text-sm font-semibold text-gray-950 dark:text-white">{{ $refundContext['latest_payment_request_id'] ?? $transaction?->provider_payment_request_id ?? __('Not available') }}</p>
                </article>
            </div>
        </x-filament::section>

        <x-filament::section :heading="__('Refund amount')" :description="__('Choose how much to refund before selecting the refund mode.')">
            <div class="grid gap-4 md:grid-cols-2">
                <div class="space-y-2">
                    <label for="refund_amount" class="text-sm font-medium text-gray-700 dark:text-gray-300">{{ __('Refund amount') }}</label>
                    <x-filament::input.wrapper>
                        <x-filament::input id="refund_amount" type="number" name="amount" min="1" max="{{ max(1, $remainingRefundableAmount) }}" step="1" value="{{ old('amount', $remainingRefundableAmount) }}" />
                    </x-filament::input.wrapper>
                    <p class="text-sm text-gray-500 dark:text-gray-400">{{ __('Refund amount must not exceed the remaining refundable amount.') }}</p>
                </div>

                <div class="rounded-xl border border-gray-200 bg-gray-50 p-4 text-sm text-gray-600 dark:border-white/10 dark:bg-white/5 dark:text-gray-300">
                    <p class="font-semibold text-gray-950 dark:text-white">{{ __('Review note') }}</p>
                    <p class="mt-2 leading-7">{{ $refundContext['helper'] ?? __('Refund handling stays truthful: provider-backed requests are asynchronous and manual refunds are recorded separately.') }}</p>
                </div>
            </div>
        </x-filament::section>

        <x-filament::section :heading="__('Refund mode')" :description="__('Only show provider refunds when the payment path supports them.')">
            <div class="grid gap-4 md:grid-cols-2">
                @if ($automaticSupported)
                    <article class="rounded-xl border border-success-200 bg-white p-4 dark:border-success-500/30 dark:bg-white/5">
                        <div class="flex items-center justify-between gap-3">
                            <p class="text-sm font-semibold text-gray-950 dark:text-white">{{ __('Provider refund') }}</p>
                            <x-filament::badge color="success">{{ __('Available') }}</x-filament::badge>
                        </div>
                            <p class="mt-2 text-sm text-gray-600 dark:text-gray-300">{{ $refundContext['automatic_helper'] ?? __('The system refunds the original payment request and waits for provider confirmation.') }}</p>
                    </article>
                @else
                    <article class="rounded-xl border border-gray-200 bg-white p-4 dark:border-white/10 dark:bg-white/5">
                        <div class="flex items-center justify-between gap-3">
                            <p class="text-sm font-semibold text-gray-950 dark:text-white">{{ __('Provider refund') }}</p>
                            <x-filament::badge color="gray">{{ __('Unavailable') }}</x-filament::badge>
                        </div>
                        <p class="mt-2 text-sm text-gray-600 dark:text-gray-300">{{ __('Provider refund is not available for this payment path.') }}</p>
                    </article>
                @endif

                <article class="rounded-xl border border-gray-200 bg-white p-4 dark:border-white/10 dark:bg-white/5">
                    <div class="flex items-center justify-between gap-3">
                        <p class="text-sm font-semibold text-gray-950 dark:text-white">{{ __('Manual refund') }}</p>
                        <x-filament::badge color="gray">{{ $manualSupported ? __('Available') : __('Unavailable') }}</x-filament::badge>
                    </div>
                    <p class="mt-2 text-sm text-gray-600 dark:text-gray-300">{{ $refundContext['manual_helper'] ?? __('You will refund the customer outside the system and record it here.') }}</p>
                </article>
            </div>
            <p class="mt-4 text-sm text-gray-600 dark:text-gray-300">{{ $refundContext['mode_truth'] ?? '' }}</p>
        </x-filament::section>

        <x-filament::section :heading="__('Reason / notes')" :description="__('Capture why this refund is being requested or recorded.')">
            <div class="grid gap-4 md:grid-cols-2">
                <div class="space-y-2">
                    <label for="refund_reason" class="text-sm font-medium text-gray-700 dark:text-gray-300">{{ __('Reason') }}</label>
                    <x-filament::input.wrapper>
                        <x-filament::input id="refund_reason" type="text" name="reason" value="{{ old('reason') }}" :placeholder="__('Optional refund reason')" />
                    </x-filament::input.wrapper>
                </div>
                <div class="space-y-2">
                    <label for="refund_notes" class="text-sm font-medium text-gray-700 dark:text-gray-300">{{ __('Notes') }}</label>
                    <x-filament::input.wrapper>
                        <x-filament::input id="refund_notes" type="text" name="notes" value="{{ old('notes') }}" :placeholder="__('Optional refund notes')" />
                    </x-filament::input.wrapper>
                </div>
            </div>
        </x-filament::section>

        <x-filament::section :heading="__('Review / actions')" :description="__('Submit an automatic refund request or record a manual refund truthfully.')">
            @if ($transaction && $remainingRefundableAmount > 0)
                <div class="flex flex-wrap gap-3">
                    @if ($automaticSupported)
                        <x-filament::button type="submit" size="sm" name="mode" value="automatic">{{ __('Submit refund request') }}</x-filament::button>
                    @endif
                    @if ($manualSupported)
                        <x-filament::button type="submit" size="sm" color="gray" outlined name="mode" value="manual">{{ __('Record manual refund') }}</x-filament::button>
                    @endif
                    <x-filament::button tag="a" href="{{ $linkedReturn ? url('/admin/returns/'.$linkedReturn->id) : url('/admin/orders/'.$order->id) }}" size="sm" color="gray" outlined>{{ __('Cancel') }}</x-filament::button>
                </div>
            @else
                <div class="rounded-xl border border-dashed border-gray-300 bg-white/70 p-6 text-sm text-gray-600 dark:border-white/10 dark:bg-white/5 dark:text-gray-300">
                    {{ __('Refund creation is unavailable because this order does not have a refundable transaction or there is no refundable amount remaining.') }}
                </div>
            @endif
        </x-filament::section>
    </form>
</x-filament-panels::page>

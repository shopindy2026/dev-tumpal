@php($money = fn ($value) => 'IDR '.number_format((int) $value))

<x-filament-panels::page>
    <div class="mx-auto grid max-w-4xl gap-6">
        <x-filament::section :heading="__('merchant.finance.payout_detail.summary_heading')">
            <div class="grid gap-4 md:grid-cols-2">
                <article class="rounded-xl border border-gray-200 bg-white p-4 dark:border-white/10 dark:bg-white/5">
                    <p class="text-xs uppercase tracking-[0.14em] text-gray-500 dark:text-gray-400">{{ __('merchant.finance.payout_detail.payout_number') }}</p>
                    <p class="mt-2 text-sm font-semibold text-gray-950 dark:text-white">{{ $payout->payout_number }}</p>
                    <p class="mt-2 text-sm text-gray-600 dark:text-gray-300">{{ __('merchant.finance.payout_detail.requested_at', ['date' => $payout->requested_at?->format('Y-m-d H:i')]) }}</p>
                </article>
                <article class="rounded-xl border border-gray-200 bg-white p-4 dark:border-white/10 dark:bg-white/5">
                    <p class="text-xs uppercase tracking-[0.14em] text-gray-500 dark:text-gray-400">{{ __('merchant.finance.payout_detail.amount_status') }}</p>
                    <p class="mt-2 text-sm font-semibold text-gray-950 dark:text-white">{{ $money($payout->amount) }}</p>
                    <div class="mt-2"><x-filament::badge :color="$payout->statusColor()">{{ $payout->merchantStatusLabel() }}</x-filament::badge></div>
                    <p class="mt-2 text-sm text-gray-600 dark:text-gray-300">{{ __('merchant.finance.payout_detail.finalized_at', ['date' => $payout->finalizedAt()?->format('Y-m-d H:i') ?? __('merchant.finance.payout_detail.not_yet')]) }}</p>
                </article>
            </div>
        </x-filament::section>

        <x-filament::section :heading="__('merchant.finance.payout_detail.destination_heading')">
            <div class="grid gap-3 md:grid-cols-3">
                <article class="rounded-xl border border-gray-200 bg-white p-4 dark:border-white/10 dark:bg-white/5">
                    <p class="text-xs uppercase tracking-[0.14em] text-gray-500 dark:text-gray-400">{{ __('merchant.finance.payout_detail.bank_code') }}</p>
                    <p class="mt-2 text-sm font-semibold text-gray-950 dark:text-white">{{ strtoupper($payout->bank_code) }}</p>
                </article>
                <article class="rounded-xl border border-gray-200 bg-white p-4 dark:border-white/10 dark:bg-white/5">
                    <p class="text-xs uppercase tracking-[0.14em] text-gray-500 dark:text-gray-400">{{ __('merchant.finance.payout_detail.account_holder') }}</p>
                    <p class="mt-2 text-sm font-semibold text-gray-950 dark:text-white">{{ $payout->bank_account_name }}</p>
                </article>
                <article class="rounded-xl border border-gray-200 bg-white p-4 dark:border-white/10 dark:bg-white/5">
                    <p class="text-xs uppercase tracking-[0.14em] text-gray-500 dark:text-gray-400">{{ __('merchant.finance.payout_detail.account_number') }}</p>
                    <p class="mt-2 text-sm font-semibold text-gray-950 dark:text-white">{{ $payout->maskedAccountNumber() }}</p>
                </article>
            </div>
        </x-filament::section>

        <x-filament::section :heading="__('merchant.finance.payout_detail.timeline_heading')">
            <div class="grid gap-3">
                @foreach ([
                    __('merchant.finance.payout_detail.timeline_requested') => $payout->requested_at,
                    __('merchant.finance.payout_detail.timeline_approved') => $payout->approved_at,
                    __('merchant.finance.payout_detail.timeline_pending') => $payout->processing_at,
                    $payout->status === \App\Models\PayoutRequest::STATUS_COMPLETED ? __('merchant.finance.payout_detail.timeline_paid') : ($payout->status === \App\Models\PayoutRequest::STATUS_REJECTED ? __('merchant.finance.payout_detail.timeline_rejected') : __('merchant.finance.payout_detail.timeline_failed')) => $payout->finalizedAt(),
                ] as $label => $timestamp)
                    <article class="rounded-xl border border-gray-200 bg-white p-4 dark:border-white/10 dark:bg-white/5">
                        <div class="flex items-center justify-between gap-3">
                            <p class="text-sm font-semibold text-gray-950 dark:text-white">{{ $label }}</p>
                            <span class="text-sm text-gray-600 dark:text-gray-300">{{ $timestamp?->format('Y-m-d H:i') ?? __('merchant.finance.payout_detail.time_empty') }}</span>
                        </div>
                    </article>
                @endforeach
                @if ($payout->failure_reason)
                    <p class="text-sm text-danger-600 dark:text-danger-400">{{ $payout->failure_reason }}</p>
                @endif
            </div>
        </x-filament::section>

        <x-filament::section :heading="__('merchant.finance.payout_detail.impact_heading')">
            <div class="grid gap-2 text-sm text-gray-600 dark:text-gray-300">
                <p>{{ __('merchant.finance.payout_detail.impact_request') }}</p>
                <p>{{ __('merchant.finance.payout_detail.impact_completed') }}</p>
                <p>{{ __('merchant.finance.payout_detail.impact_fee') }}</p>
                <p>{{ __('merchant.finance.payout_detail.impact_failed') }}</p>
            </div>
        </x-filament::section>
    </div>
</x-filament-panels::page>

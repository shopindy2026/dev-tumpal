@php($money = fn ($value) => 'IDR '.number_format((int) $value))

<x-filament-panels::page>
    <div class="mx-auto grid max-w-4xl gap-6">
        <x-filament::section heading="Payout request summary">
            <div class="grid gap-4 md:grid-cols-2">
                <article class="rounded-xl border border-gray-200 bg-white p-4 dark:border-white/10 dark:bg-white/5">
                    <p class="text-xs uppercase tracking-[0.14em] text-gray-500 dark:text-gray-400">Store</p>
                    <p class="mt-2 text-sm font-semibold text-gray-950 dark:text-white">{{ $payout->store?->name ?? 'Unknown store' }}</p>
                    <p class="mt-2 text-sm text-gray-600 dark:text-gray-300">{{ $payout->payout_number }}</p>
                </article>
                <article class="rounded-xl border border-gray-200 bg-white p-4 dark:border-white/10 dark:bg-white/5">
                    <p class="text-xs uppercase tracking-[0.14em] text-gray-500 dark:text-gray-400">Amount and status</p>
                    <p class="mt-2 text-sm font-semibold text-gray-950 dark:text-white">{{ $money($payout->amount) }}</p>
                    <div class="mt-2"><x-filament::badge :color="$payout->statusColor()">{{ $payout->statusLabel() }}</x-filament::badge></div>
                </article>
            </div>
        </x-filament::section>

        <x-filament::section heading="Owned payout context">
            <div class="grid gap-3 md:grid-cols-3">
                <article class="rounded-xl border border-gray-200 bg-white p-4 dark:border-white/10 dark:bg-white/5">
                    <p class="text-xs uppercase tracking-[0.14em] text-gray-500 dark:text-gray-400">Payout ID</p>
                    <p class="mt-2 text-sm font-semibold text-gray-950 dark:text-white">{{ $payout->payoutId() ?: 'Pending provider id' }}</p>
                </article>
                <article class="rounded-xl border border-gray-200 bg-white p-4 dark:border-white/10 dark:bg-white/5">
                    <p class="text-xs uppercase tracking-[0.14em] text-gray-500 dark:text-gray-400">Owned sub-account context</p>
                    <p class="mt-2 text-sm font-semibold text-gray-950 dark:text-white">{{ $payout->subAccountContext() ?: 'Not captured' }}</p>
                </article>
                <article class="rounded-xl border border-gray-200 bg-white p-4 dark:border-white/10 dark:bg-white/5">
                    <p class="text-xs uppercase tracking-[0.14em] text-gray-500 dark:text-gray-400">Requested by</p>
                    <p class="mt-2 text-sm font-semibold text-gray-950 dark:text-white">{{ $payout->requestedByLabel() }}</p>
                </article>
            </div>
        </x-filament::section>

        <x-filament::section heading="Destination details">
            <div class="grid gap-3 md:grid-cols-3">
                <article class="rounded-xl border border-gray-200 bg-white p-4 dark:border-white/10 dark:bg-white/5">
                    <p class="text-xs uppercase tracking-[0.14em] text-gray-500 dark:text-gray-400">Bank / channel</p>
                    <p class="mt-2 text-sm font-semibold text-gray-950 dark:text-white">{{ strtoupper($payout->bank_code) }}</p>
                </article>
                <article class="rounded-xl border border-gray-200 bg-white p-4 dark:border-white/10 dark:bg-white/5">
                    <p class="text-xs uppercase tracking-[0.14em] text-gray-500 dark:text-gray-400">Account holder</p>
                    <p class="mt-2 text-sm font-semibold text-gray-950 dark:text-white">{{ $payout->bank_account_name }}</p>
                </article>
                <article class="rounded-xl border border-gray-200 bg-white p-4 dark:border-white/10 dark:bg-white/5">
                    <p class="text-xs uppercase tracking-[0.14em] text-gray-500 dark:text-gray-400">Account number</p>
                    <p class="mt-2 text-sm font-semibold text-gray-950 dark:text-white">{{ $payout->maskedAccountNumber() }}</p>
                </article>
            </div>
        </x-filament::section>

        <x-filament::section heading="Status timeline and notes">
            <div class="grid gap-3 md:grid-cols-2">
                @foreach ([
                    'Requested' => $payout->requested_at,
                    'Approved' => $payout->approved_at,
                    'Processing' => $payout->processing_at,
                    'Completed / failed' => $payout->finalizedAt(),
                ] as $label => $timestamp)
                    <article class="rounded-xl border border-gray-200 bg-white p-4 dark:border-white/10 dark:bg-white/5">
                        <p class="text-sm font-semibold text-gray-950 dark:text-white">{{ $label }}</p>
                        <p class="mt-2 text-sm text-gray-600 dark:text-gray-300">{{ $timestamp?->format('Y-m-d H:i') ?? 'Not yet' }}</p>
                    </article>
                @endforeach
            </div>
            @if ($payout->failure_reason)
                <p class="text-sm text-danger-600 dark:text-danger-400">
                    {{ $payout->failure_code ? $payout->failure_code.': ' : '' }}{{ $payout->failure_reason }}
                </p>
            @endif
        </x-filament::section>

        <x-filament::section>
            <div class="flex flex-wrap gap-3">
                @if (in_array($payout->status, [\App\Models\PayoutRequest::STATUS_REQUESTED, \App\Models\PayoutRequest::STATUS_APPROVED], true))
                    <form method="POST" action="{{ route('platform.payout-requests.approve-process', $payout) }}">
                        @csrf
                        <x-filament::button type="submit">Approve &amp; process</x-filament::button>
                    </form>

                    <form method="POST" action="{{ route('platform.payout-requests.reject', $payout) }}">
                        @csrf
                        <input type="hidden" name="reason" value="Payout request rejected by platform admin.">
                        <x-filament::button type="submit" color="danger" outlined>Reject</x-filament::button>
                    </form>
                @endif

                @if (filled($payout->provider_payout_id))
                    <form method="POST" action="{{ route('platform.payout-requests.refresh', $payout) }}">
                        @csrf
                        <x-filament::button type="submit" color="gray" outlined>Refresh provider status</x-filament::button>
                    </form>
                @endif

                <x-filament::button tag="a" href="{{ url('/platform/payout-requests') }}" color="gray" outlined>Back to list</x-filament::button>
            </div>
        </x-filament::section>
    </div>
</x-filament-panels::page>

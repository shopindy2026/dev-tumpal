<div class="grid gap-4">
    <div class="rounded-lg border border-gray-200 p-4 dark:border-white/10">
        <p class="text-xs font-medium uppercase tracking-wide text-gray-500 dark:text-gray-400">Pickup origin</p>
        <p class="mt-2 text-sm font-medium text-gray-950 dark:text-white">{{ $preview['origin'] }}</p>
    </div>

    <div class="grid gap-3 sm:grid-cols-2">
        <div class="rounded-lg border border-success-200 bg-success-50 p-4 dark:border-success-500/30 dark:bg-success-500/10">
            <p class="text-sm font-semibold text-success-800 dark:text-success-100">Included ({{ $preview['included']->count() }})</p>
            <div class="mt-2 grid gap-1 text-sm text-success-700 dark:text-success-200">
                @forelse ($preview['included'] as $order)
                    <p>{{ $order->order_number }} · {{ $order->shippingLine?->displayServiceSummary() }}</p>
                @empty
                    <p>No selected order is currently eligible.</p>
                @endforelse
            </div>
        </div>

        <div class="rounded-lg border border-danger-200 bg-danger-50 p-4 dark:border-danger-500/30 dark:bg-danger-500/10">
            <p class="text-sm font-semibold text-danger-800 dark:text-danger-100">Excluded ({{ $preview['excluded']->count() }})</p>
            <div class="mt-2 grid gap-3 text-sm text-danger-700 dark:text-danger-200">
                @forelse ($preview['excluded'] as $excluded)
                    <div>
                        <p class="font-medium">{{ $excluded['order']->order_number }}</p>
                        <p>{{ implode(' ', $excluded['reasons']) }}</p>
                    </div>
                @empty
                    <p>No orders will be excluded.</p>
                @endforelse
            </div>
        </div>
    </div>

    <p class="text-sm text-gray-600 dark:text-gray-300">Provider booking and pickup run in the background. Unknown results are locked for reconciliation and are not retried automatically.</p>
</div>

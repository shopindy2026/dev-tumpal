<x-filament-panels::page>
    <div class="space-y-6">
        <x-filament::section heading="Quick platform summary">
            <div class="grid gap-4 md:grid-cols-2 xl:grid-cols-5">
                @foreach ([
                    'Total stores' => $quickSummary['totalStores'],
                    'Published stores' => $quickSummary['publishedStores'],
                    'Payments pending / not active' => $quickSummary['paymentsPending'],
                    'Billing blocked' => $quickSummary['billingBlocked'],
                    'Shipping needs attention' => $quickSummary['shippingNeedsAttention'],
                ] as $label => $value)
                    <article class="rounded-xl border border-gray-200 bg-white p-4 dark:border-white/10 dark:bg-white/5">
                        <p class="text-xs uppercase tracking-[0.14em] text-gray-500 dark:text-gray-400">{{ $label }}</p>
                        <p class="mt-3 text-2xl font-semibold text-gray-950 dark:text-white">{{ number_format((int) $value) }}</p>
                    </article>
                @endforeach
            </div>
        </x-filament::section>

        <x-filament::section heading="Recent store activity">
            <div class="grid gap-6 xl:grid-cols-2">
                <div class="space-y-4">
                    <div>
                        <h3 class="text-sm font-semibold text-gray-950 dark:text-white">Recently created stores</h3>
                        <div class="mt-3 space-y-3">
                            @forelse ($recentStoreActivity['recentlyCreated'] as $row)
                                <article class="rounded-xl border border-gray-200 bg-white p-4 dark:border-white/10 dark:bg-white/5">
                                    <p class="text-sm font-semibold text-gray-950 dark:text-white">{{ $row['name'] }}</p>
                                    <p class="mt-1 text-sm text-gray-600 dark:text-gray-300">{{ '@'.$row['handle'] }} • {{ $row['status'] }}</p>
                                </article>
                            @empty
                                <p class="text-sm text-gray-600 dark:text-gray-300">No recent store activity yet.</p>
                            @endforelse
                        </div>
                    </div>

                    <div>
                        <h3 class="text-sm font-semibold text-gray-950 dark:text-white">Recently published stores</h3>
                        <div class="mt-3 space-y-3">
                            @forelse ($recentStoreActivity['recentlyPublished'] as $row)
                                <article class="rounded-xl border border-gray-200 bg-white p-4 dark:border-white/10 dark:bg-white/5">
                                    <p class="text-sm font-semibold text-gray-950 dark:text-white">{{ $row['name'] }}</p>
                                    <p class="mt-1 text-sm text-gray-600 dark:text-gray-300">{{ $row['primary_domain'] ?: 'No primary domain recorded' }}</p>
                                </article>
                            @empty
                                <p class="text-sm text-gray-600 dark:text-gray-300">No recent published stores yet.</p>
                            @endforelse
                        </div>
                    </div>
                </div>

                <div class="space-y-4">
                    <div>
                        <h3 class="text-sm font-semibold text-gray-950 dark:text-white">Recently paid stores</h3>
                        <div class="mt-3 space-y-3">
                            @forelse ($recentStoreActivity['recentlyPaidStores'] as $row)
                                <article class="rounded-xl border border-gray-200 bg-white p-4 dark:border-white/10 dark:bg-white/5">
                                    <p class="text-sm font-semibold text-gray-950 dark:text-white">{{ $row['storeName'] }}</p>
                                    <p class="mt-1 text-sm text-gray-600 dark:text-gray-300">{{ $row['orderNumber'] }}</p>
                                </article>
                            @empty
                                <p class="text-sm text-gray-600 dark:text-gray-300">No recent paid store activity yet.</p>
                            @endforelse
                        </div>
                    </div>

                    <div>
                        <h3 class="text-sm font-semibold text-gray-950 dark:text-white">Recently blocked billing states</h3>
                        <div class="mt-3 space-y-3">
                            @forelse ($recentStoreActivity['recentlyBlockedBilling'] as $row)
                                <article class="rounded-xl border border-gray-200 bg-white p-4 dark:border-white/10 dark:bg-white/5">
                                    <p class="text-sm font-semibold text-gray-950 dark:text-white">{{ $row['name'] }}</p>
                                    <p class="mt-1 text-sm text-gray-600 dark:text-gray-300">{{ $row['billing'] }}</p>
                                </article>
                            @empty
                                <p class="text-sm text-gray-600 dark:text-gray-300">No recent blocked billing states.</p>
                            @endforelse
                        </div>
                    </div>
                </div>
            </div>
        </x-filament::section>

        <x-filament::section heading="Pending operational attention">
            <div class="grid gap-4 md:grid-cols-2">
                @foreach ($pendingOperationalAttention as $bucket)
                    <article class="rounded-xl border border-gray-200 bg-white p-4 dark:border-white/10 dark:bg-white/5">
                        <p class="text-sm font-semibold text-gray-950 dark:text-white">{{ $bucket['label'] }}</p>
                        <p class="mt-2 text-xl font-semibold text-gray-950 dark:text-white">{{ number_format((int) $bucket['count']) }}</p>
                    </article>
                @endforeach
            </div>
        </x-filament::section>

        <x-filament::section heading="Shortcuts">
            <div class="flex flex-wrap gap-3">
                @foreach ($shortcuts as $shortcut)
                    <x-filament::button tag="a" href="{{ url($shortcut['url']) }}" size="sm" color="gray" outlined>
                        {{ $shortcut['label'] }}
                    </x-filament::button>
                @endforeach
            </div>
        </x-filament::section>
    </div>
</x-filament-panels::page>

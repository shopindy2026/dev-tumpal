<x-filament-panels::page>
    @php
        /** @var \App\Models\Customer|null $customer */
        /** @var array<string, mixed> $metrics */
        /** @var list<string> $segments */
        /** @var array{label: string, color: string, description: string} $emailStatus */
        /** @var \Illuminate\Support\Collection<int, \App\Models\Order> $recentOrders */
        $money = static fn (int|string|null $value): string => 'IDR '.number_format((int) $value);
        $date = static fn (mixed $value): string => $value instanceof \Illuminate\Support\Carbon
            ? $value->format('M d, Y')
            : 'Not available';
        $displayName = $customer?->name ?: 'Unnamed customer';
        $displayEmail = $customer?->email ?: 'Not available';
        $displayPhone = $customer?->phone_raw ?: 'Not available';
        $initial = strtoupper(substr($displayName, 0, 1)) ?: 'C';
        $segmentLabels = collect($segments)
            ->mapWithKeys(fn (string $segment): array => [$segment => $segment === 'New customer' ? 'Pelanggan baru' : $segment])
            ->all();
        $primarySegment = $segments[0] ?? 'New customer';
        $primarySegmentLabel = $segmentLabels[$primarySegment] ?? $primarySegment;
        $summaryRows = [
            [
                'label' => 'Paid orders',
                'value' => number_format((int) ($metrics['paid_orders_count'] ?? 0)),
                'icon' => 'heroicon-o-shopping-bag',
            ],
            [
                'label' => 'Total spent',
                'value' => $money($metrics['total_spent'] ?? 0),
                'icon' => 'heroicon-o-credit-card',
            ],
            [
                'label' => 'Average order value',
                'value' => $money($metrics['average_order_value'] ?? 0),
                'icon' => 'heroicon-o-chart-bar',
            ],
            [
                'label' => 'Last order',
                'value' => $date($metrics['last_order_at'] ?? null),
                'icon' => 'heroicon-o-calendar-days',
            ],
            [
                'label' => 'Last discount used',
                'value' => $metrics['last_discount_code'] ?? 'None',
                'icon' => 'heroicon-o-tag',
            ],
        ];
    @endphp

    <h1 class="sr-only">Customer profile</h1>

    <div class="mx-auto w-full max-w-7xl space-y-6">
        <a
            href="{{ url('/admin/customers') }}"
            class="inline-flex w-fit items-center gap-2 text-sm font-medium text-gray-600 transition hover:text-gray-950 dark:text-gray-400 dark:hover:text-white"
        >
            <x-filament::icon icon="heroicon-m-arrow-left" class="h-4 w-4" />
            <span>Back to Customers</span>
        </a>

        <div class="grid gap-8 xl:grid-cols-[minmax(0,1fr)_23rem] xl:items-start">
            <div class="space-y-6">
                <header class="flex flex-col gap-6 py-2 sm:flex-row sm:items-center sm:py-4">
                    <div class="flex h-24 w-24 shrink-0 items-center justify-center rounded-full border border-gray-200 bg-gray-100 text-4xl font-medium text-gray-500 shadow-inner dark:border-white/10 dark:bg-white/10 dark:text-gray-300">
                        {{ $initial }}
                    </div>

                    <div class="min-w-0 flex-1">
                        <div class="flex flex-wrap items-center gap-3">
                            <h2 class="text-3xl font-semibold tracking-tight text-gray-950 sm:text-4xl dark:text-white">
                                {{ $displayName }}
                            </h2>

                            <x-filament::badge :color="$primarySegment === 'New customer' ? 'success' : 'gray'">
                                {{ $primarySegmentLabel }}
                            </x-filament::badge>
                        </div>

                        <p class="mt-3 break-all text-base text-gray-500 dark:text-gray-400">
                            {{ $displayEmail }}
                        </p>
                    </div>
                </header>

                <section class="border-t border-gray-200 pt-6 dark:border-white/10">
                    <div class="pb-4">
                        <div>
                            <h2 class="text-base font-semibold text-gray-950 dark:text-white">Customer details</h2>
                            <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">Contact, consent, and retention readiness for this shopper.</p>
                        </div>
                    </div>

                    <div class="divide-y divide-gray-200 border-t border-gray-200 dark:divide-white/10 dark:border-white/10">
                        <div class="grid gap-3 py-5 md:grid-cols-[16rem_minmax(0,1fr)] md:items-start">
                            <div class="flex items-center gap-3 text-sm font-semibold text-gray-800 dark:text-gray-100">
                                <x-filament::icon icon="heroicon-o-user" class="h-5 w-5 text-gray-500 dark:text-gray-400" />
                                <span>Name</span>
                            </div>
                            <p class="text-sm text-gray-700 dark:text-gray-300">{{ $displayName }}</p>
                        </div>

                        <div class="grid gap-3 py-5 md:grid-cols-[16rem_minmax(0,1fr)] md:items-start">
                            <div class="flex items-center gap-3 text-sm font-semibold text-gray-800 dark:text-gray-100">
                                <x-filament::icon icon="heroicon-o-envelope" class="h-5 w-5 text-gray-500 dark:text-gray-400" />
                                <span>Email</span>
                            </div>
                            <p class="break-all text-sm text-gray-700 dark:text-gray-300">{{ $displayEmail }}</p>
                        </div>

                        <div class="grid gap-3 py-5 md:grid-cols-[16rem_minmax(0,1fr)] md:items-start">
                            <div class="flex items-center gap-3 text-sm font-semibold text-gray-800 dark:text-gray-100">
                                <x-filament::icon icon="heroicon-o-phone" class="h-5 w-5 text-gray-500 dark:text-gray-400" />
                                <span>Phone / WhatsApp</span>
                            </div>
                            <p class="text-sm text-gray-700 dark:text-gray-300">{{ $displayPhone }}</p>
                        </div>

                        <div class="grid gap-3 py-5 md:grid-cols-[16rem_minmax(0,1fr)] md:items-start">
                            <div class="flex items-center gap-3 text-sm font-semibold text-gray-800 dark:text-gray-100">
                                <x-filament::icon icon="heroicon-o-envelope" class="h-5 w-5 text-gray-500 dark:text-gray-400" />
                                <span>Email eligibility</span>
                            </div>
                            <div class="space-y-2">
                                <x-filament::badge :color="$emailStatus['color']">
                                    {{ $emailStatus['label'] }}
                                </x-filament::badge>
                                <p class="text-sm leading-6 text-gray-500 dark:text-gray-400">
                                    Pelanggan bisa menerima automasi email merchant saat retention diaktifkan.
                                </p>
                            </div>
                        </div>

                        <div class="grid gap-3 py-5 md:grid-cols-[16rem_minmax(0,1fr)] md:items-start">
                            <div class="flex items-center gap-3 text-sm font-semibold text-gray-800 dark:text-gray-100">
                                <x-filament::icon icon="heroicon-o-shield-check" class="h-5 w-5 text-gray-500 dark:text-gray-400" />
                                <span>Suppression status</span>
                            </div>
                            <div class="space-y-2">
                                <x-filament::badge color="gray">
                                    No suppression record
                                </x-filament::badge>
                                <p class="text-sm leading-6 text-gray-500 dark:text-gray-400">
                                    Suppression records will become enforceable before retention automations start sending.
                                </p>
                            </div>
                        </div>
                    </div>
                </section>

                <div class="grid gap-6 xl:grid-cols-2">
                    <section class="rounded-xl border border-gray-200 bg-white p-6 shadow-sm dark:border-white/10 dark:bg-gray-900">
                        <h2 class="text-base font-semibold text-gray-950 dark:text-white">Recent orders</h2>
                        <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">Paid order history powers the CRM metrics in this phase.</p>

                        @if ($recentOrders->isEmpty())
                            <div class="mt-5 rounded-xl border border-dashed border-gray-300 bg-gray-50 px-6 py-9 text-center dark:border-white/10 dark:bg-white/5">
                                <span class="mx-auto flex h-14 w-14 items-center justify-center rounded-full bg-white text-gray-600 shadow-sm ring-1 ring-gray-200 dark:bg-gray-900 dark:text-gray-300 dark:ring-white/10">
                                    <x-filament::icon icon="heroicon-o-shopping-bag" class="h-7 w-7" />
                                </span>
                                <p class="mt-4 text-sm font-semibold text-gray-950 dark:text-white">No paid orders yet.</p>
                                <p class="mt-2 text-sm text-gray-500 dark:text-gray-400">When this customer places a paid order, it will appear here.</p>
                            </div>
                        @else
                            <div class="mt-5 divide-y divide-gray-200 dark:divide-white/10">
                                @foreach ($recentOrders as $order)
                                    <article class="py-3 first:pt-0 last:pb-0">
                                        <div class="flex items-start justify-between gap-3">
                                            <a href="{{ url('/admin/orders/'.$order->id) }}" class="text-sm font-semibold text-gray-950 hover:text-primary-600 dark:text-white dark:hover:text-primary-400">
                                                {{ $order->order_number }}
                                            </a>
                                            <span class="shrink-0 text-sm font-semibold text-gray-950 dark:text-white">{{ $money($order->total_amount) }}</span>
                                        </div>
                                        <div class="mt-1 flex flex-wrap items-center gap-x-3 gap-y-1 text-xs text-gray-500 dark:text-gray-400">
                                            <span>{{ $order->created_at?->format('M d, Y') ?? 'Not available' }}</span>
                                            <span>Discount: {{ $order->discount_code_snapshot ?: 'None' }}</span>
                                        </div>
                                    </article>
                                @endforeach
                            </div>
                        @endif
                    </section>

                    <section class="rounded-xl border border-gray-200 bg-white p-6 shadow-sm dark:border-white/10 dark:bg-gray-900">
                        <h2 class="text-base font-semibold text-gray-950 dark:text-white">Retention history</h2>
                        <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">Automation sending is intentionally not enabled in Phase 1.</p>

                        <div class="mt-5 rounded-xl border border-dashed border-gray-300 bg-gray-50 px-6 py-9 text-center dark:border-white/10 dark:bg-white/5">
                            <span class="mx-auto flex h-14 w-14 items-center justify-center rounded-full bg-white text-gray-600 shadow-sm ring-1 ring-gray-200 dark:bg-gray-900 dark:text-gray-300 dark:ring-white/10">
                                <x-filament::icon icon="heroicon-o-paper-airplane" class="h-7 w-7" />
                            </span>
                            <p class="mt-4 text-sm font-semibold text-gray-950 dark:text-white">No retention emails sent yet.</p>
                            <p class="mt-2 text-sm text-gray-500 dark:text-gray-400">Retention email activity will appear here once enabled.</p>
                        </div>
                    </section>
                </div>
            </div>

            <aside>
                <section class="rounded-xl border border-gray-200 bg-white p-6 shadow-sm dark:border-white/10 dark:bg-gray-900">
                    <h2 class="text-base font-semibold text-gray-950 dark:text-white">Purchase summary</h2>
                    <p class="mt-2 text-sm leading-6 text-gray-500 dark:text-gray-400">Only paid, partially refunded, or refunded orders are counted.</p>

                    <div class="mt-5 divide-y divide-gray-200 dark:divide-white/10">
                        @foreach ($summaryRows as $row)
                            <article class="flex items-center gap-4 py-4 first:pt-0 last:pb-0">
                                <span class="flex h-11 w-11 shrink-0 items-center justify-center rounded-full bg-gray-100 text-gray-600 dark:bg-white/10 dark:text-gray-300">
                                    <x-filament::icon :icon="$row['icon']" class="h-5 w-5" />
                                </span>
                                <div class="min-w-0">
                                    <p class="text-sm text-gray-500 dark:text-gray-400">{{ $row['label'] }}</p>
                                    <p class="mt-1 truncate text-base font-semibold text-gray-950 dark:text-white">{{ $row['value'] }}</p>
                                </div>
                            </article>
                        @endforeach
                    </div>
                </section>
            </aside>
        </div>
    </div>
</x-filament-panels::page>

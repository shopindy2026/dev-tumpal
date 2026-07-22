@php
    /** @var \App\Models\Discount|null $discount */
    $money = static fn (int|string|null $value): string => 'IDR '.number_format((int) $value);
    $redemptionCount = (int) ($discount?->redemptions_count ?? 0);
    $usageLimit = $discount?->usage_limit_total !== null ? (int) $discount->usage_limit_total : null;
    $remainingAvailability = $usageLimit !== null ? max(0, $usageLimit - $redemptionCount) : null;
    $usagePercent = $usageLimit !== null && $usageLimit > 0
        ? min(100, (int) round(($redemptionCount / $usageLimit) * 100))
        : 0;
    $statusColor = $discount?->displayStatusKey() === 'active' ? 'success' : 'gray';
    $minimumSubtotal = $discount?->minimum_subtotal !== null ? $money($discount->minimum_subtotal) : __('None');
    $usageLimitLabel = $usageLimit !== null ? number_format($usageLimit) : __('No limit');
    $remainingAvailabilityLabel = $remainingAvailability !== null ? number_format($remainingAvailability) : __('No limit');
    $startsAt = $discount?->starts_at?->format('Y-m-d H:i') ?? __('Not set');
    $endsAt = $discount?->ends_at?->format('Y-m-d H:i') ?? __('Not set');

    $summaryCards = [
        [
            'label' => __('Code'),
            'value' => $discount?->code ?? __('Not available'),
            'icon' => 'heroicon-o-ticket',
        ],
        [
            'label' => __('Status'),
            'value' => $discount?->displayStatusLabel() ?? __('Not available'),
            'icon' => 'heroicon-o-shield-check',
            'badge' => true,
        ],
        [
            'label' => __('Value'),
            'value' => $discount?->valueLabel() ?? __('Not available'),
            'icon' => 'heroicon-o-tag',
        ],
        [
            'label' => 'Sisa ketersediaan',
            'value' => $remainingAvailabilityLabel,
            'icon' => 'heroicon-o-square-3-stack-3d',
        ],
    ];

    $configurationRows = [
        [
            'label' => 'Tipe',
            'value' => $discount?->typeLabel() ?? __('Not available'),
            'icon' => 'heroicon-o-receipt-percent',
        ],
        [
            'label' => __('Minimum subtotal'),
            'value' => $minimumSubtotal,
            'icon' => 'heroicon-o-shopping-cart',
        ],
        [
            'label' => __('Total usage limit'),
            'value' => $usageLimitLabel,
            'icon' => 'heroicon-o-square-3-stack-3d',
        ],
    ];

    $checkoutRows = [
        [
            'label' => 'Berlaku untuk',
            'value' => __('Items subtotal only'),
            'icon' => 'heroicon-o-shopping-bag',
        ],
        [
            'label' => 'Snapshot truth',
            'value' => __('Historical orders keep their own discount snapshot even if this coupon changes later.'),
            'icon' => 'heroicon-o-document-text',
        ],
    ];
@endphp

<x-filament-panels::page>
    <div class="mx-auto w-full max-w-7xl space-y-6">
        <section class="grid gap-5 sm:grid-cols-2 xl:grid-cols-4">
            @foreach ($summaryCards as $card)
                <article class="rounded-xl border border-gray-200 bg-white p-5 shadow-sm dark:border-white/10 dark:bg-gray-900">
                    <div class="flex items-center gap-4">
                        <span class="flex h-12 w-12 shrink-0 items-center justify-center rounded-xl bg-gray-100 text-gray-600 dark:bg-white/10 dark:text-gray-300">
                            <x-filament::icon :icon="$card['icon']" class="h-6 w-6" />
                        </span>

                        <div class="min-w-0">
                            <p class="text-sm font-medium text-gray-500 dark:text-gray-400">{{ $card['label'] }}</p>

                            @if (($card['badge'] ?? false) === true)
                                <div class="mt-2">
                                    <x-filament::badge :color="$statusColor">
                                        {{ $card['value'] }}
                                    </x-filament::badge>
                                </div>
                            @else
                                <p class="mt-2 truncate text-2xl font-semibold tracking-tight text-gray-950 dark:text-white">{{ $card['value'] }}</p>
                            @endif
                        </div>
                    </div>
                </article>
            @endforeach
        </section>

        <section class="grid gap-6 xl:grid-cols-2">
            <article class="rounded-xl border border-gray-200 bg-white p-6 shadow-sm dark:border-white/10 dark:bg-gray-900">
                <div class="flex items-center gap-3 border-b border-gray-200 pb-5 dark:border-white/10">
                    <x-filament::icon icon="heroicon-o-cog-6-tooth" class="h-6 w-6 text-gray-600 dark:text-gray-300" />
                    <h2 class="text-lg font-semibold text-gray-950 dark:text-white">Konfigurasi diskon</h2>
                </div>

                <div class="divide-y divide-gray-200 dark:divide-white/10">
                    @foreach ($configurationRows as $row)
                        <div class="flex items-center justify-between gap-4 py-5">
                            <div class="flex min-w-0 items-center gap-4">
                                <x-filament::icon :icon="$row['icon']" class="h-6 w-6 shrink-0 text-gray-500 dark:text-gray-400" />
                                <p class="text-sm font-medium text-gray-700 dark:text-gray-200">{{ $row['label'] }}</p>
                            </div>

                            <p class="shrink-0 text-right text-sm font-semibold text-gray-900 dark:text-white">{{ $row['value'] }}</p>
                        </div>
                    @endforeach
                </div>
            </article>

            <article class="rounded-xl border border-gray-200 bg-white p-6 shadow-sm dark:border-white/10 dark:bg-gray-900">
                <div class="flex items-center gap-3 border-b border-gray-200 pb-5 dark:border-white/10">
                    <x-filament::icon icon="heroicon-o-chart-bar" class="h-6 w-6 text-gray-600 dark:text-gray-300" />
                    <h2 class="text-lg font-semibold text-gray-950 dark:text-white">Pemakaian</h2>
                </div>

                <div class="pt-5">
                    <p class="text-sm font-medium text-gray-700 dark:text-gray-200">Total penggunaan</p>
                    <p class="mt-3 text-4xl font-semibold tracking-tight text-gray-950 dark:text-white">{{ number_format($redemptionCount) }}</p>

                    <div class="mt-6 flex items-center justify-between gap-4 text-sm text-gray-700 dark:text-gray-300">
                        <span>{{ number_format($redemptionCount) }} digunakan</span>
                        <span>{{ $usageLimit !== null ? number_format($usageLimit).' batas' : __('No limit') }}</span>
                    </div>

                    <div class="mt-4 h-2 overflow-hidden rounded-full bg-gray-200 dark:bg-white/10">
                        <div
                            class="h-full rounded-full bg-gray-900 dark:bg-white"
                            style="width: {{ $usagePercent }}%"
                        ></div>
                    </div>

                    <p class="mt-5 text-sm text-gray-500 dark:text-gray-400">
                        {{ $usageLimit !== null ? $usagePercent.'% dari batas penggunaan' : __('No limit') }}
                    </p>
                </div>
            </article>

            <article class="rounded-xl border border-gray-200 bg-white p-6 shadow-sm dark:border-white/10 dark:bg-gray-900">
                <div class="flex items-center gap-3 border-b border-gray-200 pb-5 dark:border-white/10">
                    <x-filament::icon icon="heroicon-o-calendar-days" class="h-6 w-6 text-gray-600 dark:text-gray-300" />
                    <h2 class="text-lg font-semibold text-gray-950 dark:text-white">Jadwal</h2>
                </div>

                <div class="pt-6">
                    <div class="relative space-y-6 before:absolute before:left-[0.3125rem] before:top-2 before:h-[calc(100%-1rem)] before:w-px before:bg-gray-300 dark:before:bg-white/15">
                        <div class="relative flex items-center justify-between gap-4 pl-8">
                            <span class="absolute left-0 top-1/2 h-3 w-3 -translate-y-1/2 rounded-full bg-gray-500 ring-4 ring-white dark:bg-gray-400 dark:ring-gray-900"></span>
                            <p class="text-sm font-semibold text-gray-800 dark:text-gray-100">Mulai</p>
                            <p class="text-right text-sm font-semibold text-gray-900 dark:text-white">{{ $startsAt }}</p>
                        </div>

                        <div class="relative flex items-center justify-between gap-4 pl-8">
                            <span class="absolute left-0 top-1/2 h-3 w-3 -translate-y-1/2 rounded-full bg-gray-500 ring-4 ring-white dark:bg-gray-400 dark:ring-gray-900"></span>
                            <p class="text-sm font-semibold text-gray-800 dark:text-gray-100">Akhir</p>
                            <p class="text-right text-sm font-semibold text-gray-900 dark:text-white">{{ $endsAt }}</p>
                        </div>
                    </div>
                </div>
            </article>

            <article class="rounded-xl border border-gray-200 bg-white p-6 shadow-sm dark:border-white/10 dark:bg-gray-900">
                <div class="flex items-center gap-3 border-b border-gray-200 pb-5 dark:border-white/10">
                    <x-filament::icon icon="heroicon-o-shield-check" class="h-6 w-6 text-gray-600 dark:text-gray-300" />
                    <h2 class="text-lg font-semibold text-gray-950 dark:text-white">Aturan checkout</h2>
                </div>

                <div class="divide-y divide-gray-200 dark:divide-white/10">
                    @foreach ($checkoutRows as $row)
                        <div class="grid gap-4 py-5 md:grid-cols-[12rem_minmax(0,1fr)]">
                            <div class="flex items-center gap-4">
                                <x-filament::icon :icon="$row['icon']" class="h-6 w-6 shrink-0 text-gray-500 dark:text-gray-400" />
                                <p class="text-sm font-semibold text-gray-800 dark:text-gray-100">{{ $row['label'] }}</p>
                            </div>

                            <p class="text-sm leading-6 text-gray-700 dark:text-gray-300">{{ $row['value'] }}</p>
                        </div>
                    @endforeach
                </div>
            </article>
        </section>
    </div>
</x-filament-panels::page>

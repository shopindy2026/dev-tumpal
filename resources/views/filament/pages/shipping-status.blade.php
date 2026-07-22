@php
    $settings = $shippingSettings;
    $status = data_get($shippingEvaluation, 'status');
    $blockingItems = data_get($shippingEvaluation, 'blockingItems', []);
@endphp

<x-filament-panels::page>
    <div class="grid gap-6">
        <x-filament::section heading="Status summary">
            <div class="grid gap-4 xl:grid-cols-4">
                <article class="rounded-xl border border-gray-200 bg-white p-4 dark:border-white/10 dark:bg-white/5 xl:col-span-2">
                    <p class="text-xs uppercase tracking-[0.14em] text-gray-500 dark:text-gray-400">Shipping setup status</p>
                    <div class="mt-2"><x-filament::badge :color="$status['color']">{{ $status['label'] }}</x-filament::badge></div>
                    <p class="mt-2 text-sm text-gray-600 dark:text-gray-300">{{ $status['description'] }}</p>
                </article>
                <article class="rounded-xl border border-gray-200 bg-white p-4 dark:border-white/10 dark:bg-white/5">
                    <p class="text-xs uppercase tracking-[0.14em] text-gray-500 dark:text-gray-400">Last readiness check</p>
                    <p class="mt-2 text-sm font-semibold text-gray-950 dark:text-white">{{ $settings?->last_readiness_check_at?->format('Y-m-d H:i') ?? 'Not checked yet' }}</p>
                </article>
                <article class="rounded-xl border border-gray-200 bg-white p-4 dark:border-white/10 dark:bg-white/5">
                    <p class="text-xs uppercase tracking-[0.14em] text-gray-500 dark:text-gray-400">Checkout shipping</p>
                    <p class="mt-2 text-sm font-semibold text-gray-950 dark:text-white">{{ data_get($shippingEvaluation, 'isReady') ? 'Live methods can be returned' : 'Checkout shipping is blocked' }}</p>
                </article>
            </div>
        </x-filament::section>

        <x-filament::section heading="Origin completeness">
            <div class="grid gap-3 md:grid-cols-2 xl:grid-cols-4">
                @foreach ([
                    'Contact name' => filled($settings?->origin_contact_name),
                    'Phone number' => filled($settings?->origin_phone),
                    'Origin address' => filled($settings?->origin_address_line_1),
                    'Postal code' => filled($settings?->origin_postal_code),
                    'Province' => filled($settings?->origin_province_id),
                    'City' => filled($settings?->origin_city_id),
                    'District' => filled($settings?->origin_district_id),
                    'Subdistrict' => filled($settings?->origin_subdistrict_id),
                ] as $label => $complete)
                    <article class="rounded-xl border border-gray-200 bg-white p-4 dark:border-white/10 dark:bg-white/5">
                        <div class="flex items-center justify-between gap-3">
                            <p class="text-sm font-semibold text-gray-950 dark:text-white">{{ $label }}</p>
                            <x-filament::badge :color="$complete ? 'success' : 'warning'">{{ $complete ? 'Complete' : 'Missing' }}</x-filament::badge>
                        </div>
                    </article>
                @endforeach
            </div>
        </x-filament::section>

        <x-filament::section heading="Product shipping-data completeness">
            <div class="rounded-xl border border-gray-200 bg-white p-4 dark:border-white/10 dark:bg-white/5">
                <p class="text-sm font-semibold text-gray-950 dark:text-white">Active products missing weight: {{ (int) data_get($shippingEvaluation, 'missingWeightCount', 0) }}</p>
                <p class="mt-2 text-sm text-gray-600 dark:text-gray-300">Product weight is required before checkout can calculate live shipping rates truthfully.</p>
            </div>
        </x-filament::section>

        <x-filament::section heading="Provider / rate test status">
            <div class="grid gap-4 md:grid-cols-2">
                <article class="rounded-xl border border-gray-200 bg-white p-4 dark:border-white/10 dark:bg-white/5">
                    <p class="text-sm font-semibold text-gray-950 dark:text-white">Rate test status</p>
                    <p class="mt-2 text-sm text-gray-600 dark:text-gray-300">
                        @if ($settings?->last_rate_test_succeeded_at)
                            Last successful rate test: {{ $settings->last_rate_test_succeeded_at->format('Y-m-d H:i') }}
                        @elseif ($settings?->last_rate_test_error)
                            Latest provider issue: {{ $settings->last_rate_test_error }}
                        @else
                            No successful rate test has been recorded yet.
                        @endif
                    </p>
                </article>
                <article class="rounded-xl border border-gray-200 bg-white p-4 dark:border-white/10 dark:bg-white/5">
                    <p class="text-sm font-semibold text-gray-950 dark:text-white">Blocking items</p>
                    @if ($blockingItems === [])
                        <p class="mt-2 text-sm text-gray-600 dark:text-gray-300">All required shipping checks are currently satisfied.</p>
                    @else
                        <ul class="mt-2 space-y-1 text-sm text-gray-600 dark:text-gray-300">
                            @foreach ($blockingItems as $item)
                                <li><span class="font-medium text-gray-950 dark:text-white">{{ $item['label'] }}:</span> {{ $item['description'] }}</li>
                            @endforeach
                        </ul>
                    @endif
                </article>
            </div>
        </x-filament::section>

        <x-filament::section heading="Recommended next actions">
            <div class="flex flex-wrap gap-3">
                <x-filament::button tag="a" href="{{ url('/admin/settings/shipping/origin') }}">Edit shipping origin</x-filament::button>
                <x-filament::button tag="a" href="{{ url('/admin/settings/shipping/test-rates') }}" color="gray" outlined>Test shipping rates</x-filament::button>
                <x-filament::button tag="a" href="{{ url('/admin/settings/shipping') }}" color="gray" outlined>Back to Shipping</x-filament::button>
            </div>
        </x-filament::section>
    </div>
</x-filament-panels::page>

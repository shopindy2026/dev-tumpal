@php
    $settings = $shippingSettings;
    $status = data_get($shippingEvaluation, 'status', []);
    $checkoutReady = (bool) data_get($shippingEvaluation, 'isReady', false);
    $originReady = (bool) data_get($shippingEvaluation, 'originComplete', false);
    $catalogReady = (bool) data_get($shippingEvaluation, 'catalogReady', false);
    $enterpriseEnabled = (bool) $settings?->enterprise_delivery_enabled;
    $enterpriseProviderReady = (bool) config('services.rajaongkir_delivery.enabled') && filled(config('services.rajaongkir_delivery.api_key'));
    $enterpriseEnvironment = (string) config('services.rajaongkir_delivery.environment', 'sandbox');
    $enterpriseWebhookMode = (bool) config('services.rajaongkir_delivery.webhook_enabled') && filled(config('services.rajaongkir_delivery.webhook_secret'))
        ? 'Webhook + scheduled reconciliation'
        : 'Scheduled reconciliation';

    $originAddress = collect([
        $settings?->origin_address_line_1,
        $settings?->origin_address_line_2,
        $settings?->origin_subdistrict_name,
        $settings?->origin_district_name,
        $settings?->origin_city_name,
        $settings?->origin_province_name,
        $settings?->origin_postal_code,
    ])->filter()->implode(', ');

    $formatDate = static function (mixed $value): string {
        if (! $value instanceof \Illuminate\Support\Carbon) {
            return '-';
        }

        $months = [
            1 => 'Januari',
            2 => 'Februari',
            3 => 'Maret',
            4 => 'April',
            5 => 'Mei',
            6 => 'Juni',
            7 => 'Juli',
            8 => 'Agustus',
            9 => 'September',
            10 => 'Oktober',
            11 => 'November',
            12 => 'Desember',
        ];

        return $value->format('j').' '.$months[(int) $value->format('n')].' '.$value->format('Y, H:i');
    };

    $summaryItems = [
        [
            'label' => 'Status pengiriman',
            'value' => data_get($status, 'label', $checkoutReady ? 'Ready' : 'Not ready'),
            'icon' => 'heroicon-o-truck',
        ],
        [
            'label' => 'Checkout',
            'value' => $checkoutReady ? 'Ready' : 'Not ready',
            'icon' => 'heroicon-o-shield-check',
        ],
        [
            'label' => 'Origin',
            'value' => $settings?->origin_city_name ?: '-',
            'icon' => 'heroicon-o-map-pin',
        ],
        [
            'label' => 'Diperbarui',
            'value' => $formatDate($settings?->last_readiness_check_at),
            'icon' => 'heroicon-o-calendar-days',
        ],
    ];

    $readinessItems = [
        ['label' => 'Origin tersimpan', 'ready' => $originReady],
        ['label' => 'Produk punya berat', 'ready' => $catalogReady],
        ['label' => 'Pengiriman tampil di checkout', 'ready' => $checkoutReady],
    ];

    $rules = [
        [
            'title' => 'Berat produk wajib',
            'copy' => 'Setiap produk harus memiliki berat.',
            'icon' => 'heroicon-o-lock-closed',
        ],
        [
            'title' => 'Dimensi opsional',
            'copy' => 'Dimensi membantu akurasi rate.',
            'icon' => 'heroicon-o-cube',
        ],
        [
            'title' => 'Subdistrik membantu',
            'copy' => 'Subdistrik meningkatkan akurasi rate.',
            'icon' => 'heroicon-o-building-office-2',
        ],
        [
            'title' => 'Origin valid diperlukan',
            'copy' => 'Origin & destinasi valid diperlukan.',
            'icon' => 'heroicon-o-shield-check',
        ],
    ];

    $nextActions = [
        ['label' => 'Review status', 'href' => url('/admin/settings/shipping/status'), 'icon' => 'heroicon-o-clipboard-document-list'],
        ['label' => 'Test shipping rates', 'href' => url('/admin/settings/shipping/test-rates'), 'icon' => 'heroicon-o-truck'],
        ['label' => 'Lihat panduan', 'href' => '#aturan-penting', 'icon' => 'heroicon-o-book-open'],
    ];
@endphp

<x-filament-panels::page>
    <div class="space-y-6">
        <section class="rounded-lg border border-gray-200 bg-white p-5 shadow-sm dark:border-white/10 dark:bg-gray-900">
            <div class="grid gap-5 md:grid-cols-2 xl:grid-cols-4 xl:divide-x xl:divide-gray-200 dark:xl:divide-white/10">
                @foreach ($summaryItems as $item)
                    <article class="flex items-center gap-4 xl:px-5 xl:first:pl-0 xl:last:pr-0">
                        <span class="flex h-11 w-11 shrink-0 items-center justify-center rounded-lg border border-gray-200 bg-white text-gray-600 dark:border-white/10 dark:bg-white/5 dark:text-gray-300">
                            <x-filament::icon :icon="$item['icon']" class="h-5 w-5" />
                        </span>
                        <div class="min-w-0">
                            <p class="text-sm text-gray-500 dark:text-gray-400">{{ $item['label'] }}</p>
                            <p class="mt-1 truncate text-sm font-semibold text-gray-950 dark:text-white">{{ $item['value'] }}</p>
                        </div>
                    </article>
                @endforeach
            </div>
        </section>

        <div class="grid gap-6 xl:grid-cols-[minmax(0,1fr)_26rem]">
            <div class="space-y-6">
                <x-filament::section heading="Enterprise managed delivery" description="Create the courier delivery order, request pickup, receive the AWB, print the official label, and track fulfillment from Delivery.">
                    <x-slot name="afterHeader">
                        <x-filament::button tag="a" href="{{ url('/admin/deliveries') }}" size="sm">
                            Open Delivery workspace
                        </x-filament::button>
                    </x-slot>

                    <div class="grid gap-4 md:grid-cols-2 xl:grid-cols-4">
                        @foreach ([
                            ['label' => 'Store workflow', 'value' => $enterpriseEnabled ? 'Enabled' : 'Disabled', 'ready' => $enterpriseEnabled],
                            ['label' => 'Provider', 'value' => $enterpriseProviderReady ? 'Configured' : 'Not configured', 'ready' => $enterpriseProviderReady],
                            ['label' => 'Environment', 'value' => ucfirst($enterpriseEnvironment), 'ready' => $enterpriseEnvironment === 'production'],
                            ['label' => 'Certification', 'value' => $settings?->enterprise_certified_at ? 'Certified '.$settings->enterprise_certified_at->format('Y-m-d') : 'Pending', 'ready' => filled($settings?->enterprise_certified_at)],
                            ['label' => 'Pickup identity', 'value' => $settings?->delivery_origin_label ?: 'Not selected', 'ready' => filled($settings?->delivery_origin_destination_id)],
                            ['label' => 'Sender email', 'value' => $settings?->origin_email ?: 'Not set', 'ready' => filled($settings?->origin_email)],
                            ['label' => 'Status updates', 'value' => $enterpriseWebhookMode, 'ready' => true],
                            ['label' => 'Queue driver', 'value' => ucfirst((string) config('queue.default')), 'ready' => config('queue.default') !== 'sync' || app()->environment('local', 'testing')],
                        ] as $item)
                            <article class="rounded-xl border border-gray-200 p-4 dark:border-white/10">
                                <div class="flex items-start justify-between gap-3">
                                    <div>
                                        <p class="text-xs uppercase tracking-[0.14em] text-gray-500 dark:text-gray-400">{{ $item['label'] }}</p>
                                        <p class="mt-2 text-sm font-semibold text-gray-950 dark:text-white">{{ $item['value'] }}</p>
                                    </div>
                                    <x-filament::icon :icon="$item['ready'] ? 'heroicon-m-check-circle' : 'heroicon-m-exclamation-circle'" @class(['h-5 w-5', 'text-success-500' => $item['ready'], 'text-warning-500' => ! $item['ready']]) />
                                </div>
                            </article>
                        @endforeach
                    </div>

                    <div class="mt-5 rounded-lg border border-gray-200 bg-gray-50 p-4 dark:border-white/10 dark:bg-white/5">
                        <p class="text-sm font-semibold text-gray-950 dark:text-white">Execution couriers</p>
                        <p class="mt-1 text-sm text-gray-600 dark:text-gray-300">JNE, IDExpress, SiCepat, J&amp;T Express, and Ninja Express. Production activation still requires end-to-end certification for every enabled courier.</p>
                    </div>

                    <div class="mt-5 flex flex-wrap gap-3">
                        <x-filament::button tag="a" href="{{ url('/admin/settings/shipping/origin') }}" color="gray" outlined>Edit Enterprise setup</x-filament::button>
                        <x-filament::button tag="a" href="{{ url('/admin/settings/shipping/test-rates') }}" color="gray" outlined>Test Enterprise rates</x-filament::button>
                        <x-filament::button tag="a" href="{{ url('/admin/settings/shipping/status') }}" color="gray" outlined>Review blockers</x-filament::button>
                    </div>
                </x-filament::section>

                <x-filament::section heading="Origin pengiriman">
                    <x-slot name="afterHeader">
                        <x-filament::button tag="a" href="{{ url('/admin/settings/shipping/origin') }}" color="gray" outlined size="sm">
                            Edit origin
                        </x-filament::button>
                    </x-slot>

                    <div class="divide-y divide-gray-200 dark:divide-white/10">
                        @foreach ([
                            ['label' => 'Kontak', 'value' => $settings?->origin_contact_name ?: '-', 'icon' => 'heroicon-o-user'],
                            ['label' => 'Telepon', 'value' => $settings?->origin_phone ?: '-', 'icon' => 'heroicon-o-phone'],
                            ['label' => 'Alamat origin', 'value' => $originAddress !== '' ? $originAddress : '-', 'icon' => 'heroicon-o-map-pin'],
                        ] as $row)
                            <div class="grid gap-3 py-4 first:pt-0 last:pb-0 md:grid-cols-[11rem_minmax(0,1fr)] md:items-center">
                                <div class="flex items-center gap-3 text-sm text-gray-500 dark:text-gray-400">
                                    <x-filament::icon :icon="$row['icon']" class="h-5 w-5 text-gray-500 dark:text-gray-400" />
                                    <span>{{ $row['label'] }}</span>
                                </div>
                                <p class="text-sm font-medium text-gray-950 dark:text-white">{{ $row['value'] }}</p>
                            </div>
                        @endforeach
                    </div>
                </x-filament::section>

                <x-filament::section id="aturan-penting" heading="Aturan penting">
                    <div class="grid gap-4 md:grid-cols-2 xl:grid-cols-4 xl:divide-x xl:divide-gray-200 dark:xl:divide-white/10">
                        @foreach ($rules as $rule)
                            <article class="xl:px-5 xl:first:pl-0 xl:last:pr-0">
                                <span class="flex h-10 w-10 items-center justify-center rounded-lg border border-gray-200 bg-white text-gray-600 dark:border-white/10 dark:bg-white/5 dark:text-gray-300">
                                    <x-filament::icon :icon="$rule['icon']" class="h-5 w-5" />
                                </span>
                                <p class="mt-4 text-sm font-semibold text-gray-950 dark:text-white">{{ $rule['title'] }}</p>
                                <p class="mt-2 text-sm leading-6 text-gray-500 dark:text-gray-400">{{ $rule['copy'] }}</p>
                            </article>
                        @endforeach
                    </div>
                </x-filament::section>

                <x-filament::section heading="Uji ongkir">
                    <div class="flex flex-col gap-4 md:flex-row md:items-center md:justify-between">
                        <div>
                            <p class="text-sm text-gray-500 dark:text-gray-400">Cek opsi pengiriman dengan origin dan pengaturan saat ini.</p>
                        </div>
                        <x-filament::button tag="a" href="{{ url('/admin/settings/shipping/test-rates') }}" color="gray" outlined>
                            Test shipping rates
                        </x-filament::button>
                    </div>
                </x-filament::section>
            </div>

            <aside class="space-y-6">
                <x-filament::section heading="Kesiapan checkout">
                    <div class="divide-y divide-gray-200 dark:divide-white/10">
                        @foreach ($readinessItems as $item)
                            <div class="flex items-center justify-between gap-4 py-4 first:pt-0 last:pb-0">
                                <div class="flex items-center gap-3">
                                    @if ($item['ready'])
                                        <span class="flex h-5 w-5 shrink-0 items-center justify-center rounded-full bg-success-600 text-white dark:bg-success-500">
                                            <x-filament::icon icon="heroicon-m-check" class="h-3.5 w-3.5" />
                                        </span>
                                    @else
                                        <span class="flex h-5 w-5 shrink-0 items-center justify-center rounded-full border border-gray-300 text-gray-400 dark:border-white/10">
                                            <x-filament::icon icon="heroicon-m-minus" class="h-3.5 w-3.5" />
                                        </span>
                                    @endif
                                    <span class="text-sm font-medium text-gray-950 dark:text-white">{{ $item['label'] }}</span>
                                </div>
                                <span class="rounded-md border border-gray-200 px-2.5 py-1 text-xs font-medium text-gray-600 dark:border-white/10 dark:text-gray-300">
                                    {{ $item['ready'] ? 'Ready' : 'Perlu dicek' }}
                                </span>
                            </div>
                        @endforeach
                    </div>
                </x-filament::section>

                <x-filament::section heading="Langkah berikutnya">
                    <div class="divide-y divide-gray-200 dark:divide-white/10">
                        @foreach ($nextActions as $action)
                            <a href="{{ $action['href'] }}" class="flex items-center justify-between gap-4 py-4 text-sm first:pt-0 last:pb-0">
                                <span class="flex items-center gap-3 font-medium text-gray-950 dark:text-white">
                                    <x-filament::icon :icon="$action['icon']" class="h-5 w-5 text-gray-500 dark:text-gray-400" />
                                    {{ $action['label'] }}
                                </span>
                                <x-filament::icon icon="heroicon-m-chevron-right" class="h-4 w-4 text-gray-400" />
                            </a>
                        @endforeach
                    </div>
                </x-filament::section>

                @if ($checkoutReady)
                    <section class="rounded-lg border border-success-200 bg-success-50 p-5 text-success-900 shadow-sm dark:border-success-500/30 dark:bg-success-500/10 dark:text-success-100">
                        <div class="flex gap-4">
                            <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-full bg-success-600 text-white dark:bg-success-500">
                                <x-filament::icon icon="heroicon-m-check" class="h-5 w-5" />
                            </span>
                            <p class="text-sm font-medium leading-6">Shipping is ready. Customers can calculate and select shipping at checkout.</p>
                        </div>
                    </section>
                @else
                    <section class="rounded-lg border border-gray-200 bg-white p-5 text-gray-600 shadow-sm dark:border-white/10 dark:bg-gray-900 dark:text-gray-300">
                        <p class="text-sm font-medium leading-6">Pengiriman belum siap. Review status untuk melihat item yang perlu diperbaiki.</p>
                    </section>
                @endif
            </aside>
        </div>
    </div>
</x-filament-panels::page>

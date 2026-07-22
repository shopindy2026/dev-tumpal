<x-filament-panels::page>
    @php
        $settings = $settings ?? null;
        $emailPreview = $emailPreview ?? [];

        $customerWhatsappEnabled = (bool) old('customer_whatsapp_enabled', $settings?->customer_whatsapp_enabled ?? true);
        $customerEmailEnabled = (bool) old('customer_email_enabled', $settings?->customer_email_enabled ?? true);
        $merchantWhatsappEnabled = (bool) old('merchant_whatsapp_enabled', $settings?->merchant_whatsapp_enabled ?? true);
        $merchantEmailEnabled = (bool) old('merchant_email_enabled', $settings?->merchant_email_enabled ?? true);
        $domainAlertsEnabled = (bool) ($settings?->merchant_domain_lifecycle_email_enabled ?? true)
            || (bool) ($settings?->merchant_domain_dns_email_enabled ?? true);
        $billingRemindersEnabled = $merchantWhatsappEnabled || $merchantEmailEnabled;
        $defaultLanguage = old('default_language', $settings?->default_language ?? 'id');
        $senderDisplayName = old('sender_display_name', $settings?->sender_display_name ?? '');
        $replyToEmail = old('reply_to_email', $settings?->reply_to_email ?? '');

        $statusPill = fn (bool $enabled): string => $enabled ? 'Aktif' : 'Nonaktif';
        $statusClass = fn (bool $enabled): string => $enabled
            ? 'border-success-200 bg-success-50 text-success-700 dark:border-success-500/30 dark:bg-success-500/10 dark:text-success-300'
            : 'border-gray-200 bg-gray-50 text-gray-500 dark:border-white/10 dark:bg-white/5 dark:text-gray-400';

        $summaryBlocks = [
            [
                'title' => 'Customer',
                'enabled' => $customerWhatsappEnabled || $customerEmailEnabled,
                'description' => $customerWhatsappEnabled && $customerEmailEnabled
                    ? 'WhatsApp dan Email aktif untuk pelanggan.'
                    : (($customerWhatsappEnabled || $customerEmailEnabled) ? 'Sebagian channel pelanggan aktif.' : 'Channel pelanggan nonaktif.'),
                'icon' => 'heroicon-o-chat-bubble-oval-left',
            ],
            [
                'title' => 'Merchant',
                'enabled' => $merchantWhatsappEnabled || $merchantEmailEnabled,
                'description' => $merchantWhatsappEnabled && ! $merchantEmailEnabled
                    ? 'WhatsApp aktif, Email nonaktif.'
                    : (($merchantWhatsappEnabled && $merchantEmailEnabled) ? 'WhatsApp dan Email aktif.' : 'Sebagian channel merchant aktif.'),
                'icon' => 'heroicon-o-building-storefront',
            ],
            [
                'title' => 'Domain alerts',
                'enabled' => $domainAlertsEnabled,
                'description' => 'Sistem memantau status domain toko.',
                'icon' => 'heroicon-o-shield-check',
            ],
            [
                'title' => 'Billing reminders',
                'enabled' => $billingRemindersEnabled,
                'description' => 'Pengingat tagihan mengikuti siklus penagihan.',
                'icon' => 'heroicon-o-document-text',
            ],
        ];

        $customerRows = [
            [
                'field' => 'customer_whatsapp_enabled',
                'enabled' => $customerWhatsappEnabled,
                'title' => 'WhatsApp',
                'description' => 'Kirim update pesanan via WhatsApp.',
                'icon' => 'heroicon-o-chat-bubble-left-right',
            ],
            [
                'field' => 'customer_email_enabled',
                'enabled' => $customerEmailEnabled,
                'title' => 'Email',
                'description' => 'Kirim update pesanan via Email.',
                'icon' => 'heroicon-o-envelope',
            ],
        ];

        $merchantRows = [
            [
                'field' => 'merchant_whatsapp_enabled',
                'enabled' => $merchantWhatsappEnabled,
                'title' => 'WhatsApp',
                'description' => 'Terima notifikasi order dan pengingat tagihan.',
                'icon' => 'heroicon-o-chat-bubble-left-right',
            ],
            [
                'field' => 'merchant_email_enabled',
                'enabled' => $merchantEmailEnabled,
                'title' => 'Email',
                'description' => 'Terima notifikasi order dan pengingat tagihan.',
                'icon' => 'heroicon-o-envelope',
            ],
        ];

        $templateShortcuts = [
            [
                'title' => 'Customer templates',
                'description' => 'Kelola template notifikasi untuk pelanggan.',
                'icon' => 'heroicon-o-document-text',
                'url' => \App\Filament\Pages\NotificationTemplates::getUrl().'?audience=customer',
            ],
            [
                'title' => 'Merchant templates',
                'description' => 'Kelola template notifikasi untuk merchant.',
                'icon' => 'heroicon-o-building-storefront',
                'url' => \App\Filament\Pages\NotificationTemplates::getUrl().'?audience=merchant',
            ],
            [
                'title' => 'Billing templates',
                'description' => 'Kelola template notifikasi untuk penagihan.',
                'icon' => 'heroicon-o-clipboard-document-check',
                'url' => \App\Filament\Pages\NotificationTemplates::getUrl().'?audience=billing',
            ],
        ];
    @endphp

    <div class="mx-auto max-w-7xl space-y-6">
        <nav aria-label="Notification sections" class="w-full overflow-x-auto">
            <div class="inline-flex min-w-max rounded-xl border border-gray-200 bg-white p-1 shadow-sm dark:border-white/10 dark:bg-gray-900">
                @foreach (['Ringkasan', 'Channel', 'Template', 'Pengiriman'] as $tab)
                    <button
                        type="button"
                        class="min-w-32 rounded-lg px-6 py-2.5 text-sm font-semibold transition {{ $loop->first ? 'bg-warning-50 text-gray-950 shadow-sm ring-1 ring-warning-200 dark:bg-warning-500/10 dark:text-white dark:ring-warning-500/30' : 'text-gray-500 hover:bg-gray-50 hover:text-gray-900 dark:text-gray-400 dark:hover:bg-white/5 dark:hover:text-white' }}"
                    >
                        {{ $tab }}
                    </button>
                @endforeach
            </div>
        </nav>

        <section class="overflow-hidden rounded-2xl border border-gray-200 bg-white shadow-sm dark:border-white/10 dark:bg-gray-900">
            <div class="grid gap-0 md:grid-cols-2 xl:grid-cols-4">
                @foreach ($summaryBlocks as $block)
                    <div class="flex gap-5 p-6 {{ ! $loop->first ? 'border-t border-gray-200 md:border-t-0 md:border-s dark:border-white/10' : '' }} {{ $loop->iteration === 3 ? 'md:border-t xl:border-t-0' : '' }}">
                        <div class="flex h-14 w-14 shrink-0 items-center justify-center rounded-xl bg-success-50 text-gray-700 ring-1 ring-success-100 dark:bg-success-500/10 dark:text-gray-200 dark:ring-success-500/20">
                            <x-filament::icon :icon="$block['icon']" class="h-7 w-7" />
                        </div>

                        <div class="min-w-0 space-y-2">
                            <div class="flex flex-wrap items-center gap-2">
                                <h2 class="text-base font-semibold text-gray-950 dark:text-white">{{ $block['title'] }}</h2>
                                <span class="inline-flex items-center rounded-md border px-2 py-0.5 text-xs font-semibold {{ $statusClass($block['enabled']) }}">
                                    {{ $statusPill($block['enabled']) }}
                                </span>
                            </div>
                            <p class="text-sm leading-6 text-gray-600 dark:text-gray-400">{{ $block['description'] }}</p>
                        </div>
                    </div>
                @endforeach
            </div>
        </section>

        <form method="POST" action="{{ route('admin.settings.notifications.update') }}" class="space-y-6" novalidate>
            @csrf
            @method('PUT')

            <div class="grid gap-6 lg:grid-cols-2">
                <section class="rounded-2xl border border-gray-200 bg-white shadow-sm dark:border-white/10 dark:bg-gray-900">
                    <div class="border-b border-gray-100 px-6 py-5 dark:border-white/10">
                        <h2 class="text-lg font-semibold text-gray-950 dark:text-white">Notifikasi pelanggan</h2>
                    </div>

                    <div class="divide-y divide-gray-100 px-6 dark:divide-white/10">
                        @foreach ($customerRows as $row)
                            <div class="flex items-center justify-between gap-4 py-5">
                                <div class="flex min-w-0 items-center gap-4">
                                    <div class="flex h-12 w-12 shrink-0 items-center justify-center rounded-xl bg-gray-50 text-gray-600 ring-1 ring-gray-200 dark:bg-white/5 dark:text-gray-300 dark:ring-white/10">
                                        <x-filament::icon :icon="$row['icon']" class="h-6 w-6" />
                                    </div>
                                    <div class="min-w-0">
                                        <p class="text-sm font-semibold text-gray-950 dark:text-white">{{ $row['title'] }}</p>
                                        <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">{{ $row['description'] }}</p>
                                    </div>
                                </div>

                                <input type="hidden" name="{{ $row['field'] }}" value="0">
                                <label for="{{ $row['field'] }}" class="relative inline-flex h-6 w-11 shrink-0 cursor-pointer items-center">
                                    <span class="sr-only">{{ $row['title'] }}</span>
                                    <input
                                        id="{{ $row['field'] }}"
                                        name="{{ $row['field'] }}"
                                        type="checkbox"
                                        value="1"
                                        class="peer sr-only"
                                        @checked($row['enabled'])
                                    >
                                    <span class="absolute inset-0 rounded-full border border-gray-200 bg-gray-200 transition peer-checked:border-success-500 peer-checked:bg-success-500 dark:border-white/10 dark:bg-gray-700 dark:peer-checked:border-success-500 dark:peer-checked:bg-success-500"></span>
                                    <span class="absolute left-0.5 top-0.5 h-5 w-5 rounded-full bg-white shadow-sm transition peer-checked:translate-x-5"></span>
                                </label>
                            </div>
                        @endforeach
                    </div>

                    <div class="border-t border-gray-100 px-6 py-4 dark:border-white/10">
                        <p class="flex items-start gap-2 text-sm text-gray-500 dark:text-gray-400">
                            <x-filament::icon icon="heroicon-m-check-circle" class="mt-0.5 h-4 w-4 shrink-0 text-success-600 dark:text-success-400" />
                            <span>Notifikasi aktif untuk order dibuat, dibayar, dikirim, dan kedaluwarsa.</span>
                        </p>
                    </div>
                </section>

                <section class="rounded-2xl border border-gray-200 bg-white shadow-sm dark:border-white/10 dark:bg-gray-900">
                    <div class="border-b border-gray-100 px-6 py-5 dark:border-white/10">
                        <h2 class="text-lg font-semibold text-gray-950 dark:text-white">Notifikasi merchant</h2>
                    </div>

                    <div class="divide-y divide-gray-100 px-6 dark:divide-white/10">
                        @foreach ($merchantRows as $row)
                            <div class="flex items-center justify-between gap-4 py-5">
                                <div class="flex min-w-0 items-center gap-4">
                                    <div class="flex h-12 w-12 shrink-0 items-center justify-center rounded-xl bg-gray-50 text-gray-600 ring-1 ring-gray-200 dark:bg-white/5 dark:text-gray-300 dark:ring-white/10">
                                        <x-filament::icon :icon="$row['icon']" class="h-6 w-6" />
                                    </div>
                                    <div class="min-w-0">
                                        <p class="text-sm font-semibold text-gray-950 dark:text-white">{{ $row['title'] }}</p>
                                        <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">{{ $row['description'] }}</p>
                                    </div>
                                </div>

                                <input type="hidden" name="{{ $row['field'] }}" value="0">
                                <label for="{{ $row['field'] }}" class="relative inline-flex h-6 w-11 shrink-0 cursor-pointer items-center">
                                    <span class="sr-only">{{ $row['title'] }}</span>
                                    <input
                                        id="{{ $row['field'] }}"
                                        name="{{ $row['field'] }}"
                                        type="checkbox"
                                        value="1"
                                        class="peer sr-only"
                                        @checked($row['enabled'])
                                    >
                                    <span class="absolute inset-0 rounded-full border border-gray-200 bg-gray-200 transition peer-checked:border-success-500 peer-checked:bg-success-500 dark:border-white/10 dark:bg-gray-700 dark:peer-checked:border-success-500 dark:peer-checked:bg-success-500"></span>
                                    <span class="absolute left-0.5 top-0.5 h-5 w-5 rounded-full bg-white shadow-sm transition peer-checked:translate-x-5"></span>
                                </label>
                            </div>
                        @endforeach
                    </div>
                </section>
            </div>

            <section class="rounded-2xl border border-gray-200 bg-white p-6 shadow-sm dark:border-white/10 dark:bg-gray-900">
                <h2 class="text-lg font-semibold text-gray-950 dark:text-white">Pengaturan tambahan</h2>

                <div class="mt-5 grid gap-4 lg:grid-cols-3">
                    <label class="space-y-2">
                        <span class="text-sm font-medium text-gray-700 dark:text-gray-200">Bahasa notifikasi default</span>
                        <x-filament::input.wrapper>
                            <x-filament::input.select name="default_language">
                                @foreach (['id' => 'Bahasa Indonesia', 'en' => 'Bahasa Inggris'] as $value => $label)
                                    <option value="{{ $value }}" @selected($defaultLanguage === $value)>{{ $label }}</option>
                                @endforeach
                            </x-filament::input.select>
                        </x-filament::input.wrapper>
                        @error('default_language')
                            <p class="text-sm text-danger-600 dark:text-danger-400">{{ $message }}</p>
                        @enderror
                    </label>

                    <label class="space-y-2">
                        <span class="text-sm font-medium text-gray-700 dark:text-gray-200">Nama pengirim (sender name)</span>
                        <x-filament::input.wrapper>
                            <x-filament::input
                                type="text"
                                name="sender_display_name"
                                value="{{ $senderDisplayName }}"
                                placeholder="Shopindy Official"
                            />
                        </x-filament::input.wrapper>
                        @error('sender_display_name')
                            <p class="text-sm text-danger-600 dark:text-danger-400">{{ $message }}</p>
                        @enderror
                    </label>

                    <label class="space-y-2">
                        <span class="text-sm font-medium text-gray-700 dark:text-gray-200">Email balasan (reply-to)</span>
                        <x-filament::input.wrapper>
                            <x-filament::input
                                type="email"
                                name="reply_to_email"
                                value="{{ $replyToEmail }}"
                                placeholder="support@shopindy.id"
                            />
                        </x-filament::input.wrapper>
                        @error('reply_to_email')
                            <p class="text-sm text-danger-600 dark:text-danger-400">{{ $message }}</p>
                        @enderror
                    </label>
                </div>

                <div class="mt-5 rounded-xl border border-gray-200 bg-gray-50 px-4 py-3 dark:border-white/10 dark:bg-white/5">
                    <div class="flex flex-col gap-3 text-sm text-gray-600 md:flex-row md:items-center md:gap-6 dark:text-gray-300">
                        <p class="flex items-center gap-2 font-semibold text-gray-950 dark:text-white">
                            <x-filament::icon icon="heroicon-o-envelope" class="h-5 w-5 text-gray-500 dark:text-gray-400" />
                            <span>Preview email pelanggan</span>
                        </p>
                        <p>Dari: {{ data_get($emailPreview, 'from', 'Shopindy Official <notifications@mail.shopindy.id>') }}</p>
                        <p class="md:border-s md:border-gray-200 md:ps-6 dark:md:border-white/10">Balas ke: {{ data_get($emailPreview, 'reply_to_email', 'support@shopindy.id') }}</p>
                    </div>
                </div>
            </section>

            <div class="grid overflow-hidden rounded-2xl border border-gray-200 bg-white shadow-sm md:grid-cols-3 dark:border-white/10 dark:bg-gray-900">
                @foreach ($templateShortcuts as $shortcut)
                    <a
                        href="{{ $shortcut['url'] }}"
                        class="group flex items-center gap-5 p-6 transition hover:bg-gray-50 dark:hover:bg-white/5 {{ ! $loop->first ? 'border-t border-gray-200 md:border-t-0 md:border-s dark:border-white/10' : '' }}"
                    >
                        <span class="flex h-14 w-14 shrink-0 items-center justify-center rounded-xl bg-warning-50 text-gray-700 ring-1 ring-warning-100 dark:bg-warning-500/10 dark:text-gray-200 dark:ring-warning-500/20">
                            <x-filament::icon :icon="$shortcut['icon']" class="h-7 w-7" />
                        </span>

                        <span class="min-w-0 grow">
                            <span class="block text-sm font-semibold text-gray-950 dark:text-white">{{ $shortcut['title'] }}</span>
                            <span class="mt-1 block text-sm leading-6 text-gray-500 dark:text-gray-400">{{ $shortcut['description'] }}</span>
                        </span>

                        <x-filament::icon icon="heroicon-m-chevron-right" class="h-5 w-5 shrink-0 text-gray-400 transition group-hover:text-gray-700 dark:text-gray-500 dark:group-hover:text-gray-200" />
                    </a>
                @endforeach
            </div>

            <div class="flex justify-end">
                <x-filament::button type="submit" size="lg" class="min-w-44 justify-center">
                    Simpan perubahan
                </x-filament::button>
            </div>
        </form>
    </div>
</x-filament-panels::page>

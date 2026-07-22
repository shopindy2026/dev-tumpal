<x-filament-panels::page>
    @php
        $selectedMethodCodes = (array) ($this->data['enabled_method_codes'] ?? []);
    @endphp

    <div class="rounded-[2rem] border border-slate-200/80 bg-white/90 p-5 shadow-[0_24px_80px_-48px_rgba(15,23,42,0.45)] sm:p-6 lg:p-8 dark:border-white/10 dark:bg-gray-950/70">
        <div class="grid gap-6 xl:grid-cols-[minmax(0,1fr)_25rem]">
            <form wire:submit="saveMethodSettings" class="min-w-0">
                <section class="rounded-3xl border border-slate-200 bg-white p-5 shadow-sm sm:p-6 dark:border-white/10 dark:bg-gray-900">
                    <div class="flex flex-col gap-4 border-b border-slate-200 pb-5 sm:flex-row sm:items-start sm:justify-between dark:border-white/10">
                        <div>
                            <h2 class="text-lg font-semibold tracking-tight text-slate-950 dark:text-white">Metode pembayaran</h2>
                            <p class="mt-2 text-sm leading-6 text-slate-500 dark:text-slate-400">Aktifkan metode yang ingin Anda gunakan.</p>
                        </div>

                        <span class="inline-flex w-fit items-center rounded-full border border-primary-200 bg-primary-50 px-3 py-1 text-xs font-semibold text-primary-700 dark:border-primary-400/20 dark:bg-primary-500/10 dark:text-primary-200">
                            {{ $enabledMethodCount }} metode aktif
                        </span>
                    </div>

                    @if (! $hasAvailableMethods)
                        <div class="mt-6 rounded-2xl border border-red-100 bg-red-50 p-4 text-sm leading-6 text-red-700 dark:border-red-400/20 dark:bg-red-500/10 dark:text-red-100">
                            <p class="font-semibold">{{ $emptyState['title'] ?? 'Belum ada metode tersedia' }}</p>
                            <p class="mt-1">{{ $emptyState['body'] ?? 'Metode pembayaran belum tersedia karena kesiapan checkout masih disiapkan.' }}</p>
                        </div>
                    @else
                        <div class="mt-6 space-y-7">
                            @foreach ($methodSections as $section)
                                <section class="space-y-4">
                                    <div class="flex items-center gap-3 text-slate-800 dark:text-slate-100">
                                        <x-filament::icon :icon="$section['icon']" class="h-5 w-5 text-slate-500 dark:text-slate-400" />
                                        <h3 class="text-sm font-semibold">{{ $section['title'] }}</h3>
                                    </div>

                                    @if ($section['methods'] !== [])
                                        <div class="grid gap-3 sm:grid-cols-2">
                                            @foreach ($section['methods'] as $method)
                                                <label
                                                    for="payment-method-{{ $method['code'] }}"
                                                    class="group flex min-h-[3.75rem] cursor-pointer items-center gap-3 rounded-2xl border border-slate-200 bg-white px-4 py-3 shadow-sm transition hover:border-primary-200 hover:bg-primary-50/30 dark:border-white/10 dark:bg-gray-950 dark:hover:border-primary-400/30 dark:hover:bg-primary-500/10"
                                                >
                                                    <input
                                                        id="payment-method-{{ $method['code'] }}"
                                                        type="checkbox"
                                                        value="{{ $method['code'] }}"
                                                        name="enabled_method_codes[]"
                                                        wire:model="data.enabled_method_codes"
                                                        @checked(in_array($method['code'], $selectedMethodCodes, true))
                                                        class="peer sr-only merchant-payment-toggle"
                                                    >

                                                    <span class="flex h-9 w-14 shrink-0 items-center justify-center rounded-xl border border-slate-100 bg-slate-50 dark:border-white/10 dark:bg-white/5">
                                                        @if ($method['logo_path'] !== null)
                                                            <img
                                                                src="{{ $method['logo_path'] }}"
                                                                alt=""
                                                                aria-hidden="true"
                                                                loading="lazy"
                                                                decoding="async"
                                                                class="h-5 w-10 object-contain opacity-90 saturate-75"
                                                            >
                                                        @else
                                                            <span class="text-[0.65rem] font-bold text-slate-500 dark:text-slate-300">{{ $method['fallback'] }}</span>
                                                        @endif
                                                    </span>

                                                    <span class="min-w-0 flex-1 text-sm font-semibold leading-snug text-slate-950 dark:text-white">
                                                        {{ $method['label'] }}
                                                    </span>

                                                    <span class="relative ml-auto inline-flex h-6 w-11 shrink-0 rounded-full bg-slate-200 transition after:absolute after:left-1 after:top-1 after:h-4 after:w-4 after:rounded-full after:bg-white after:shadow-sm after:transition after:content-[''] peer-checked:bg-primary-600 peer-checked:after:translate-x-5 dark:bg-white/15 dark:peer-checked:bg-primary-500"></span>
                                                </label>
                                            @endforeach
                                        </div>
                                    @endif
                                </section>
                            @endforeach
                        </div>

                        <div class="mt-7 flex items-start gap-3 rounded-2xl border border-primary-100 bg-primary-50/70 px-4 py-3 text-sm leading-6 text-primary-800 dark:border-primary-400/20 dark:bg-primary-500/10 dark:text-primary-100">
                            <x-filament::icon icon="heroicon-o-information-circle" class="mt-0.5 h-5 w-5 shrink-0 text-primary-600 dark:text-primary-300" />
                            <p>Pilih minimal satu metode aktif agar pelanggan dapat melakukan pembayaran.</p>
                        </div>

                        @error('enabled_method_codes')
                            <p class="mt-3 text-sm text-red-600 dark:text-red-300">{{ $message }}</p>
                        @enderror

                        <button
                            type="submit"
                            class="mt-6 flex w-full items-center justify-center rounded-2xl bg-primary-600 px-5 py-3 text-sm font-semibold text-white shadow-lg shadow-primary-600/20 transition hover:bg-primary-700 focus:outline-none focus:ring-2 focus:ring-primary-500 focus:ring-offset-2 dark:bg-primary-500 dark:hover:bg-primary-400 dark:focus:ring-offset-gray-950"
                        >
                            Simpan perubahan
                        </button>

                        <p class="mt-3 text-center text-sm text-slate-400 dark:text-slate-500">Perubahan akan langsung diterapkan ke toko Anda.</p>
                    @endif
                </section>
            </form>

            <aside class="grid min-w-0 gap-5">
                <section class="rounded-3xl border border-slate-200 bg-white p-5 shadow-sm sm:p-6 dark:border-white/10 dark:bg-gray-900">
                    <div class="mb-5 flex items-start justify-between gap-4">
                        <h2 class="text-lg font-semibold tracking-tight text-slate-950 dark:text-white">Akun pembayaran</h2>
                        <span class="flex h-12 w-12 shrink-0 items-center justify-center rounded-full bg-slate-900 text-white shadow-lg shadow-slate-900/15 dark:bg-white dark:text-slate-900">
                            <x-filament::icon icon="heroicon-o-building-storefront" class="h-6 w-6" />
                        </span>
                    </div>

                    <div class="space-y-3">
                        @foreach ($accountRows as $row)
                            <div @class([
                                'flex items-center gap-3 text-sm',
                                'border-t border-slate-200 pt-4 dark:border-white/10' => $row['divider_before'],
                            ])>
                                <x-filament::icon :icon="$row['icon']" class="h-5 w-5 shrink-0 text-slate-500 dark:text-slate-400" />
                                <span class="min-w-0 flex-1 text-slate-500 dark:text-slate-400">{{ $row['label'] }}</span>

                                @if ($row['tone'] === null)
                                    <span class="text-right font-semibold text-slate-950 dark:text-white">{{ $row['value'] }}</span>
                                @else
                                    <span @class([
                                        'inline-flex shrink-0 items-center rounded-lg px-2.5 py-1 text-xs font-semibold',
                                        'bg-emerald-50 text-emerald-700 dark:bg-emerald-500/10 dark:text-emerald-300' => $row['tone'] === 'success',
                                        'bg-red-50 text-red-700 dark:bg-red-500/10 dark:text-red-300' => $row['tone'] === 'danger',
                                        'bg-slate-100 text-slate-700 dark:bg-white/10 dark:text-slate-300' => ! in_array($row['tone'], ['success', 'danger'], true),
                                    ])>
                                        {{ $row['value'] }}
                                    </span>
                                @endif
                            </div>
                        @endforeach
                    </div>
                </section>

                <section class="rounded-3xl border border-slate-200 bg-white p-5 shadow-sm sm:p-6 dark:border-white/10 dark:bg-gray-900">
                    <h2 class="text-lg font-semibold tracking-tight text-slate-950 dark:text-white">Kesiapan checkout</h2>

                    <div class="mt-5 divide-y divide-slate-200 dark:divide-white/10">
                        @foreach ($readinessRows as $row)
                            <div class="flex items-center gap-3 py-3 first:pt-0 last:pb-0">
                                <x-filament::icon
                                    :icon="$row['icon']"
                                    @class([
                                        'h-5 w-5 shrink-0',
                                        'text-emerald-600 dark:text-emerald-300' => $row['tone'] === 'success',
                                        'text-red-600 dark:text-red-300' => $row['tone'] === 'danger',
                                    ])
                                />
                                <span class="min-w-0 flex-1 text-sm font-medium text-slate-600 dark:text-slate-300">{{ $row['label'] }}</span>
                                <span @class([
                                    'inline-flex shrink-0 items-center rounded-lg px-2.5 py-1 text-xs font-semibold',
                                    'bg-emerald-50 text-emerald-700 dark:bg-emerald-500/10 dark:text-emerald-300' => $row['tone'] === 'success',
                                    'bg-red-50 text-red-700 dark:bg-red-500/10 dark:text-red-300' => $row['tone'] === 'danger',
                                ])>
                                    {{ $row['value'] }}
                                </span>
                                <x-filament::icon icon="heroicon-o-chevron-right" class="h-4 w-4 shrink-0 text-slate-400 dark:text-slate-500" />
                            </div>
                        @endforeach
                    </div>
                </section>

                <section class="relative overflow-hidden rounded-3xl border border-slate-200 bg-white p-5 shadow-sm sm:p-6 dark:border-white/10 dark:bg-gray-900">
                    <div class="relative z-10 max-w-[20rem]">
                        <h2 class="text-lg font-semibold tracking-tight text-slate-950 dark:text-white">Bantuan & langkah berikutnya</h2>
                        <p class="mt-3 text-sm leading-6 text-slate-500 dark:text-slate-400">
                            Pelajari panduan atau hubungi tim kami jika mengalami kendala saat mengaktifkan metode pembayaran.
                        </p>
                    </div>

                    <span class="absolute right-6 top-6 flex h-14 w-14 items-center justify-center rounded-full bg-slate-900 text-white shadow-lg shadow-slate-900/15 dark:bg-white dark:text-slate-900">
                        <x-filament::icon icon="heroicon-o-lifebuoy" class="h-7 w-7" />
                    </span>

                    <div class="relative z-10 mt-5 flex justify-end">
                        <a
                            href="{{ $supportHref }}"
                            class="inline-flex items-center gap-2 rounded-xl border border-slate-200 bg-white px-3.5 py-2 text-sm font-semibold text-primary-700 shadow-sm transition hover:border-primary-200 hover:bg-primary-50 dark:border-white/10 dark:bg-gray-950 dark:text-primary-300 dark:hover:bg-primary-500/10"
                        >
                            <span>Buka pusat bantuan</span>
                            <x-filament::icon icon="heroicon-o-arrow-top-right-on-square" class="h-4 w-4" />
                        </a>
                    </div>
                </section>
            </aside>
        </div>
    </div>

    <x-filament-actions::modals />
</x-filament-panels::page>

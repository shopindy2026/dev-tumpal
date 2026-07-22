@php
    $money = static fn (int|string|null $value): string => 'IDR '.number_format((int) $value);
    $formatDate = static fn (mixed $value, string $fallback = '-'): string => $value instanceof \Illuminate\Support\Carbon
        ? $value->format('d M Y')
        : $fallback;
    $options = collect(data_get($context, 'options', []));
    $selectedPreview = data_get($context, 'selectedPreview');
    $outstandingInvoice = data_get($context, 'outstandingInvoice');
    $isOutstandingPastDue = $outstandingInvoice?->status === \App\Models\SubscriptionInvoice::STATUS_PAST_DUE;
    $statusLabel = match ((string) data_get($context, 'subscription.status')) {
        \App\Models\StoreSubscription::STATUS_ACTIVE => 'Aktif',
        \App\Models\StoreSubscription::STATUS_PAST_DUE => 'Tertunggak',
        \App\Models\StoreSubscription::STATUS_BLOCKED => 'Diblokir',
        \App\Models\StoreSubscription::STATUS_SUSPENDED => 'Disuspensi',
        default => data_get($context, 'currentStatusLabel', '-'),
    };
@endphp

<x-filament-panels::page>
    <div class="space-y-5">
        <section class="overflow-hidden rounded-2xl border border-gray-200 bg-white shadow-sm dark:border-white/10 dark:bg-gray-900">
            <div class="grid md:grid-cols-3">
                <div class="flex items-center gap-4 p-5 sm:p-6">
                    <span class="flex h-12 w-12 shrink-0 items-center justify-center rounded-full bg-emerald-50 text-emerald-700 ring-1 ring-emerald-100 dark:bg-emerald-500/10 dark:text-emerald-300 dark:ring-emerald-500/20">
                        <x-filament::icon icon="heroicon-o-shield-check" class="h-6 w-6" />
                    </span>
                    <div class="min-w-0">
                        <p class="text-xs font-semibold uppercase tracking-wide text-gray-500 dark:text-gray-400">Paket saat ini</p>
                        <div class="mt-1.5 flex flex-wrap items-center gap-2">
                            <p class="text-lg font-semibold text-gray-950 dark:text-white">{{ data_get($context, 'currentPhaseLabel', 'Trial') }}</p>
                            <x-filament::badge :color="$statusLabel === 'Aktif' ? 'success' : 'danger'">{{ $statusLabel }}</x-filament::badge>
                        </div>
                    </div>
                </div>

                <div class="flex items-center gap-4 border-t border-gray-200 p-5 sm:p-6 md:border-s md:border-t-0 dark:border-white/10">
                    <span class="flex h-12 w-12 shrink-0 items-center justify-center rounded-full bg-gray-100 text-gray-600 ring-1 ring-gray-200 dark:bg-white/10 dark:text-gray-300 dark:ring-white/10">
                        <x-filament::icon icon="heroicon-o-calendar-days" class="h-6 w-6" />
                    </span>
                    <div class="min-w-0">
                        <p class="text-xs font-semibold uppercase tracking-wide text-gray-500 dark:text-gray-400">Prepay dimulai</p>
                        <p class="mt-1.5 text-base font-semibold text-gray-950 dark:text-white">{{ $formatDate(data_get($selectedPreview, 'starts_from_period'), 'Belum dijadwalkan') }}</p>
                        <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">Setelah periode aktif</p>
                    </div>
                </div>

                <div class="flex items-center gap-4 border-t border-gray-200 p-5 sm:p-6 md:border-s md:border-t-0 dark:border-white/10">
                    <span @class([
                        'flex h-12 w-12 shrink-0 items-center justify-center rounded-full ring-1',
                        'bg-red-50 text-red-600 ring-red-100 dark:bg-red-500/10 dark:text-red-300 dark:ring-red-500/20' => $isOutstandingPastDue,
                        'bg-amber-50 text-amber-700 ring-amber-100 dark:bg-amber-500/10 dark:text-amber-300 dark:ring-amber-500/20' => $outstandingInvoice && ! $isOutstandingPastDue,
                        'bg-gray-100 text-gray-600 ring-gray-200 dark:bg-white/10 dark:text-gray-300 dark:ring-white/10' => ! $outstandingInvoice,
                    ])>
                        <x-filament::icon :icon="$outstandingInvoice ? 'heroicon-o-exclamation-circle' : 'heroicon-o-document-check'" class="h-6 w-6" />
                    </span>
                    <div class="min-w-0">
                        <p class="text-xs font-semibold uppercase tracking-wide text-gray-500 dark:text-gray-400">Invoice belum dibayar</p>
                        <p class="mt-1.5 truncate text-base font-semibold text-gray-950 dark:text-white">
                            {{ $outstandingInvoice?->invoice_number ?? 'Tidak ada' }}
                        </p>
                        <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">
                            {{ $outstandingInvoice ? $money($outstandingInvoice->total_amount) : 'Pembayaran aman' }}
                        </p>
                    </div>
                </div>
            </div>
        </section>

        <div class="space-y-5">
            <section class="rounded-2xl border border-gray-200 bg-white shadow-sm dark:border-white/10 dark:bg-gray-900">
                <header class="border-b border-gray-200 px-5 py-4 dark:border-white/10">
                    <h2 class="text-base font-semibold text-gray-950 dark:text-white">Pilih durasi prepay</h2>
                    <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">Pilih periode yang paling sesuai untuk toko Anda.</p>
                </header>

                @if ($options->isNotEmpty())
                    <div class="mx-auto grid max-w-6xl gap-4 p-4 sm:p-5 lg:grid-cols-3 lg:gap-5 lg:p-6">
                        @foreach ($options as $option)
                            @php
                                $isSelected = $selectedMonths === $option['months'];
                                $discountPercentage = (float) $option['discount_percentage'];
                                $discountCopy = $discountPercentage > 0
                                    ? 'Hemat '.rtrim(rtrim(number_format($discountPercentage, 2, '.', ''), '0'), '.').'%'
                                    : 'Tanpa diskon';
                            @endphp

                            <article
                                wire:key="prepay-option-{{ $option['months'] }}"
                                @class([
                                    'flex flex-col self-start rounded-2xl border p-5 transition sm:p-6',
                                    'border-primary-400 bg-primary-50/60 shadow-md ring-1 ring-primary-200 dark:border-primary-500/40 dark:bg-primary-500/10 dark:ring-primary-500/20' => $isSelected,
                                    'border-gray-200 bg-white shadow-sm hover:-translate-y-0.5 hover:border-gray-300 hover:shadow-md dark:border-white/10 dark:bg-gray-900 dark:hover:border-white/20' => ! $isSelected,
                                ])
                            >
                                <div class="flex items-start justify-between gap-4">
                                    <span @class([
                                        'flex h-11 w-11 shrink-0 items-center justify-center rounded-xl ring-1',
                                        'bg-primary-100 text-primary-700 ring-primary-200 dark:bg-primary-500/15 dark:text-primary-300 dark:ring-primary-500/20' => $isSelected,
                                        'bg-gray-100 text-gray-600 ring-gray-200 dark:bg-white/10 dark:text-gray-300 dark:ring-white/10' => ! $isSelected,
                                    ])>
                                        <x-filament::icon icon="heroicon-o-calendar-days" class="h-5 w-5" />
                                    </span>

                                    @if ($isSelected)
                                        <x-filament::badge color="warning">Pilihan Anda</x-filament::badge>
                                    @elseif ($discountPercentage > 0)
                                        <x-filament::badge color="success">{{ $discountCopy }}</x-filament::badge>
                                    @else
                                        <x-filament::badge color="gray">{{ $discountCopy }}</x-filament::badge>
                                    @endif
                                </div>

                                <div class="mt-5">
                                    <div class="flex flex-wrap items-center gap-2">
                                        <h3 class="text-2xl font-semibold tracking-tight text-gray-950 dark:text-white">{{ $option['months'] }} bulan</h3>
                                        @if ($isSelected && $discountPercentage > 0)
                                            <x-filament::badge color="success">{{ $discountCopy }}</x-filament::badge>
                                        @endif
                                    </div>
                                    <p class="mt-2 text-sm text-gray-500 dark:text-gray-400">
                                        {{ $formatDate($option['starts_from_period']) }} - {{ $formatDate($option['covers_until_period']) }}
                                    </p>
                                </div>

                                <div class="mt-6">
                                    <p class="text-2xl font-semibold tracking-tight text-gray-950 dark:text-white">{{ $money($option['net_amount']) }}</p>
                                    <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">Sekali bayar</p>
                                </div>

                                <dl class="mt-5 divide-y divide-gray-200 border-y border-gray-200 text-sm dark:divide-white/10 dark:border-white/10">
                                    <div class="flex items-center justify-between gap-4 py-3">
                                        <dt class="text-gray-500 dark:text-gray-400">Harga awal</dt>
                                        <dd class="font-medium text-gray-950 dark:text-white">{{ $money($option['gross_amount']) }}</dd>
                                    </div>
                                    <div class="flex items-center justify-between gap-4 py-3">
                                        <dt class="text-gray-500 dark:text-gray-400">Diskon</dt>
                                        <dd @class([
                                            'font-medium',
                                            'text-emerald-700 dark:text-emerald-300' => $option['discount_amount'] > 0,
                                            'text-gray-950 dark:text-white' => $option['discount_amount'] === 0,
                                        ])>- {{ $money($option['discount_amount']) }}</dd>
                                    </div>
                                </dl>

                                @if ($isSelected)
                                    <div class="mt-5 border-t border-primary-200 pt-5 dark:border-primary-500/20">
                                        <p class="text-xs font-semibold uppercase tracking-wide text-gray-500 dark:text-gray-400">Detail pilihan</p>
                                        <dl class="mt-2 divide-y divide-gray-200 text-sm dark:divide-white/10">
                                            <div class="flex items-center justify-between gap-4 py-3">
                                                <dt class="text-gray-500 dark:text-gray-400">Mulai</dt>
                                                <dd class="font-medium text-gray-950 dark:text-white">{{ $formatDate($option['starts_from_period']) }}</dd>
                                            </div>
                                            <div class="flex items-center justify-between gap-4 py-3">
                                                <dt class="text-gray-500 dark:text-gray-400">Berakhir</dt>
                                                <dd class="font-medium text-gray-950 dark:text-white">{{ $formatDate($option['covers_until_period']) }}</dd>
                                            </div>
                                            <div class="flex items-center justify-between gap-4 py-3">
                                                <dt class="font-semibold text-gray-950 dark:text-white">Total pembayaran</dt>
                                                <dd class="font-semibold text-gray-950 dark:text-white">{{ $money($option['net_amount']) }}</dd>
                                            </div>
                                        </dl>

                                        <form method="POST" action="{{ route('admin.billing.prepay.store') }}" class="mt-5">
                                            @csrf
                                            <input type="hidden" name="months" value="{{ $option['months'] }}">
                                            <x-filament::button type="submit" icon="heroicon-o-credit-card" class="w-full justify-center">
                                                Lanjutkan ke pembayaran
                                            </x-filament::button>
                                        </form>

                                        <p class="mt-3 flex items-center justify-center gap-1.5 text-xs text-gray-500 dark:text-gray-400">
                                            <x-filament::icon icon="heroicon-o-lock-closed" class="h-3.5 w-3.5" />
                                            Pembayaran aman dan terenkripsi
                                        </p>
                                    </div>
                                @else
                                    <x-filament::button
                                        type="button"
                                        color="gray"
                                        outlined
                                        icon="heroicon-m-arrow-right"
                                        icon-position="after"
                                        wire:click="selectMonths({{ $option['months'] }})"
                                        wire:loading.attr="disabled"
                                        wire:target="selectMonths"
                                        class="mt-6 w-full justify-center"
                                    >
                                        Pilih paket
                                    </x-filament::button>
                                @endif
                            </article>
                        @endforeach
                    </div>
                @else
                    <div class="p-8 text-center">
                        <span class="mx-auto flex h-11 w-11 items-center justify-center rounded-full bg-gray-100 text-gray-500 dark:bg-white/10 dark:text-gray-400">
                            <x-filament::icon icon="heroicon-o-calendar-days" class="h-5 w-5" />
                        </span>
                        <p class="mt-3 text-sm font-semibold text-gray-950 dark:text-white">Opsi prepay belum tersedia</p>
                        <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">Silakan kembali lagi nanti.</p>
                    </div>
                @endif
            </section>

        </div>
    </div>
</x-filament-panels::page>

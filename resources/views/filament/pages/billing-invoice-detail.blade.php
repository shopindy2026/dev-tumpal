@php
    $money = static fn (int|string|null $value): string => 'IDR '.number_format((int) $value);
    $formatDate = static fn (mixed $value, string $fallback = '-'): string => $value instanceof \Illuminate\Support\Carbon
        ? $value->format('d M Y')
        : $fallback;
    $formatDateTime = static fn (mixed $value, string $fallback = '-'): string => $value instanceof \Illuminate\Support\Carbon
        ? $value->format('d M Y, H:i')
        : $fallback;
    $statusLabel = match ((string) $invoice->status) {
        \App\Models\SubscriptionInvoice::STATUS_PAID => 'Dibayar',
        \App\Models\SubscriptionInvoice::STATUS_PAST_DUE => 'Tertunggak',
        \App\Models\SubscriptionInvoice::STATUS_VOIDED => 'Dibatalkan',
        \App\Models\SubscriptionInvoice::STATUS_EXPIRED => 'Kedaluwarsa',
        default => 'Belum dibayar',
    };
    $invoiceKind = match ((string) $invoice->invoice_kind) {
        \App\Models\SubscriptionInvoice::KIND_PREPAY => 'Prepay',
        default => 'Tagihan bulanan',
    };
    $phaseLabel = match ((string) $invoice->phase_snapshot) {
        \App\Models\StoreSubscription::PHASE_TRIAL => 'Trial',
        \App\Models\StoreSubscription::PHASE_INTRO => 'Intro',
        \App\Models\StoreSubscription::PHASE_STANDARD => 'Standard',
        default => ucfirst((string) $invoice->phase_snapshot),
    };
    $isPayable = (bool) data_get($payment, 'is_payable');
    $isPaid = $invoice->status === \App\Models\SubscriptionInvoice::STATUS_PAID;
@endphp

<x-filament-panels::page>
    <div class="space-y-5">
        <section class="overflow-hidden rounded-2xl border border-gray-200 bg-white shadow-sm dark:border-white/10 dark:bg-gray-900">
            <div class="grid xl:grid-cols-[minmax(0,1.2fr)_minmax(14rem,0.75fr)_18rem]">
                <div class="flex items-center gap-4 p-5 sm:p-6">
                    <span @class([
                        'flex h-14 w-14 shrink-0 items-center justify-center rounded-full ring-1',
                        'bg-emerald-50 text-emerald-700 ring-emerald-100 dark:bg-emerald-500/10 dark:text-emerald-300 dark:ring-emerald-500/20' => $isPaid,
                        'bg-red-50 text-red-600 ring-red-100 dark:bg-red-500/10 dark:text-red-300 dark:ring-red-500/20' => $invoice->status === \App\Models\SubscriptionInvoice::STATUS_PAST_DUE,
                        'bg-amber-50 text-amber-700 ring-amber-100 dark:bg-amber-500/10 dark:text-amber-300 dark:ring-amber-500/20' => $invoice->status === \App\Models\SubscriptionInvoice::STATUS_UNPAID,
                        'bg-gray-100 text-gray-600 ring-gray-200 dark:bg-white/10 dark:text-gray-300 dark:ring-white/10' => ! in_array($invoice->status, [\App\Models\SubscriptionInvoice::STATUS_PAID, \App\Models\SubscriptionInvoice::STATUS_PAST_DUE, \App\Models\SubscriptionInvoice::STATUS_UNPAID], true),
                    ])>
                        <x-filament::icon :icon="$isPaid ? 'heroicon-o-check-circle' : 'heroicon-o-document-text'" class="h-7 w-7" />
                    </span>

                    <div class="min-w-0">
                        <p class="text-xs font-semibold uppercase tracking-wide text-gray-500 dark:text-gray-400">Invoice</p>
                        <p class="mt-1 truncate text-lg font-semibold text-gray-950 dark:text-white">{{ $invoice->invoice_number }}</p>
                        <div class="mt-2 flex flex-wrap items-center gap-2">
                            <x-filament::badge :color="data_get($payment, 'status_color', $invoice->statusColor())">{{ $statusLabel }}</x-filament::badge>
                            <span class="text-sm text-gray-500 dark:text-gray-400">Diterbitkan {{ $formatDate($invoice->issued_at) }}</span>
                        </div>
                    </div>
                </div>

                <div class="border-t border-gray-200 p-5 sm:p-6 xl:border-s xl:border-t-0 dark:border-white/10">
                    <p class="text-xs font-semibold uppercase tracking-wide text-gray-500 dark:text-gray-400">{{ $isPayable ? 'Total tagihan' : 'Total invoice' }}</p>
                    <p @class([
                        'mt-2 text-2xl font-semibold tracking-tight',
                        'text-red-600 dark:text-red-300' => $invoice->status === \App\Models\SubscriptionInvoice::STATUS_PAST_DUE,
                        'text-gray-950 dark:text-white' => $invoice->status !== \App\Models\SubscriptionInvoice::STATUS_PAST_DUE,
                    ])>{{ $money($invoice->total_amount) }}</p>
                    <p class="mt-2 text-sm text-gray-500 dark:text-gray-400">
                        @if ($isPaid)
                            Dibayar {{ $formatDateTime($invoice->paid_at) }}
                        @elseif ($isPayable)
                            Jatuh tempo {{ $formatDate($invoice->due_at) }}
                        @else
                            Tidak memerlukan pembayaran
                        @endif
                    </p>
                </div>

                <div class="flex flex-col justify-center gap-2.5 border-t border-gray-200 bg-gray-50/50 p-5 xl:border-s xl:border-t-0 dark:border-white/10 dark:bg-white/[0.02]">
                    @if ($isPayable)
                        <form method="POST" action="{{ route('admin.billing.invoices.pay', ['invoice' => $invoice->id]) }}">
                            @csrf
                            <x-filament::button type="submit" icon="heroicon-o-credit-card" class="w-full justify-center">
                                Bayar invoice
                            </x-filament::button>
                        </form>
                    @elseif ($isPaid)
                        <div class="flex items-center gap-3 rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800 dark:border-emerald-500/20 dark:bg-emerald-500/10 dark:text-emerald-200">
                            <x-filament::icon icon="heroicon-o-check-circle" class="h-5 w-5 shrink-0" />
                            <span class="font-medium">Pembayaran selesai</span>
                        </div>
                    @else
                        <div class="flex items-center gap-3 rounded-xl border border-gray-200 bg-white px-4 py-3 text-sm text-gray-700 dark:border-white/10 dark:bg-white/5 dark:text-gray-200">
                            <x-filament::icon icon="heroicon-o-archive-box" class="h-5 w-5 shrink-0 text-gray-500 dark:text-gray-400" />
                            <span class="font-medium">Invoice ditutup</span>
                        </div>
                    @endif

                    <x-filament::button tag="a" href="{{ url('/admin/billing') }}" color="gray" outlined icon="heroicon-o-squares-2x2" class="w-full justify-center">
                        Ringkasan billing
                    </x-filament::button>
                </div>
            </div>
        </section>

        <div class="grid gap-5 xl:grid-cols-[minmax(0,1.25fr)_minmax(20rem,0.75fr)]">
            <section class="rounded-2xl border border-gray-200 bg-white shadow-sm dark:border-white/10 dark:bg-gray-900">
                <header class="flex items-center gap-3 border-b border-gray-200 px-5 py-4 dark:border-white/10">
                    <x-filament::icon icon="heroicon-o-document-text" class="h-5 w-5 text-gray-500 dark:text-gray-400" />
                    <h2 class="text-base font-semibold text-gray-950 dark:text-white">Detail invoice</h2>
                </header>

                <dl class="divide-y divide-gray-200 px-5 dark:divide-white/10">
                    <div class="grid gap-1 py-4 sm:grid-cols-[minmax(9rem,0.7fr)_minmax(0,1fr)] sm:items-center">
                        <dt class="text-sm text-gray-500 dark:text-gray-400">Jenis invoice</dt>
                        <dd class="text-sm font-semibold text-gray-950 sm:text-end dark:text-white">{{ $invoiceKind }}</dd>
                    </div>
                    <div class="grid gap-1 py-4 sm:grid-cols-[minmax(9rem,0.7fr)_minmax(0,1fr)] sm:items-center">
                        <dt class="text-sm text-gray-500 dark:text-gray-400">Paket</dt>
                        <dd class="text-sm font-semibold text-gray-950 sm:text-end dark:text-white">{{ $phaseLabel }}</dd>
                    </div>
                    <div class="grid gap-1 py-4 sm:grid-cols-[minmax(9rem,0.7fr)_minmax(0,1fr)] sm:items-center">
                        <dt class="text-sm text-gray-500 dark:text-gray-400">Periode tagihan</dt>
                        <dd class="text-sm font-semibold text-gray-950 sm:text-end dark:text-white">
                            {{ $formatDate($invoice->billing_period_starts_at) }} - {{ $formatDate($invoice->billing_period_ends_at) }}
                        </dd>
                    </div>
                    <div class="grid gap-1 py-4 sm:grid-cols-[minmax(9rem,0.7fr)_minmax(0,1fr)] sm:items-center">
                        <dt class="text-sm text-gray-500 dark:text-gray-400">Tanggal terbit</dt>
                        <dd class="text-sm font-semibold text-gray-950 sm:text-end dark:text-white">{{ $formatDate($invoice->issued_at) }}</dd>
                    </div>
                    <div class="grid gap-1 py-4 sm:grid-cols-[minmax(9rem,0.7fr)_minmax(0,1fr)] sm:items-center">
                        <dt class="text-sm text-gray-500 dark:text-gray-400">Jatuh tempo</dt>
                        <dd class="text-sm font-semibold text-gray-950 sm:text-end dark:text-white">{{ $formatDate($invoice->due_at) }}</dd>
                    </div>
                    @if ($invoice->paid_at)
                        <div class="grid gap-1 py-4 sm:grid-cols-[minmax(9rem,0.7fr)_minmax(0,1fr)] sm:items-center">
                            <dt class="text-sm text-gray-500 dark:text-gray-400">Tanggal dibayar</dt>
                            <dd class="text-sm font-semibold text-gray-950 sm:text-end dark:text-white">{{ $formatDateTime($invoice->paid_at) }}</dd>
                        </div>
                    @endif
                </dl>
            </section>

            <div class="grid content-start gap-5">
                <section class="rounded-2xl border border-gray-200 bg-white shadow-sm dark:border-white/10 dark:bg-gray-900">
                    <header class="flex items-center gap-3 border-b border-gray-200 px-5 py-4 dark:border-white/10">
                        <x-filament::icon icon="heroicon-o-calculator" class="h-5 w-5 text-gray-500 dark:text-gray-400" />
                        <h2 class="text-base font-semibold text-gray-950 dark:text-white">Rincian jumlah</h2>
                    </header>

                    <dl class="space-y-3 p-5">
                        <div class="flex items-center justify-between gap-4 text-sm">
                            <dt class="text-gray-500 dark:text-gray-400">Subtotal</dt>
                            <dd class="font-medium text-gray-950 dark:text-white">{{ $money(data_get($amountBreakdown, 'subtotal_amount')) }}</dd>
                        </div>
                        <div class="flex items-center justify-between gap-4 text-sm">
                            <dt class="text-gray-500 dark:text-gray-400">Diskon</dt>
                            <dd class="font-medium text-gray-950 dark:text-white">{{ $money(data_get($amountBreakdown, 'discount_amount')) }}</dd>
                        </div>
                        <div class="flex items-center justify-between gap-4 border-t border-gray-200 pt-4 dark:border-white/10">
                            <dt class="font-semibold text-gray-950 dark:text-white">Total</dt>
                            <dd class="text-lg font-semibold text-gray-950 dark:text-white">{{ $money(data_get($amountBreakdown, 'total_amount')) }}</dd>
                        </div>
                    </dl>
                </section>

                <section class="rounded-2xl border border-gray-200 bg-white shadow-sm dark:border-white/10 dark:bg-gray-900">
                    <header class="flex items-center gap-3 border-b border-gray-200 px-5 py-4 dark:border-white/10">
                        <x-filament::icon icon="heroicon-o-lock-closed" class="h-5 w-5 text-gray-500 dark:text-gray-400" />
                        <h2 class="text-base font-semibold text-gray-950 dark:text-white">Status pembayaran</h2>
                    </header>

                    <div class="p-5">
                        <div class="flex items-start gap-3">
                            <span @class([
                                'mt-0.5 flex h-8 w-8 shrink-0 items-center justify-center rounded-full',
                                'bg-emerald-50 text-emerald-700 dark:bg-emerald-500/10 dark:text-emerald-300' => $isPaid,
                                'bg-amber-50 text-amber-700 dark:bg-amber-500/10 dark:text-amber-300' => $isPayable && ! $isPaid,
                                'bg-gray-100 text-gray-600 dark:bg-white/10 dark:text-gray-300' => ! $isPayable && ! $isPaid,
                            ])>
                                <x-filament::icon :icon="$isPaid ? 'heroicon-o-check' : 'heroicon-o-clock'" class="h-4 w-4" />
                            </span>
                            <div>
                                <p class="text-sm font-semibold text-gray-950 dark:text-white">{{ $statusLabel }}</p>
                                <p class="mt-1 text-sm leading-6 text-gray-500 dark:text-gray-400">
                                    @if ($isPaid)
                                        Pembayaran telah diterima dan invoice ini selesai.
                                    @elseif ($isPayable && $invoice->payment_link_url)
                                        Tautan pembayaran siap digunakan.
                                    @elseif ($isPayable)
                                        Tautan pembayaran akan dibuat saat Anda melanjutkan.
                                    @else
                                        Invoice ini tidak lagi memerlukan pembayaran.
                                    @endif
                                </p>
                            </div>
                        </div>

                    </div>
                </section>
            </div>
        </div>
    </div>
</x-filament-panels::page>

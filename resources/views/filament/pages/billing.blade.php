@php
    $money = static fn (int|string|null $value): string => 'IDR '.number_format((int) $value);
    $formatDate = static fn (mixed $value, string $fallback = '-'): string => $value instanceof \Illuminate\Support\Carbon
        ? $value->format('d M Y')
        : $fallback;
    $formatRange = static fn (mixed $start, mixed $end, string $fallback = '-'): string => $start instanceof \Illuminate\Support\Carbon
        ? $formatDate($start).($end instanceof \Illuminate\Support\Carbon ? ' - '.$formatDate($end) : ' - ...')
        : $fallback;
    $durationLabel = static function (mixed $start, mixed $end, string $fallback): string {
        if ($start instanceof \Illuminate\Support\Carbon && $end instanceof \Illuminate\Support\Carbon) {
            return max(1, (int) round($start->diffInDays($end))).' hari';
        }

        return $fallback;
    };
    $statusLabel = static fn (?string $status): string => match ((string) $status) {
        \App\Models\SubscriptionInvoice::STATUS_PAID => 'Dibayar',
        \App\Models\SubscriptionInvoice::STATUS_PAST_DUE => 'Tertunggak',
        \App\Models\SubscriptionInvoice::STATUS_VOIDED => 'Dibatalkan',
        \App\Models\SubscriptionInvoice::STATUS_EXPIRED => 'Kedaluwarsa',
        default => 'Belum dibayar',
    };
    $statusTone = static fn (?string $status): string => match ((string) $status) {
        \App\Models\SubscriptionInvoice::STATUS_PAID => 'success',
        \App\Models\SubscriptionInvoice::STATUS_PAST_DUE, \App\Models\SubscriptionInvoice::STATUS_EXPIRED => 'danger',
        default => 'neutral',
    };

    $subscription = data_get($summary, 'subscription');
    $phase = data_get($summary, 'phase', []);
    $status = data_get($summary, 'status', []);
    $outstandingInvoice = data_get($summary, 'outstandingInvoice');
    $recentInvoices = collect(data_get($summary, 'recentInvoices', []));
    $prepayOptions = collect(data_get($summary, 'prepayOptions', []));

    $phaseKey = (string) data_get($phase, 'key', $subscription?->current_phase ?? 'trial');
    $statusKey = (string) data_get($status, 'key', $subscription?->status ?? 'active');
    $activePlan = data_get($phase, 'label', $subscription?->labelForPhase() ?? 'Trial');
    $validUntil = $subscription?->current_period_ends_at
        ?? $subscription?->prepaid_through_period_end
        ?? $subscription?->trial_ends_at
        ?? data_get($summary, 'next_invoice_at');
    $invoiceAmount = $outstandingInvoice ? $money($outstandingInvoice->total_amount) : 'IDR 0';
    $invoiceTitle = $outstandingInvoice ? 'Invoice tertunggak' : 'Tidak ada invoice tertunggak';
    $billingStatusLabel = match ($statusKey) {
        'blocked', 'suspended' => 'Disuspensi',
        'past_due' => 'Past due',
        'due_soon' => 'Perlu dibayar',
        'override_active' => 'Override aktif',
        default => 'Aktif',
    };
    $invoiceHeroStatusLabel = $outstandingInvoice
        ? match ((string) $outstandingInvoice->status) {
            \App\Models\SubscriptionInvoice::STATUS_PAST_DUE => 'Past due',
            \App\Models\SubscriptionInvoice::STATUS_PAID => 'Paid',
            \App\Models\SubscriptionInvoice::STATUS_VOIDED => 'Voided',
            \App\Models\SubscriptionInvoice::STATUS_EXPIRED => 'Expired',
            default => 'Unpaid',
        }
        : 'Aman';
    $invoiceActionUrl = $outstandingInvoice
        ? url('/admin/billing/invoices/'.$outstandingInvoice->id)
        : url('/admin/billing/invoices');

    $phaseOrder = [
        \App\Models\StoreSubscription::PHASE_TRIAL => 1,
        \App\Models\StoreSubscription::PHASE_INTRO => 2,
        \App\Models\StoreSubscription::PHASE_STANDARD => 3,
    ];
    $activeStep = $phaseOrder[$phaseKey] ?? 1;
    $timelineSteps = [
        [
            'number' => 1,
            'key' => \App\Models\StoreSubscription::PHASE_TRIAL,
            'title' => 'Trial',
            'start' => $subscription?->started_at,
            'end' => $subscription?->trial_ends_at,
            'active_copy' => 'Paket saat ini',
            'future_copy' => 'Masa percobaan',
            'duration' => $durationLabel($subscription?->started_at, $subscription?->trial_ends_at, 'Trial'),
        ],
        [
            'number' => 2,
            'key' => \App\Models\StoreSubscription::PHASE_INTRO,
            'title' => 'Intro',
            'start' => $subscription?->trial_ends_at,
            'end' => $subscription?->intro_ends_at,
            'active_copy' => 'Paket saat ini',
            'future_copy' => 'Akan dimulai setelah Trial berakhir',
            'duration' => $durationLabel($subscription?->trial_ends_at, $subscription?->intro_ends_at, 'Intro pricing'),
        ],
        [
            'number' => 3,
            'key' => \App\Models\StoreSubscription::PHASE_STANDARD,
            'title' => 'Standard',
            'start' => $subscription?->intro_ends_at,
            'end' => null,
            'active_copy' => 'Paket saat ini',
            'future_copy' => 'Akan dimulai setelah Intro berakhir',
            'duration' => 'Berlangganan',
        ],
    ];
@endphp

<x-filament-panels::page>
    <div class="space-y-6">
        <section class="overflow-hidden rounded-2xl border border-gray-200 bg-white shadow-sm dark:border-white/10 dark:bg-gray-900">
            <div class="grid gap-0 xl:grid-cols-[minmax(0,1fr)_minmax(0,1.05fr)_20rem]">
                <div class="flex items-center gap-4 p-5 lg:p-6">
                    <span class="flex h-14 w-14 shrink-0 items-center justify-center rounded-full bg-emerald-50 text-emerald-700 ring-1 ring-emerald-100 sm:h-16 sm:w-16 dark:bg-emerald-500/10 dark:text-emerald-300 dark:ring-emerald-500/20">
                        <x-filament::icon icon="heroicon-o-shield-check" class="h-7 w-7 sm:h-8 sm:w-8" />
                    </span>
                    <div class="min-w-0">
                        <p class="text-[0.68rem] font-semibold uppercase tracking-wide text-gray-500 dark:text-gray-400">PAKET AKTIF</p>
                        <div class="mt-1.5 flex flex-wrap items-center gap-2.5">
                            <h2 class="text-xl font-semibold tracking-tight text-gray-950 dark:text-white">{{ $activePlan }}</h2>
                            <span class="inline-flex items-center rounded-md bg-emerald-50 px-2.5 py-1 text-xs font-semibold text-emerald-700 ring-1 ring-emerald-100 dark:bg-emerald-500/10 dark:text-emerald-300 dark:ring-emerald-500/20">
                                Aktif
                            </span>
                        </div>
                        <p class="mt-2 text-sm text-gray-500 dark:text-gray-400">Berlaku hingga {{ $formatDate($validUntil, 'Belum dijadwalkan') }}</p>
                    </div>
                </div>

                <div class="flex items-center gap-4 border-t border-gray-200 p-5 lg:p-6 xl:border-s xl:border-t-0 dark:border-white/10">
                    <span class="flex h-14 w-14 shrink-0 items-center justify-center rounded-full bg-red-50 text-red-600 ring-1 ring-red-100 sm:h-16 sm:w-16 dark:bg-red-500/10 dark:text-red-300 dark:ring-red-500/20">
                        <x-filament::icon icon="heroicon-o-exclamation-circle" class="h-7 w-7 sm:h-8 sm:w-8" />
                    </span>
                    <div class="min-w-0">
                        <p class="text-[0.68rem] font-semibold uppercase tracking-wide text-gray-500 dark:text-gray-400">PEMBAYARAN TERTUNDA</p>
                        <h3 class="mt-1.5 text-base font-semibold text-gray-950 dark:text-white">{{ $invoiceTitle }}</h3>
                        <p class="mt-1 text-2xl font-semibold tracking-tight text-red-600 dark:text-red-300">{{ $invoiceAmount }}</p>
                        <div class="mt-2 flex flex-wrap gap-2">
                            @if ($outstandingInvoice)
                                <span class="inline-flex items-center rounded-md bg-red-50 px-2.5 py-1 text-xs font-semibold text-red-700 ring-1 ring-red-100 dark:bg-red-500/10 dark:text-red-300 dark:ring-red-500/20">
                                    {{ $billingStatusLabel }}
                                </span>
                                <span class="inline-flex items-center rounded-md bg-red-50 px-2.5 py-1 text-xs font-semibold text-red-700 ring-1 ring-red-100 dark:bg-red-500/10 dark:text-red-300 dark:ring-red-500/20">
                                    {{ $invoiceHeroStatusLabel }}
                                </span>
                            @else
                                <span class="inline-flex items-center rounded-md bg-emerald-50 px-2.5 py-1 text-xs font-semibold text-emerald-700 ring-1 ring-emerald-100 dark:bg-emerald-500/10 dark:text-emerald-300 dark:ring-emerald-500/20">
                                    Aman
                                </span>
                            @endif
                        </div>
                        <p class="mt-2 text-sm text-gray-500 dark:text-gray-400">Jatuh tempo {{ $formatDate($outstandingInvoice?->due_at, 'Belum ada tagihan') }}</p>
                    </div>
                </div>

                <div class="flex flex-col justify-center gap-2.5 border-t border-gray-200 p-5 lg:p-6 xl:border-s xl:border-t-0 dark:border-white/10">
                    @if ($outstandingInvoice && $outstandingInvoice->isPayable())
                        <form method="POST" action="{{ route('admin.billing.invoices.pay', ['invoice' => $outstandingInvoice->id]) }}">
                            @csrf
                            <x-filament::button type="submit" size="sm" icon="heroicon-o-credit-card" class="w-full justify-center">
                                Bayar invoice
                            </x-filament::button>
                        </form>
                    @else
                        <x-filament::button tag="a" href="{{ url('/admin/billing/invoices') }}" size="sm" icon="heroicon-o-credit-card" class="w-full justify-center">
                            Bayar invoice
                        </x-filament::button>
                    @endif

                    <x-filament::button tag="a" href="{{ $invoiceActionUrl }}" size="sm" color="gray" outlined icon="heroicon-o-document-text" class="w-full justify-center">
                        Lihat invoice
                    </x-filament::button>

                    <x-filament::button type="button" wire:click="refreshBillingStatus" size="sm" color="gray" outlined icon="heroicon-o-arrow-path" class="w-full justify-center">
                        Refresh status
                    </x-filament::button>
                </div>
            </div>
        </section>

        <div class="grid gap-6 xl:grid-cols-[minmax(0,1fr)_minmax(22rem,32rem)]">
            <section class="rounded-3xl border border-gray-200 bg-white p-5 shadow-sm sm:p-6 dark:border-white/10 dark:bg-gray-900">
                <div>
                    <h2 class="text-lg font-semibold tracking-tight text-gray-950 dark:text-white">Riwayat paket</h2>
                    <div class="mt-5 space-y-1">
                        @foreach ($timelineSteps as $step)
                            @php
                                $isActive = $phaseKey === $step['key'];
                                $isCompleted = $activeStep > $step['number'];
                                $stepStatus = $isActive ? 'Aktif' : ($isCompleted ? 'Selesai' : 'Mendatang');
                            @endphp

                            <article @class([
                                'relative grid gap-4 rounded-2xl px-3 py-4 sm:grid-cols-[2rem_minmax(0,1fr)_auto]',
                                'bg-emerald-50/50 ring-1 ring-emerald-100 dark:bg-emerald-500/10 dark:ring-emerald-500/20' => $isActive,
                            ])>
                                @if (! $loop->last)
                                    <span class="absolute left-[1.48rem] top-11 hidden h-[calc(100%-1.6rem)] w-px bg-gray-200 sm:block dark:bg-white/10"></span>
                                @endif

                                <span @class([
                                    'relative z-10 flex h-7 w-7 items-center justify-center rounded-full border text-xs font-semibold',
                                    'border-emerald-200 bg-emerald-100 text-emerald-700 dark:border-emerald-500/30 dark:bg-emerald-500/15 dark:text-emerald-300' => $isActive || $isCompleted,
                                    'border-gray-200 bg-white text-gray-500 dark:border-white/10 dark:bg-white/5 dark:text-gray-300' => ! $isActive && ! $isCompleted,
                                ])>
                                    @if ($isCompleted)
                                        <x-filament::icon icon="heroicon-m-check" class="h-4 w-4" />
                                    @else
                                        {{ $step['number'] }}
                                    @endif
                                </span>

                                <div class="min-w-0">
                                    <div class="flex flex-wrap items-center gap-2">
                                        <p class="font-semibold text-gray-950 dark:text-white">{{ $step['title'] }}</p>
                                        <span @class([
                                            'inline-flex items-center rounded-md px-2 py-0.5 text-xs font-semibold ring-1',
                                            'bg-emerald-50 text-emerald-700 ring-emerald-100 dark:bg-emerald-500/10 dark:text-emerald-300 dark:ring-emerald-500/20' => $isActive || $isCompleted,
                                            'bg-gray-50 text-gray-600 ring-gray-200 dark:bg-white/5 dark:text-gray-300 dark:ring-white/10' => ! $isActive && ! $isCompleted,
                                        ])>
                                            {{ $stepStatus }}
                                        </span>
                                    </div>
                                    <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">{{ $isActive ? $step['active_copy'] : ($isCompleted ? $step['duration'] : $step['future_copy']) }}</p>
                                </div>

                                <div class="text-left sm:text-right">
                                    <p class="text-sm font-medium text-gray-600 dark:text-gray-300">{{ $formatRange($step['start'], $step['end']) }}</p>
                                    <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">{{ $step['duration'] }}</p>
                                </div>
                            </article>
                        @endforeach
                    </div>
                </div>

                <div class="mt-8 border-t border-gray-200 pt-6 dark:border-white/10">
                    <h2 class="text-lg font-semibold tracking-tight text-gray-950 dark:text-white">Riwayat invoice</h2>

                    @if ($recentInvoices->isNotEmpty())
                        <div class="mt-4 overflow-x-auto">
                            <table class="w-full min-w-[740px] text-sm">
                                <thead class="border-b border-gray-200 text-left text-xs font-medium text-gray-500 dark:border-white/10 dark:text-gray-400">
                                    <tr>
                                        @foreach (['Invoice ID', 'Tanggal', 'Periode', 'Jumlah', 'Status'] as $heading)
                                            <th class="py-3 pe-4 font-medium">{{ $heading }}</th>
                                        @endforeach
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-gray-200 dark:divide-white/10">
                                    @foreach ($recentInvoices as $invoice)
                                        @php
                                            $tone = $statusTone($invoice->status);
                                        @endphp
                                        <tr>
                                            <td class="py-3 pe-4 font-medium text-gray-950 dark:text-white">{{ $invoice->invoice_number }}</td>
                                            <td class="py-3 pe-4 text-gray-600 dark:text-gray-300">{{ $formatDate($invoice->issued_at) }}</td>
                                            <td class="py-3 pe-4 text-gray-600 dark:text-gray-300">{{ $formatRange($invoice->billing_period_starts_at, $invoice->billing_period_ends_at) }}</td>
                                            <td class="py-3 pe-4 font-medium text-gray-950 dark:text-white">{{ $money($invoice->total_amount) }}</td>
                                            <td class="py-3 pe-4">
                                                <span @class([
                                                    'inline-flex items-center rounded-md px-2.5 py-1 text-xs font-semibold ring-1',
                                                    'bg-emerald-50 text-emerald-700 ring-emerald-100 dark:bg-emerald-500/10 dark:text-emerald-300 dark:ring-emerald-500/20' => $tone === 'success',
                                                    'bg-red-50 text-red-700 ring-red-100 dark:bg-red-500/10 dark:text-red-300 dark:ring-red-500/20' => $tone === 'danger',
                                                    'bg-gray-50 text-gray-600 ring-gray-200 dark:bg-white/5 dark:text-gray-300 dark:ring-white/10' => $tone === 'neutral',
                                                ])>
                                                    {{ $statusLabel($invoice->status) }}
                                                </span>
                                            </td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>

                        <a href="{{ url('/admin/billing/invoices') }}" class="mt-4 inline-flex items-center gap-2 text-sm font-semibold text-gray-700 transition hover:text-primary-600 dark:text-gray-300 dark:hover:text-primary-300">
                            <span>Lihat semua invoice</span>
                            <x-filament::icon icon="heroicon-m-chevron-right" class="h-4 w-4" />
                        </a>
                    @else
                        <div class="mt-4 rounded-2xl border border-dashed border-gray-300 bg-gray-50 p-6 text-center dark:border-white/10 dark:bg-white/5">
                            <p class="font-semibold text-gray-950 dark:text-white">Belum ada invoice</p>
                            <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">Invoice langganan akan muncul di sini.</p>
                        </div>
                    @endif
                </div>
            </section>

            <section class="rounded-3xl border border-gray-200 bg-white p-5 shadow-sm sm:p-6 dark:border-white/10 dark:bg-gray-900">
                <h2 class="text-lg font-semibold tracking-tight text-gray-950 dark:text-white">Prepay options</h2>
                <p class="mt-2 text-sm text-gray-500 dark:text-gray-400">Bayar lebih awal untuk tetap hemat.</p>

                @if ($prepayOptions->isNotEmpty())
                    <div class="mt-5 space-y-3">
                        @foreach ($prepayOptions as $option)
                            @php
                                $isFeatured = (int) $option['months'] === 6;
                                $monthlyAmount = (int) $option['months'] > 0 ? intdiv((int) $option['net_amount'], (int) $option['months']) : 0;
                                $discountPercentage = (float) $option['discount_percentage'];
                                $discountText = $discountPercentage > 0
                                    ? 'Hemat '.rtrim(rtrim(number_format($discountPercentage, 2, '.', ''), '0'), '.').'%'
                                    : 'Tanpa diskon';
                            @endphp

                            <a href="{{ url('/admin/billing/prepay?months='.$option['months']) }}" @class([
                                'group flex items-center gap-4 rounded-2xl border p-4 transition',
                                'border-emerald-200 bg-emerald-50/40 shadow-sm hover:border-emerald-300 dark:border-emerald-500/30 dark:bg-emerald-500/10' => $isFeatured,
                                'border-gray-200 bg-white hover:border-gray-300 hover:bg-gray-50/70 dark:border-white/10 dark:bg-gray-950 dark:hover:border-white/20 dark:hover:bg-white/5' => ! $isFeatured,
                            ])>
                                <span @class([
                                    'flex h-11 w-11 shrink-0 items-center justify-center rounded-full ring-1',
                                    'bg-emerald-100 text-emerald-700 ring-emerald-200 dark:bg-emerald-500/15 dark:text-emerald-300 dark:ring-emerald-500/20' => $isFeatured,
                                    'bg-gray-50 text-gray-600 ring-gray-200 dark:bg-white/5 dark:text-gray-300 dark:ring-white/10' => ! $isFeatured,
                                ])>
                                    <x-filament::icon icon="heroicon-o-calendar-days" class="h-5 w-5" />
                                </span>
                                <span class="min-w-0 flex-1">
                                    <span class="flex flex-wrap items-center gap-2">
                                        <span class="font-semibold text-gray-950 dark:text-white">{{ $option['months'] }} bulan</span>
                                        @if ($isFeatured)
                                            <span class="inline-flex items-center rounded-md bg-emerald-100 px-2 py-0.5 text-xs font-semibold text-emerald-700 ring-1 ring-emerald-200 dark:bg-emerald-500/15 dark:text-emerald-300 dark:ring-emerald-500/20">Populer</span>
                                        @endif
                                    </span>
                                    <span class="mt-1 block text-sm text-gray-500 dark:text-gray-400">{{ $discountText }}</span>
                                </span>
                                <span class="text-right">
                                    <span class="block font-semibold text-gray-950 dark:text-white">{{ $money($option['net_amount']) }}</span>
                                    <span class="mt-1 block text-xs text-gray-500 dark:text-gray-400">{{ $money($monthlyAmount) }} / bulan</span>
                                </span>
                                <x-filament::icon icon="heroicon-m-chevron-right" class="h-4 w-4 shrink-0 text-gray-400 transition group-hover:text-gray-600 dark:text-gray-500 dark:group-hover:text-gray-300" />
                            </a>
                        @endforeach
                    </div>

                    <p class="mt-6 flex items-center justify-center gap-2 text-sm text-gray-500 dark:text-gray-400">
                        <x-filament::icon icon="heroicon-o-shield-check" class="h-5 w-5" />
                        <span>Pembayaran aman &amp; terenkripsi</span>
                    </p>
                @else
                    <div class="mt-5 rounded-2xl border border-dashed border-gray-300 bg-gray-50 p-6 text-center dark:border-white/10 dark:bg-white/5">
                        <p class="font-semibold text-gray-950 dark:text-white">Prepay belum tersedia</p>
                        <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">Paket prepay akan muncul saat diaktifkan.</p>
                    </div>
                @endif
            </section>
        </div>

        <section class="rounded-3xl border border-gray-200 bg-white p-5 shadow-sm sm:p-6 dark:border-white/10 dark:bg-gray-900">
            <div class="grid gap-6 lg:grid-cols-[minmax(0,1fr)_18rem]">
                <div>
                    <h2 class="text-lg font-semibold tracking-tight text-gray-950 dark:text-white">Langkah berikutnya</h2>
                    <div class="mt-5 grid gap-4 md:grid-cols-3">
                        @foreach ([
                            ['title' => 'Bayar invoice tertunggak', 'copy' => 'Selesaikan pembayaran untuk aktifkan layanan.'],
                            ['title' => 'Perbarui metode pembayaran', 'copy' => 'Pastikan metode pembayaran Anda aktif.'],
                            ['title' => 'Pantau pemakaian & tagihan', 'copy' => 'Cek pemakaian dan riwayat tagihan secara berkala.'],
                        ] as $step)
                            <article class="relative flex gap-3">
                                @if (! $loop->last)
                                    <x-filament::icon icon="heroicon-m-arrow-long-right" class="absolute right-3 top-2.5 hidden h-5 w-5 text-gray-300 md:block dark:text-gray-600" />
                                @endif

                                <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-full bg-emerald-50 text-sm font-semibold text-emerald-700 ring-1 ring-emerald-100 dark:bg-emerald-500/10 dark:text-emerald-300 dark:ring-emerald-500/20">
                                    {{ $loop->iteration }}
                                </span>
                                <div>
                                    <p class="text-sm font-semibold text-gray-950 dark:text-white">{{ $step['title'] }}</p>
                                    <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">{{ $step['copy'] }}</p>
                                </div>
                            </article>
                        @endforeach
                    </div>
                </div>

                <div class="border-t border-gray-200 pt-6 lg:border-s lg:border-t-0 lg:ps-6 lg:pt-0 dark:border-white/10">
                    <h2 class="text-base font-semibold text-gray-950 dark:text-white">Butuh bantuan?</h2>
                    <p class="mt-2 text-sm text-gray-500 dark:text-gray-400">Tim support kami siap membantu Anda.</p>
                    <x-filament::button tag="a" href="mailto:merchant-support@shopindy.test" color="gray" outlined icon="heroicon-o-lifebuoy" class="mt-4 justify-center">
                        Hubungi support
                    </x-filament::button>
                </div>
            </div>
        </section>
    </div>
</x-filament-panels::page>

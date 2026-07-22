@php
    $money = static fn (int|string|null $value): string => 'IDR '.number_format((int) $value);
@endphp

<x-filament-panels::page>
    <div class="space-y-6">
        <x-filament::section heading="Filters and search" description="Review invoice history by invoice number, status, or date.">
            <form method="GET" action="{{ url('/admin/billing/invoices') }}" class="grid gap-4 lg:grid-cols-2 xl:grid-cols-4">
                <div class="space-y-2">
                    <label for="billing_invoice_search" class="text-sm font-medium text-gray-700 dark:text-gray-300">Invoice number</label>
                    <x-filament::input.wrapper>
                        <x-filament::input id="billing_invoice_search" type="text" name="search" value="{{ $filters['search'] }}" placeholder="Search invoice number" />
                    </x-filament::input.wrapper>
                </div>

                <div class="space-y-2">
                    <label for="billing_invoice_status" class="text-sm font-medium text-gray-700 dark:text-gray-300">Status</label>
                    <x-filament::input.wrapper>
                        <x-filament::input.select id="billing_invoice_status" name="status">
                            @foreach ($statusOptions as $value => $label)
                                <option value="{{ $value }}" @selected($filters['status'] === $value)>{{ $label }}</option>
                            @endforeach
                        </x-filament::input.select>
                    </x-filament::input.wrapper>
                </div>

                <div class="space-y-2">
                    <label for="billing_invoice_date_from" class="text-sm font-medium text-gray-700 dark:text-gray-300">Date from</label>
                    <x-filament::input.wrapper>
                        <x-filament::input id="billing_invoice_date_from" type="date" name="date_from" value="{{ $filters['date_from'] }}" />
                    </x-filament::input.wrapper>
                </div>

                <div class="space-y-2">
                    <label for="billing_invoice_date_to" class="text-sm font-medium text-gray-700 dark:text-gray-300">Date to</label>
                    <x-filament::input.wrapper>
                        <x-filament::input id="billing_invoice_date_to" type="date" name="date_to" value="{{ $filters['date_to'] }}" />
                    </x-filament::input.wrapper>
                </div>

                <div class="flex items-end gap-2 lg:col-span-2 xl:col-span-4">
                    <x-filament::button type="submit">Apply filters</x-filament::button>
                    @if (collect($filters)->filter()->isNotEmpty())
                        <x-filament::button tag="a" href="{{ url('/admin/billing/invoices') }}" color="gray" outlined>Clear</x-filament::button>
                    @endif
                </div>
            </form>
        </x-filament::section>

        <x-filament::section heading="Invoices table" description="Review recurring and prepay subscription invoices without mixing them into order finance.">
            @if ($invoices !== null && $invoices->count() > 0)
                <div class="overflow-x-auto rounded-2xl border border-gray-200 bg-white shadow-sm dark:border-white/10 dark:bg-white/5">
                    <table class="min-w-[1120px] w-full divide-y divide-gray-200 text-sm dark:divide-white/10">
                        <thead class="bg-gray-50 text-left text-xs font-medium uppercase tracking-[0.16em] text-gray-500 dark:bg-white/5 dark:text-gray-400">
                            <tr>
                                @foreach (['Invoice', 'Billing period', 'Phase', 'Amount', 'Status', 'Issued', 'Due', 'Paid', 'Action'] as $heading)
                                    <th class="px-4 py-3 font-medium whitespace-nowrap">{{ $heading }}</th>
                                @endforeach
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-200 dark:divide-white/10">
                            @foreach ($invoices as $invoice)
                                <tr>
                                    <td class="px-4 py-3 align-top">
                                        <div class="grid gap-1">
                                            <span class="font-semibold text-gray-950 dark:text-white">{{ $invoice->invoice_number }}</span>
                                            <span class="text-xs uppercase tracking-[0.14em] text-gray-500 dark:text-gray-400">{{ ucfirst($invoice->invoice_kind) }}</span>
                                        </div>
                                    </td>
                                    <td class="px-4 py-3 align-top text-gray-600 dark:text-gray-300">{{ $invoice->billing_period_starts_at?->format('d M Y') ?? '—' }} to {{ $invoice->billing_period_ends_at?->format('d M Y') ?? '—' }}</td>
                                    <td class="px-4 py-3 align-top text-gray-950 dark:text-white">{{ ucfirst($invoice->phase_snapshot) }}</td>
                                    <td class="px-4 py-3 align-top text-gray-950 dark:text-white">{{ $money($invoice->total_amount) }}</td>
                                    <td class="px-4 py-3 align-top"><x-filament::badge :color="$invoice->statusColor()">{{ $invoice->statusLabel() }}</x-filament::badge></td>
                                    <td class="px-4 py-3 align-top text-gray-600 dark:text-gray-300">{{ $invoice->issued_at?->format('d M Y') ?? '—' }}</td>
                                    <td class="px-4 py-3 align-top text-gray-600 dark:text-gray-300">{{ $invoice->due_at?->format('d M Y') ?? '—' }}</td>
                                    <td class="px-4 py-3 align-top text-gray-600 dark:text-gray-300">{{ $invoice->paid_at?->format('d M Y') ?? '—' }}</td>
                                    <td class="px-4 py-3 align-top whitespace-nowrap">
                                        <div class="flex flex-wrap gap-2">
                                            <x-filament::button tag="a" href="{{ url('/admin/billing/invoices/'.$invoice->id) }}" color="gray" outlined size="sm">View invoice</x-filament::button>
                                            @if ($invoice->isPayable())
                                                <form method="POST" action="{{ route('admin.billing.invoices.pay', ['invoice' => $invoice->id]) }}">
                                                    @csrf
                                                    <x-filament::button type="submit" size="sm">Pay invoice</x-filament::button>
                                                </form>
                                            @endif
                                        </div>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                <div>{{ $invoices->links() }}</div>
            @else
                <div class="rounded-xl border border-dashed border-gray-300 bg-white/70 p-8 text-center dark:border-white/10 dark:bg-white/5">
                    <p class="text-base font-semibold text-gray-950 dark:text-white">No subscription invoices yet</p>
                    <p class="mt-2 text-sm text-gray-600 dark:text-gray-300">Invoices will appear here once the store enters a billable subscription period or starts a prepay purchase.</p>
                </div>
            @endif
        </x-filament::section>
    </div>
</x-filament-panels::page>

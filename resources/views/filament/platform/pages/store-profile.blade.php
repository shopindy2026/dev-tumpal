@php($money = fn ($value) => 'IDR '.number_format((int) $value))
@php($percent = fn ($value) => $value === null ? 'Awaiting commission data' : number_format((float) $value, 2, '.', '').'%')

<x-filament-panels::page>
    <div class="space-y-6">
        <x-filament::section heading="Store identity summary">
            <div class="grid gap-4 md:grid-cols-2 xl:grid-cols-3">
                @foreach ([
                    'Store name' => $identity['name'],
                    'Handle' => '@'.$identity['handle'],
                    'Store status' => $identity['status'],
                    'Storefront mode' => $identity['storefront_mode'],
                    'Created date' => optional($identity['created_at'])->format('Y-m-d H:i'),
                    'Primary domain' => $identity['primary_domain'] ?: 'No primary domain',
                    'Provider identity domain' => $identity['identity_domain'] ?: 'No identity domain',
                    'Owner / primary contact' => $identity['owner_contact'],
                ] as $label => $value)
                    <article class="rounded-xl border border-gray-200 bg-white p-4 dark:border-white/10 dark:bg-white/5">
                        <p class="text-xs uppercase tracking-[0.14em] text-gray-500 dark:text-gray-400">{{ $label }}</p>
                        <p class="mt-2 text-sm font-semibold text-gray-950 dark:text-white">{{ $value }}</p>
                    </article>
                @endforeach
            </div>
        </x-filament::section>

        <x-filament::section heading="Operational status summary">
            <div class="grid gap-4 md:grid-cols-2 xl:grid-cols-5">
                @foreach ([
                    'Storefront status' => $operationalStatus['storefront'],
                    'Payments status' => $operationalStatus['payments'],
                    'Billing state' => $operationalStatus['billing'],
                    'Shipping readiness' => $operationalStatus['shipping'],
                    'Notifications summary' => $operationalStatus['notifications'],
                ] as $label => $value)
                    <article class="rounded-xl border border-gray-200 bg-white p-4 dark:border-white/10 dark:bg-white/5">
                        <p class="text-xs uppercase tracking-[0.14em] text-gray-500 dark:text-gray-400">{{ $label }}</p>
                        <p class="mt-2 text-sm font-semibold text-gray-950 dark:text-white">{{ $value }}</p>
                    </article>
                @endforeach
            </div>
        </x-filament::section>

        <x-filament::section heading="Domains">
            <div class="overflow-x-auto rounded-xl border border-gray-200 bg-white dark:border-white/10 dark:bg-white/5">
                <table class="min-w-full divide-y divide-gray-200 text-sm dark:divide-white/10">
                    <thead class="bg-gray-50 dark:bg-white/5">
                        <tr>
                            @foreach (['Hostname', 'Type', 'Status', 'Primary / alias', 'Last updated'] as $heading)
                                <th class="px-4 py-3 text-left font-medium text-gray-600 dark:text-gray-300">{{ $heading }}</th>
                            @endforeach
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-200 dark:divide-white/10">
                        @foreach ($domains as $domain)
                            <tr>
                                <td class="px-4 py-3 font-medium text-gray-950 dark:text-white">{{ $domain->hostname }}</td>
                                <td class="px-4 py-3 text-gray-600 dark:text-gray-300">{{ ucfirst($domain->type) }}</td>
                                <td class="px-4 py-3 text-gray-600 dark:text-gray-300">{{ ucfirst($domain->status) }}</td>
                                <td class="px-4 py-3 text-gray-600 dark:text-gray-300">{{ $domain->is_primary ? 'Primary' : 'Alias' }}</td>
                                <td class="px-4 py-3 text-gray-600 dark:text-gray-300">{{ $domain->updated_at?->format('Y-m-d H:i') }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </x-filament::section>

        <div class="grid gap-6 xl:grid-cols-2">
            <x-filament::section heading="Payments">
                <div class="space-y-3 text-sm text-gray-600 dark:text-gray-300">
                    <p><span class="font-semibold text-gray-950 dark:text-white">Provider:</span> {{ $payments['provider'] }}</p>
                    <p><span class="font-semibold text-gray-950 dark:text-white">Sub-account type:</span> {{ $payments['subaccount_type'] ?: 'Owned' }}</p>
                    <p><span class="font-semibold text-gray-950 dark:text-white">Payments status:</span> {{ $payments['status'] }}</p>
                    <p><span class="font-semibold text-gray-950 dark:text-white">Platform review status:</span> {{ $payments['platform_review_status'] ?: 'Draft' }}</p>
                    <p><span class="font-semibold text-gray-950 dark:text-white">Provider account ID:</span> {{ $payments['provider_account_id'] ?: 'No live provider account' }}</p>
                    <p><span class="font-semibold text-gray-950 dark:text-white">Business name:</span> {{ $payments['business_name'] ?: 'Not captured yet' }}</p>
                    <p><span class="font-semibold text-gray-950 dark:text-white">Business email:</span> {{ $payments['business_email'] ?: 'Not captured yet' }}</p>
                    <p><span class="font-semibold text-gray-950 dark:text-white">Verification status:</span> {{ $payments['verification_status'] ?: 'Unknown' }}</p>
                    <p><span class="font-semibold text-gray-950 dark:text-white">Capabilities status:</span> {{ $payments['capabilities_status'] ?: 'Unknown' }}</p>
                    <p><span class="font-semibold text-gray-950 dark:text-white">Connection mode:</span> {{ $payments['webhook_mode'] ?: 'Unknown' }}</p>
                    <p><span class="font-semibold text-gray-950 dark:text-white">Enabled exact methods:</span> {{ $payments['enabled_exact_methods_summary'] ?: 'No methods enabled yet' }}</p>
                    <p><span class="font-semibold text-gray-950 dark:text-white">Disabled exact methods:</span> {{ $payments['disabled_exact_methods_summary'] ?: 'No methods disabled' }}</p>
                    <div>
                        <p><span class="font-semibold text-gray-950 dark:text-white">Runtime support truth:</span></p>
                        <div class="mt-2 grid gap-3">
                            @foreach (($payments['payment_method_truth']['groups'] ?? []) as $group)
                                <article class="rounded-xl border border-gray-200 bg-white p-4 dark:border-white/10 dark:bg-white/5">
                                    <p class="text-xs uppercase tracking-[0.14em] text-gray-500 dark:text-gray-400">{{ $group['family'] }}</p>
                                    <ul class="mt-2 space-y-1 text-sm text-gray-600 dark:text-gray-300">
                                        @foreach ($group['methods'] as $method)
                                            <li>
                                                <span class="font-semibold text-gray-950 dark:text-white">{{ $method['label'] }}</span>
                                                <span class="text-gray-500 dark:text-gray-400">({{ $method['code'] }})</span>
                                                - {{ $method['runtime_label'] }}
                                                - {{ $method['is_enabled'] ? 'Enabled' : 'Disabled' }}
                                            </li>
                                        @endforeach
                                    </ul>
                                </article>
                            @endforeach
                        </div>
                    </div>
                    <p><span class="font-semibold text-gray-950 dark:text-white">Display-name note:</span> {{ $payments['display_name_truth'] ?: 'Some provider payment surfaces may show the platform/master legal name instead of the merchant business name.' }}</p>
                    <p><span class="font-semibold text-gray-950 dark:text-white">Latest status note:</span> {{ $payments['last_status_note'] }}</p>
                    @if (filled($payments['platform_review_note'] ?? null))
                        <p><span class="font-semibold text-gray-950 dark:text-white">Platform review note:</span> {{ $payments['platform_review_note'] }}</p>
                    @endif
                </div>
            </x-filament::section>

            <x-filament::section heading="Billing">
                <div class="space-y-3 text-sm text-gray-600 dark:text-gray-300">
                    <p><span class="font-semibold text-gray-950 dark:text-white">Subscription plan:</span> {{ $billing['subscription_plan'] }}</p>
                    <p><span class="font-semibold text-gray-950 dark:text-white">Stage:</span> {{ $billing['stage'] }}</p>
                    <p><span class="font-semibold text-gray-950 dark:text-white">Active until:</span> {{ optional($billing['active_until'])->format('Y-m-d') ?: 'Not yet billed' }}</p>
                    <p><span class="font-semibold text-gray-950 dark:text-white">Past due days:</span> {{ $billing['past_due_days'] }}</p>
                    <p><span class="font-semibold text-gray-950 dark:text-white">Current unpaid invoice:</span> {{ $billing['current_unpaid_invoice'] ?: 'No unpaid invoice' }}</p>
                    <p><span class="font-semibold text-gray-950 dark:text-white">Checkout blocked:</span> {{ $billing['checkout_blocked'] ? 'Yes' : 'No' }}</p>
                    <p><span class="font-semibold text-gray-950 dark:text-white">Billing override active:</span> {{ $billing['billing_override_active'] ? 'Yes' : 'No' }}</p>
                    @if ($billing['billing_override_active'] && $billing['billing_override'])
                        <p><span class="font-semibold text-gray-950 dark:text-white">Override window:</span> {{ $billing['billing_override']->starts_at?->format('Y-m-d') }} to {{ $billing['billing_override']->ends_at?->format('Y-m-d') }}</p>
                    @endif
                    @if (filled($billing['recoverable_invoice_id'] ?? null))
                        <form method="POST" action="{{ route('platform.stores.billing.invoices.check-xendit', ['store' => $store->id, 'invoice' => $billing['recoverable_invoice_id']]) }}" class="space-y-3 rounded-xl border border-warning-200 bg-warning-50 p-4 dark:border-warning-500/30 dark:bg-warning-500/10">
                            @csrf
                            <p class="font-semibold text-gray-950 dark:text-white">Check Xendit billing payment</p>
                            <p class="text-xs font-medium text-gray-700 dark:text-gray-200">Target invoice: {{ $billing['recoverable_invoice'] }}{{ ($billing['recoverable_invoice_kind'] ?? null) === 'prepay' ? ' (prepay)' : '' }}</p>
                            @error('billing_recovery')
                                <p class="text-sm font-medium text-danger-700 dark:text-danger-300">{{ $message }}</p>
                            @enderror
                            <x-filament::button type="submit" color="warning" size="sm">
                                Check Xendit and recover
                            </x-filament::button>
                        </form>
                    @endif
                </div>
            </x-filament::section>
        </div>

        <x-filament::section heading="Payment finance context">
            <div class="grid gap-4 xl:grid-cols-5">
                @foreach ([
                    'Gross paid total' => $paymentFinance['gross_paid_total'],
                    'Merchant entitlement total' => $paymentFinance['merchant_entitlement_total'],
                    'Platform gross fee total' => $paymentFinance['platform_gross_fee_total'],
                    'Processor fee total' => $paymentFinance['processor_fee_total'],
                    'Platform net revenue total' => $paymentFinance['platform_net_revenue_total'],
                ] as $label => $value)
                    <article class="rounded-xl border border-gray-200 bg-white p-4 dark:border-white/10 dark:bg-white/5">
                        <p class="text-xs uppercase tracking-[0.14em] text-gray-500 dark:text-gray-400">{{ $label }}</p>
                        <p class="mt-2 text-sm font-semibold text-gray-950 dark:text-white">{{ $value !== null ? $money($value) : 'Awaiting provider fee data' }}</p>
                    </article>
                @endforeach
            </div>

            <div class="mt-4 grid gap-4 xl:grid-cols-2">
                <article class="rounded-xl border border-gray-200 bg-white p-4 text-sm text-gray-600 dark:border-white/10 dark:bg-white/5 dark:text-gray-300">
                    <p class="font-semibold text-gray-950 dark:text-white">Coverage note</p>
                    <p class="mt-2">
                        Processor fee data is currently known for {{ $paymentFinance['processor_fee_known_count'] }} of {{ $paymentFinance['transaction_count'] }} finalized payment(s).
                    </p>
                    <p class="mt-2">
                        Merchant entitlement follows the applied {{ $percent($paymentFinance['latest_transaction']?->commission_percent) }} commission rate for the latest finalized payment. Payouts should draw from that entitled balance without a second platform-fee deduction.
                    </p>
                </article>
                <article class="rounded-xl border border-gray-200 bg-white p-4 text-sm text-gray-600 dark:border-white/10 dark:bg-white/5 dark:text-gray-300">
                    <p class="font-semibold text-gray-950 dark:text-white">Latest finalized payment</p>
                    @if ($paymentFinance['latest_transaction'])
                        <div class="mt-2 space-y-1">
                            <p>Transaction: <span class="font-medium text-gray-950 dark:text-white">{{ $paymentFinance['latest_transaction']->transaction_number }}</span></p>
                            <p>Gross payment: <span class="font-medium text-gray-950 dark:text-white">{{ $money($paymentFinance['latest_transaction']->gross_amount) }}</span></p>
                            <p>Applied commission: <span class="font-medium text-gray-950 dark:text-white">{{ $percent($paymentFinance['latest_transaction']->commission_percent) }}</span></p>
                            <p>Merchant entitlement: <span class="font-medium text-gray-950 dark:text-white">{{ $money($paymentFinance['latest_transaction']->merchantEntitlementAmount()) }}</span></p>
                            <p>Platform fee: <span class="font-medium text-gray-950 dark:text-white">{{ $money($paymentFinance['latest_transaction']->platformGrossFeeAmount()) }}</span></p>
                            <p>Processor fee: <span class="font-medium text-gray-950 dark:text-white">{{ $paymentFinance['latest_transaction']->processorFeeKnown() ? $money($paymentFinance['latest_transaction']->processorFeeAmount()) : 'Awaiting provider fee data' }}</span></p>
                            <p>Platform net revenue: <span class="font-medium text-gray-950 dark:text-white">{{ $paymentFinance['latest_transaction']->platformNetRevenueAmount() !== null ? $money($paymentFinance['latest_transaction']->platformNetRevenueAmount()) : 'Awaiting provider fee data' }}</span></p>
                        </div>
                    @else
                        <p class="mt-2">No finalized payment exists for this store yet.</p>
                    @endif
                </article>
            </div>
        </x-filament::section>

        <x-filament::section heading="Refund context">
            @if (count($refunds['recent']) > 0)
                <div class="overflow-x-auto rounded-xl border border-gray-200 bg-white dark:border-white/10 dark:bg-white/5">
                    <table class="min-w-full divide-y divide-gray-200 text-sm dark:divide-white/10">
                        <thead class="bg-gray-50 dark:bg-white/5">
                            <tr>
                                @foreach (['Refund', 'Refund ID', 'Payment request ID', 'Mode', 'Status', 'Amount', 'Requested', 'Completed / failure'] as $heading)
                                    <th class="px-4 py-3 text-left font-medium text-gray-600 dark:text-gray-300">{{ $heading }}</th>
                                @endforeach
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-200 dark:divide-white/10">
                            @foreach ($refunds['recent'] as $refund)
                                <tr>
                                    <td class="px-4 py-3 font-medium text-gray-950 dark:text-white">{{ $refund['refund_number'] }}</td>
                                    <td class="px-4 py-3 text-gray-600 dark:text-gray-300">{{ $refund['refund_id'] ?: 'Pending provider id' }}</td>
                                    <td class="px-4 py-3 text-gray-600 dark:text-gray-300">{{ $refund['payment_request_id'] ?: 'Not captured' }}</td>
                                    <td class="px-4 py-3 text-gray-600 dark:text-gray-300">{{ $refund['mode'] }}</td>
                                    <td class="px-4 py-3"><x-filament::badge size="sm" :color="$refund['status_color']">{{ $refund['status'] }}</x-filament::badge></td>
                                    <td class="px-4 py-3 text-gray-600 dark:text-gray-300">{{ $money($refund['amount']) }}</td>
                                    <td class="px-4 py-3 text-gray-600 dark:text-gray-300">{{ optional($refund['requested_at'])->format('Y-m-d H:i') }}</td>
                                    <td class="px-4 py-3 text-gray-600 dark:text-gray-300">
                                        @if ($refund['completed_at'])
                                            {{ optional($refund['completed_at'])->format('Y-m-d H:i') }}
                                        @elseif ($refund['failure_message'])
                                            {{ $refund['failure_code'] ? $refund['failure_code'].': ' : '' }}{{ $refund['failure_message'] }}
                                        @else
                                            Pending
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @else
                <p class="text-sm text-gray-600 dark:text-gray-300">No refund activity exists for this store yet.</p>
            @endif
        </x-filament::section>

        <x-filament::section heading="Payout context">
            <div class="grid gap-4 xl:grid-cols-3">
                @foreach ([
                    'Payout count' => $payouts['count'],
                    'Payout pending amount' => $payouts['pending_amount'],
                    'Paid out total' => $payouts['completed_amount'],
                ] as $label => $value)
                    <article class="rounded-xl border border-gray-200 bg-white p-4 dark:border-white/10 dark:bg-white/5">
                        <p class="text-xs uppercase tracking-[0.14em] text-gray-500 dark:text-gray-400">{{ $label }}</p>
                        <p class="mt-2 text-sm font-semibold text-gray-950 dark:text-white">
                            @if (str_contains($label, 'count'))
                                {{ $value }}
                            @else
                                {{ $money($value) }}
                            @endif
                        </p>
                    </article>
                @endforeach
            </div>

            @if (count($payouts['recent']) > 0)
                <div class="mt-4 overflow-x-auto rounded-xl border border-gray-200 bg-white dark:border-white/10 dark:bg-white/5">
                    <table class="min-w-full divide-y divide-gray-200 text-sm dark:divide-white/10">
                        <thead class="bg-gray-50 dark:bg-white/5">
                            <tr>
                                @foreach (['Payout', 'Payout ID', 'Sub-account context', 'Status', 'Amount', 'Requested', 'Completed / failure'] as $heading)
                                    <th class="px-4 py-3 text-left font-medium text-gray-600 dark:text-gray-300">{{ $heading }}</th>
                                @endforeach
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-200 dark:divide-white/10">
                            @foreach ($payouts['recent'] as $payout)
                                <tr>
                                    <td class="px-4 py-3 font-medium text-gray-950 dark:text-white">{{ $payout['payout_number'] }}</td>
                                    <td class="px-4 py-3 text-gray-600 dark:text-gray-300">{{ $payout['payout_id'] ?: 'Pending provider id' }}</td>
                                    <td class="px-4 py-3 text-gray-600 dark:text-gray-300">{{ $payout['sub_account_context'] ?: 'Not captured' }}</td>
                                    <td class="px-4 py-3"><x-filament::badge size="sm" :color="$payout['status_color']">{{ $payout['status'] }}</x-filament::badge></td>
                                    <td class="px-4 py-3 text-gray-600 dark:text-gray-300">{{ $money($payout['amount']) }}</td>
                                    <td class="px-4 py-3 text-gray-600 dark:text-gray-300">{{ optional($payout['requested_at'])->format('Y-m-d H:i') }}</td>
                                    <td class="px-4 py-3 text-gray-600 dark:text-gray-300">
                                        @if ($payout['completed_at'])
                                            {{ optional($payout['completed_at'])->format('Y-m-d H:i') }}
                                        @elseif ($payout['failure_message'])
                                            {{ $payout['failure_code'] ? $payout['failure_code'].': ' : '' }}{{ $payout['failure_message'] }}
                                        @else
                                            Pending
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @else
                <p class="mt-4 text-sm text-gray-600 dark:text-gray-300">No payout activity exists for this store yet.</p>
            @endif
        </x-filament::section>

        <div class="grid gap-6 xl:grid-cols-2">
            <x-filament::section heading="Shipping">
                <div class="space-y-3 text-sm text-gray-600 dark:text-gray-300">
                    <p><span class="font-semibold text-gray-950 dark:text-white">Origin setup summary:</span> {{ $shipping['origin_summary'] }}</p>
                    <p><span class="font-semibold text-gray-950 dark:text-white">Selected couriers summary:</span> {{ $shipping['selected_couriers'] }}</p>
                    <p><span class="font-semibold text-gray-950 dark:text-white">Shipping readiness:</span> {{ $shipping['readiness'] }}</p>
                    <p><span class="font-semibold text-gray-950 dark:text-white">Missing-data note:</span> {{ $shipping['missing_note'] }}</p>
                </div>
            </x-filament::section>

            <x-filament::section heading="Notifications">
                <div class="space-y-3 text-sm text-gray-600 dark:text-gray-300">
                    <p><span class="font-semibold text-gray-950 dark:text-white">Customer WhatsApp:</span> {{ $notifications['channel_toggles']['customer_whatsapp'] ? 'Enabled' : 'Disabled' }}</p>
                    <p><span class="font-semibold text-gray-950 dark:text-white">Customer Email:</span> {{ $notifications['channel_toggles']['customer_email'] ? 'Enabled' : 'Disabled' }}</p>
                    <p><span class="font-semibold text-gray-950 dark:text-white">Merchant WhatsApp:</span> {{ $notifications['channel_toggles']['merchant_whatsapp'] ? 'Enabled' : 'Disabled' }}</p>
                    <p><span class="font-semibold text-gray-950 dark:text-white">Merchant Email:</span> {{ $notifications['channel_toggles']['merchant_email'] ? 'Enabled' : 'Disabled' }}</p>
                    <p><span class="font-semibold text-gray-950 dark:text-white">Template source:</span> {{ $notifications['template_source'] }}</p>
                    <p><span class="font-semibold text-gray-950 dark:text-white">Recent outbox:</span> Queued {{ $notifications['outbox_counts']['queued'] }} • Sent {{ $notifications['outbox_counts']['sent'] }} • Failed {{ $notifications['outbox_counts']['failed'] }}</p>
                </div>
            </x-filament::section>
        </div>

        <x-filament::section heading="Recent orders snapshot">
            @if (count($recentOrders) > 0)
                <div class="overflow-x-auto rounded-xl border border-gray-200 bg-white dark:border-white/10 dark:bg-white/5">
                    <table class="min-w-full divide-y divide-gray-200 text-sm dark:divide-white/10">
                        <thead class="bg-gray-50 dark:bg-white/5">
                            <tr>
                                @foreach (['Order', 'Customer', 'Payment', 'Fulfillment', 'Total', 'Created'] as $heading)
                                    <th class="px-4 py-3 text-left font-medium text-gray-600 dark:text-gray-300">{{ $heading }}</th>
                                @endforeach
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-200 dark:divide-white/10">
                            @foreach ($recentOrders as $row)
                                <tr @class(['bg-amber-50/70 dark:bg-amber-500/10' => $row['is_context']])>
                                    <td class="px-4 py-3 font-medium text-gray-950 dark:text-white">{{ $row['order_number'] }}</td>
                                    <td class="px-4 py-3 text-gray-600 dark:text-gray-300">{{ $row['customer'] ?: 'No customer snapshot' }}</td>
                                    <td class="px-4 py-3 text-gray-600 dark:text-gray-300">{{ $row['payment'] }}</td>
                                    <td class="px-4 py-3 text-gray-600 dark:text-gray-300">{{ $row['fulfillment'] }}</td>
                                    <td class="px-4 py-3 text-gray-600 dark:text-gray-300">{{ $money($row['total']) }}</td>
                                    <td class="px-4 py-3 text-gray-600 dark:text-gray-300">{{ optional($row['created_at'])->format('Y-m-d H:i') }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @else
                <p class="text-sm text-gray-600 dark:text-gray-300">No recent orders for this store yet.</p>
            @endif
        </x-filament::section>

        <x-filament::section heading="Support notes">
            <div class="grid gap-6 xl:grid-cols-[1.25fr,0.9fr]">
                <div class="space-y-3">
                    @forelse ($supportNotes as $note)
                        <article class="rounded-xl border border-gray-200 bg-white p-4 dark:border-white/10 dark:bg-white/5">
                            <p class="text-sm font-semibold text-gray-950 dark:text-white">{{ $note->platformAdmin?->email ?? 'Platform admin' }}</p>
                            <p class="mt-1 text-xs uppercase tracking-[0.14em] text-gray-500 dark:text-gray-400">{{ $note->created_at?->format('Y-m-d H:i') }} • {{ $note->tagSummary() }}</p>
                            <p class="mt-3 text-sm text-gray-600 dark:text-gray-300">{{ $note->body }}</p>
                        </article>
                    @empty
                        <p class="text-sm text-gray-600 dark:text-gray-300">No support notes yet.</p>
                    @endforelse
                </div>

                <form method="POST" action="{{ route('platform.stores.support-notes.store', $store) }}" class="space-y-4 rounded-xl border border-gray-200 bg-white p-4 dark:border-white/10 dark:bg-white/5">
                    @csrf
                    <div>
                        <label class="mb-2 block text-sm font-medium text-gray-700 dark:text-gray-200" for="note_body">Note body</label>
                        <x-filament::input.wrapper>
                            <textarea id="note_body" name="note_body" rows="6" class="fi-input !border-0 !bg-transparent !shadow-none focus:!ring-0 dark:!bg-transparent dark:text-white" required>{{ old('note_body') }}</textarea>
                        </x-filament::input.wrapper>
                        @error('note_body')<p class="mt-2 text-sm text-danger-600">{{ $message }}</p>@enderror
                    </div>
                    <div>
                        <label class="mb-2 block text-sm font-medium text-gray-700 dark:text-gray-200" for="tags">Tags</label>
                        <x-filament::input.wrapper>
                            <x-filament::input id="tags" type="text" name="tags" value="{{ old('tags') }}" placeholder="billing, payments, shipping" />
                        </x-filament::input.wrapper>
                        @error('tags')<p class="mt-2 text-sm text-danger-600">{{ $message }}</p>@enderror
                    </div>
                    <x-filament::button type="submit" size="sm">Add support note</x-filament::button>
                </form>
            </div>
        </x-filament::section>

        <x-filament::section heading="Audit summary">
            <div class="grid gap-6 xl:grid-cols-2">
                <div>
                    <h3 class="text-sm font-semibold text-gray-950 dark:text-white">Merchant audit log snapshot</h3>
                    <div class="mt-3 space-y-3">
                        @forelse ($auditSummary['merchant'] as $log)
                            <article class="rounded-xl border border-gray-200 bg-white p-4 dark:border-white/10 dark:bg-white/5">
                                <p class="text-sm font-semibold text-gray-950 dark:text-white">{{ $log->action }}</p>
                                <p class="mt-1 text-xs uppercase tracking-[0.14em] text-gray-500 dark:text-gray-400">{{ $log->created_at?->format('Y-m-d H:i') }}</p>
                                <p class="mt-2 text-sm text-gray-600 dark:text-gray-300">{{ $log->actor?->email ?? 'Merchant user' }} • {{ $log->entity_type ?: 'No entity' }} {{ $log->entity_id ? '#'.$log->entity_id : '' }}</p>
                            </article>
                        @empty
                            <p class="text-sm text-gray-600 dark:text-gray-300">No merchant audit logs yet.</p>
                        @endforelse
                    </div>
                </div>
                <div>
                    <h3 class="text-sm font-semibold text-gray-950 dark:text-white">Platform audit log snapshot</h3>
                    <div class="mt-3 space-y-3">
                        @forelse ($auditSummary['platform'] as $log)
                            <article class="rounded-xl border border-gray-200 bg-white p-4 dark:border-white/10 dark:bg-white/5">
                                <p class="text-sm font-semibold text-gray-950 dark:text-white">{{ $log->action }}</p>
                                <p class="mt-1 text-xs uppercase tracking-[0.14em] text-gray-500 dark:text-gray-400">{{ $log->created_at?->format('Y-m-d H:i') }}</p>
                                <p class="mt-2 text-sm text-gray-600 dark:text-gray-300">{{ $log->actor?->email ?? 'Platform admin' }} • {{ $log->entity_type ?: 'No entity' }} {{ $log->entity_id ? '#'.$log->entity_id : '' }}</p>
                            </article>
                        @empty
                            <p class="text-sm text-gray-600 dark:text-gray-300">No platform audit logs yet.</p>
                        @endforelse
                    </div>
                </div>
            </div>
        </x-filament::section>

        <x-filament::section heading="Actions / operator note">
            <div class="flex flex-wrap gap-3">
                <x-filament::button tag="a" href="{{ url('/platform/audit?store='.$store->id) }}" size="sm" color="gray" outlined>View audit logs</x-filament::button>
                <x-filament::button tag="a" href="{{ url('/platform/search?query='.$store->handle) }}" size="sm" color="gray" outlined>Open global search</x-filament::button>
            </div>
        </x-filament::section>
    </div>
</x-filament-panels::page>

<x-filament-panels::page>
    <div class="space-y-6">
        <x-filament::section heading="Store identity and current risk state">
            <div class="grid gap-4 md:grid-cols-2 xl:grid-cols-4">
                @foreach ([
                    'Store' => $store->name,
                    'Primary domain' => $identity['primary_domain'] ?: 'No primary domain',
                    'Identity domain' => $identity['identity_domain'] ?: 'No identity domain',
                    'Owner email' => $identity['owner_email'] ?: 'No owner email',
                    'Current score' => (string) $state->score,
                    'Last reviewed at' => $state->last_reviewed_at?->format('Y-m-d H:i') ?: 'Not reviewed yet',
                    'Last reviewed by' => $state->reviewer?->email ?: 'Not reviewed yet',
                    'Storefront status' => $identity['storefront_status'],
                ] as $label => $value)
                    <article class="rounded-xl border border-gray-200 bg-white p-4 dark:border-white/10 dark:bg-white/5">
                        <p class="text-xs uppercase tracking-[0.14em] text-gray-500 dark:text-gray-400">{{ $label }}</p>
                        <p class="mt-2 text-sm font-semibold text-gray-950 dark:text-white">{{ $value }}</p>
                    </article>
                @endforeach
                <article class="rounded-xl border border-gray-200 bg-white p-4 dark:border-white/10 dark:bg-white/5">
                    <p class="text-xs uppercase tracking-[0.14em] text-gray-500 dark:text-gray-400">Current risk level</p>
                    <div class="mt-2"><x-filament::badge :color="$state->riskLevelColor()">{{ $state->riskLevelLabel() }}</x-filament::badge></div>
                </article>
                <article class="rounded-xl border border-gray-200 bg-white p-4 dark:border-white/10 dark:bg-white/5">
                    <p class="text-xs uppercase tracking-[0.14em] text-gray-500 dark:text-gray-400">Current operator state</p>
                    <div class="mt-2"><x-filament::badge :color="$state->operatorStateColor()">{{ $state->operatorStateLabel() }}</x-filament::badge></div>
                </article>
            </div>
        </x-filament::section>

        <x-filament::section heading="Risk score summary">
            <div class="grid gap-4 xl:grid-cols-[0.8fr,1.2fr]">
                <div class="rounded-xl border border-gray-200 bg-white p-4 dark:border-white/10 dark:bg-white/5">
                    <p class="text-xs uppercase tracking-[0.14em] text-gray-500 dark:text-gray-400">Total score</p>
                    <p class="mt-2 text-3xl font-semibold text-gray-950 dark:text-white">{{ $state->score }}</p>
                    <div class="mt-4 space-y-2 text-sm text-gray-600 dark:text-gray-300">
                        @foreach ($thresholds as $key => $threshold)
                            <p>
                                <span class="font-semibold text-gray-950 dark:text-white">{{ $threshold['label'] }}:</span>
                                {{ $threshold['min'] }}@if ($threshold['max'] !== null)&ndash;{{ $threshold['max'] }}@else+@endif
                            </p>
                        @endforeach
                    </div>
                </div>
                <div class="rounded-xl border border-gray-200 bg-white p-4 dark:border-white/10 dark:bg-white/5">
                    <p class="text-xs uppercase tracking-[0.14em] text-gray-500 dark:text-gray-400">Active score contributors</p>
                    <div class="mt-3 space-y-3">
                        @forelse ($scoreContributors as $flag)
                            <article class="rounded-lg border border-gray-200 p-3 dark:border-white/10">
                                <div class="flex items-center justify-between gap-3">
                                    <p class="text-sm font-semibold text-gray-950 dark:text-white">{{ $flag->signal_label }}</p>
                                    <x-filament::badge :color="$flag->statusColor()">+{{ $flag->points }}</x-filament::badge>
                                </div>
                                <p class="mt-2 text-sm text-gray-600 dark:text-gray-300">{{ $flag->observed_value ?: $flag->explanation }}</p>
                            </article>
                        @empty
                            <p class="text-sm text-gray-600 dark:text-gray-300">No active risk contributors are currently recorded for this store.</p>
                        @endforelse
                    </div>
                </div>
            </div>
        </x-filament::section>

        <x-filament::section heading="Explainable risk signals">
            @if ($signals->count() > 0)
                <div class="overflow-x-auto rounded-xl border border-gray-200 bg-white dark:border-white/10 dark:bg-white/5">
                    <table class="min-w-full divide-y divide-gray-200 text-sm dark:divide-white/10">
                        <thead class="bg-gray-50 dark:bg-white/5">
                            <tr>
                                @foreach (['Category', 'Signal', 'Points', 'Status', 'Observed value', 'Explanation', 'First detected', 'Last detected'] as $heading)
                                    <th class="px-4 py-3 text-left font-medium text-gray-600 dark:text-gray-300">{{ $heading }}</th>
                                @endforeach
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-200 dark:divide-white/10">
                            @foreach ($signals as $flag)
                                <tr>
                                    <td class="px-4 py-3 text-gray-600 dark:text-gray-300">{{ ucfirst($flag->category) }}</td>
                                    <td class="px-4 py-3 font-medium text-gray-950 dark:text-white">{{ $flag->signal_label }}</td>
                                    <td class="px-4 py-3 text-gray-600 dark:text-gray-300">{{ $flag->points }}</td>
                                    <td class="px-4 py-3"><x-filament::badge :color="$flag->statusColor()">{{ $flag->statusLabel() }}</x-filament::badge></td>
                                    <td class="px-4 py-3 text-gray-600 dark:text-gray-300">{{ $flag->observed_value ?: 'No observed value captured' }}</td>
                                    <td class="px-4 py-3 text-gray-600 dark:text-gray-300">{{ $flag->explanation ?: 'No explanation captured' }}</td>
                                    <td class="px-4 py-3 text-gray-600 dark:text-gray-300">{{ $flag->first_detected_at?->format('Y-m-d H:i') ?: '—' }}</td>
                                    <td class="px-4 py-3 text-gray-600 dark:text-gray-300">{{ $flag->last_detected_at?->format('Y-m-d H:i') ?: '—' }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @else
                <p class="text-sm text-gray-600 dark:text-gray-300">No explainable risk signals are currently recorded for this store.</p>
            @endif
        </x-filament::section>

        <x-filament::section heading="Payment and operational signal summary">
            <div class="grid gap-4 md:grid-cols-2 xl:grid-cols-4">
                @foreach ([
                    'Recent payment attempts' => $operationalSummary['recent_payment_attempt_count'],
                    'Failed payment attempts' => $operationalSummary['failed_payment_attempt_count'],
                    'Payment failure rate' => number_format((float) $operationalSummary['payment_failure_rate'] * 100, 0).'%',
                    'Recent paid transactions' => $operationalSummary['recent_paid_transaction_count'],
                    'Recent refunds' => $operationalSummary['recent_refund_count'],
                    'Refund rate' => number_format((float) $operationalSummary['refund_rate'] * 100, 0).'%',
                    'Unshipped paid orders' => $operationalSummary['unshipped_paid_orders_count'],
                    'Recent order volume' => $operationalSummary['recent_order_volume'],
                    'Billing blocked' => $operationalSummary['billing_blocked'] ? 'Yes' : 'No',
                    'Storefront status' => ucfirst(str_replace('_', ' ', (string) $operationalSummary['storefront_status'])),
                ] as $label => $value)
                    <article class="rounded-xl border border-gray-200 bg-white p-4 dark:border-white/10 dark:bg-white/5">
                        <p class="text-xs uppercase tracking-[0.14em] text-gray-500 dark:text-gray-400">{{ $label }}</p>
                        <p class="mt-2 text-sm font-semibold text-gray-950 dark:text-white">{{ $value }}</p>
                    </article>
                @endforeach
            </div>
        </x-filament::section>

        <x-filament::section heading="Internal notes">
            <div class="grid gap-6 xl:grid-cols-[1.15fr,0.85fr]">
                <div class="space-y-3">
                    @forelse ($notes as $note)
                        <article class="rounded-xl border border-gray-200 bg-white p-4 dark:border-white/10 dark:bg-white/5">
                            <div class="flex flex-wrap items-center justify-between gap-2">
                                <p class="text-sm font-semibold text-gray-950 dark:text-white">{{ $note->author?->email ?? 'Platform operator' }}</p>
                                <p class="text-xs uppercase tracking-[0.14em] text-gray-500 dark:text-gray-400">{{ $note->created_at?->format('Y-m-d H:i') }}</p>
                            </div>
                            <p class="mt-3 text-sm text-gray-600 dark:text-gray-300">{{ $note->body }}</p>
                        </article>
                    @empty
                        <p class="text-sm text-gray-600 dark:text-gray-300">No internal risk notes have been recorded yet.</p>
                    @endforelse
                </div>

                <form method="POST" action="{{ route('platform.risk.notes.store', $store) }}" class="space-y-4 rounded-xl border border-gray-200 bg-white p-4 dark:border-white/10 dark:bg-white/5">
                    @csrf
                    <div>
                        <label class="mb-2 block text-sm font-medium text-gray-700 dark:text-gray-200" for="risk_note_body">Add internal note</label>
                        <x-filament::input.wrapper>
                            <textarea id="risk_note_body" name="note_body" rows="6" class="fi-input !border-0 !bg-transparent !shadow-none focus:!ring-0 dark:!bg-transparent dark:text-white" required>{{ old('note_body') }}</textarea>
                        </x-filament::input.wrapper>
                        @error('note_body')<p class="mt-2 text-sm text-danger-600">{{ $message }}</p>@enderror
                    </div>
                    <x-filament::button type="submit" size="sm">Add risk note</x-filament::button>
                </form>
            </div>
        </x-filament::section>

        <x-filament::section heading="Risk actions">
            <div class="grid gap-4 xl:grid-cols-3">
                @if ($actions['can_set_monitoring'])
                    <form method="POST" action="{{ route('platform.risk.actions.store', $store) }}" class="space-y-4 rounded-xl border border-gray-200 bg-white p-4 dark:border-white/10 dark:bg-white/5" onsubmit="return confirm('Set this store back to monitoring?');">
                        @csrf
                        <input type="hidden" name="action" value="monitoring">
                        <div>
                            <p class="text-sm font-semibold text-gray-950 dark:text-white">Set to monitoring</p>
                            <p class="mt-2 text-sm text-gray-600 dark:text-gray-300">Use this when review is still ongoing but no checkout-only block or suspension should remain active.</p>
                            @if ($state->operator_state === 'suspended' && ! $actions['can_restore_from_suspended'])
                                <p class="mt-2 text-sm text-warning-600">This store was suspended outside the risk controls flow and cannot be restored here.</p>
                            @endif
                        </div>
                        <x-filament::button
                            type="submit"
                            size="sm"
                            color="gray"
                            outlined
                            :disabled="$state->operator_state === 'suspended' && ! $actions['can_restore_from_suspended']"
                        >
                            Set to monitoring
                        </x-filament::button>
                    </form>
                @endif

                @if ($actions['can_checkout_block'])
                    <form method="POST" action="{{ route('platform.risk.actions.store', $store) }}" class="space-y-4 rounded-xl border border-gray-200 bg-white p-4 dark:border-white/10 dark:bg-white/5" onsubmit="return confirm('Block checkout for this store?');">
                        @csrf
                        <input type="hidden" name="action" value="checkout_blocked">
                        <div>
                            <p class="text-sm font-semibold text-gray-950 dark:text-white">Checkout block</p>
                            <p class="mt-2 text-sm text-gray-600 dark:text-gray-300">Browsing stays available, but checkout will be blocked through the existing runtime readiness gate.</p>
                        </div>
                        <div>
                            <label class="mb-2 block text-sm font-medium text-gray-700 dark:text-gray-200" for="risk_action_checkout_reason">Reason</label>
                            <x-filament::input.wrapper>
                                <textarea id="risk_action_checkout_reason" name="reason" rows="4" class="fi-input !border-0 !bg-transparent !shadow-none focus:!ring-0 dark:!bg-transparent dark:text-white" required>{{ old('action') === 'checkout_blocked' ? old('reason') : '' }}</textarea>
                            </x-filament::input.wrapper>
                            @if ($errors->has('reason') && old('action') === 'checkout_blocked')<p class="mt-2 text-sm text-danger-600">{{ $errors->first('reason') }}</p>@endif
                        </div>
                        <x-filament::button type="submit" size="sm" color="warning">Apply checkout block</x-filament::button>
                    </form>
                @endif

                @if ($actions['can_suspend'])
                    <form method="POST" action="{{ route('platform.risk.actions.store', $store) }}" class="space-y-4 rounded-xl border border-danger-200 bg-white p-4 dark:border-danger-500/30 dark:bg-white/5" onsubmit="return confirm('Suspend this store?');">
                        @csrf
                        <input type="hidden" name="action" value="suspended">
                        <div>
                            <p class="text-sm font-semibold text-gray-950 dark:text-white">Suspend store</p>
                            <p class="mt-2 text-sm text-gray-600 dark:text-gray-300">This uses the existing store suspension truth. Suspended storefronts stay unavailable until restored.</p>
                        </div>
                        <div>
                            <label class="mb-2 block text-sm font-medium text-gray-700 dark:text-gray-200" for="risk_action_suspend_reason">Reason</label>
                            <x-filament::input.wrapper>
                                <textarea id="risk_action_suspend_reason" name="reason" rows="4" class="fi-input !border-0 !bg-transparent !shadow-none focus:!ring-0 dark:!bg-transparent dark:text-white" required>{{ old('action') === 'suspended' ? old('reason') : '' }}</textarea>
                            </x-filament::input.wrapper>
                            @if ($errors->has('reason') && old('action') === 'suspended')<p class="mt-2 text-sm text-danger-600">{{ $errors->first('reason') }}</p>@endif
                        </div>
                        <x-filament::button type="submit" size="sm" color="danger">Suspend store</x-filament::button>
                    </form>
                @endif
            </div>
            <p class="text-sm text-gray-600 dark:text-gray-300">The `restricted` state is not exposed here because the current product does not have a separate runtime restriction control beyond checkout blocking and suspension.</p>
        </x-filament::section>

        <x-filament::section heading="Audit context">
            <div class="space-y-3">
                @forelse ($auditContext as $log)
                    <article class="rounded-xl border border-gray-200 bg-white p-4 dark:border-white/10 dark:bg-white/5">
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <p class="text-sm font-semibold text-gray-950 dark:text-white">{{ $log->action }}</p>
                            <p class="text-xs uppercase tracking-[0.14em] text-gray-500 dark:text-gray-400">{{ $log->created_at?->format('Y-m-d H:i') }}</p>
                        </div>
                        <p class="mt-2 text-sm text-gray-600 dark:text-gray-300">{{ $log->actor?->email ?? 'Platform operator' }}</p>
                        @if (! empty($log->details_json))
                            <p class="mt-2 text-sm text-gray-600 dark:text-gray-300">{{ collect($log->details_json)->except(['path', 'method', 'route_name'])->map(fn ($value, $key) => $key.': '.(is_scalar($value) ? $value : json_encode($value)))->implode(' | ') }}</p>
                        @endif
                    </article>
                @empty
                    <p class="text-sm text-gray-600 dark:text-gray-300">No risk-specific audit entries are recorded for this store yet.</p>
                @endforelse
            </div>
        </x-filament::section>
    </div>
</x-filament-panels::page>

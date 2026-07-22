<x-filament-panels::page>
    <div class="space-y-6">
        <x-filament::section heading="Infrastructure status" description="These are the shared DNS targets used by both Shopindy-managed and BYO custom domains.">
            <div class="grid gap-4 md:grid-cols-2 xl:grid-cols-4">
                <article class="rounded-xl border border-gray-200 bg-white p-4 dark:border-white/10 dark:bg-white/5">
                    <p class="text-xs uppercase tracking-[0.14em] text-gray-500 dark:text-gray-400">Storefront hostname</p>
                    <p class="mt-2 break-all text-sm font-semibold text-gray-950 dark:text-white">{{ $infrastructure['storefront_hostname'] ?? 'Not configured yet' }}</p>
                </article>

                <article class="rounded-xl border border-gray-200 bg-white p-4 dark:border-white/10 dark:bg-white/5">
                    <p class="text-xs uppercase tracking-[0.14em] text-gray-500 dark:text-gray-400">Apex IPv4 targets</p>
                    <p class="mt-2 text-sm font-semibold text-gray-950 dark:text-white">{{ $infrastructure['apex_ipv4_count'] }}</p>
                </article>

                <article class="rounded-xl border border-gray-200 bg-white p-4 dark:border-white/10 dark:bg-white/5">
                    <p class="text-xs uppercase tracking-[0.14em] text-gray-500 dark:text-gray-400">Apex IPv6 targets</p>
                    <p class="mt-2 text-sm font-semibold text-gray-950 dark:text-white">{{ $infrastructure['apex_ipv6_count'] }}</p>
                </article>

                <article class="rounded-xl border border-gray-200 bg-white p-4 dark:border-white/10 dark:bg-white/5">
                    <p class="text-xs uppercase tracking-[0.14em] text-gray-500 dark:text-gray-400">Repair state</p>
                    <div class="mt-2">
                        <x-filament::badge :color="$infrastructure['requires_repair'] ? 'danger' : 'success'">
                            {{ $infrastructure['requires_repair'] ? 'Needs repair' : 'Healthy' }}
                        </x-filament::badge>
                    </div>
                </article>
            </div>
        </x-filament::section>

        <x-filament::section heading="ResellerCamp balance" description="Platform-only visibility into the shared registrar wallet that funds Shopindy-managed domain purchases.">
            <div class="grid gap-4 md:grid-cols-2 xl:grid-cols-4">
                <article class="rounded-xl border border-gray-200 bg-white p-4 dark:border-white/10 dark:bg-white/5">
                    <p class="text-xs uppercase tracking-[0.14em] text-gray-500 dark:text-gray-400">Current balance</p>
                    <p class="mt-2 text-sm font-semibold text-gray-950 dark:text-white">{{ $reseller_balance['current_balance_label'] }}</p>
                </article>

                <article class="rounded-xl border border-gray-200 bg-white p-4 dark:border-white/10 dark:bg-white/5">
                    <p class="text-xs uppercase tracking-[0.14em] text-gray-500 dark:text-gray-400">Warning threshold</p>
                    <p class="mt-2 text-sm font-semibold text-gray-950 dark:text-white">{{ $reseller_balance['warning_threshold_label'] }}</p>
                </article>

                <article class="rounded-xl border border-gray-200 bg-white p-4 dark:border-white/10 dark:bg-white/5">
                    <p class="text-xs uppercase tracking-[0.14em] text-gray-500 dark:text-gray-400">Critical threshold</p>
                    <p class="mt-2 text-sm font-semibold text-gray-950 dark:text-white">{{ $reseller_balance['critical_threshold_label'] }}</p>
                </article>

                <article class="rounded-xl border border-gray-200 bg-white p-4 dark:border-white/10 dark:bg-white/5">
                    <p class="text-xs uppercase tracking-[0.14em] text-gray-500 dark:text-gray-400">Status</p>
                    <div class="mt-2">
                        <x-filament::badge :color="$reseller_balance['status_color']">
                            {{ $reseller_balance['status'] }}
                        </x-filament::badge>
                    </div>
                </article>
            </div>

            @if ($reseller_balance['message'])
                <p class="mt-4 text-sm text-gray-600 dark:text-gray-300">{{ $reseller_balance['message'] }}</p>
            @endif
        </x-filament::section>

        <x-filament::section heading="Managed domain support queues" description="Use these grouped support queues to triage risky or stuck managed-domain incidents without losing the existing operational queues.">
            <div class="grid gap-4 xl:grid-cols-2">
                @foreach ($managed_groups as $managedGroup)
                    <article class="rounded-xl border border-gray-200 bg-white p-4 dark:border-white/10 dark:bg-white/5">
                        <div class="flex flex-col gap-3 md:flex-row md:items-start md:justify-between">
                            <div class="space-y-1">
                                <p class="text-xs uppercase tracking-[0.14em] text-gray-500 dark:text-gray-400">{{ $managedGroup['label'] }}</p>
                                <p class="text-sm font-semibold text-gray-950 dark:text-white">{{ $managedGroup['count'] }} open incident{{ $managedGroup['count'] === 1 ? '' : 's' }}</p>
                                <p class="text-sm text-gray-600 dark:text-gray-300">{{ $managedGroup['description'] }}</p>
                            </div>

                            <x-filament::badge :color="$managedGroup['count'] > 0 ? 'warning' : 'gray'">
                                {{ $managedGroup['count'] }}
                            </x-filament::badge>
                        </div>

                        <div class="mt-4 grid gap-3">
                            @forelse ($managedGroup['domains'] as $managedDomain)
                                <div class="rounded-lg border border-gray-200 bg-gray-50 p-3 dark:border-white/10 dark:bg-black/20">
                                    <p class="text-sm font-semibold text-gray-950 dark:text-white">{{ $managedDomain->domain_name }}</p>
                                    <p class="text-sm text-gray-600 dark:text-gray-300">
                                        {{ $managedDomain->store?->name ?? 'Unknown store' }} • Lifecycle {{ str($managedDomain->lifecycle_status)->replace('_', ' ')->title() }}
                                    </p>
                                </div>
                            @empty
                                <p class="text-sm text-gray-600 dark:text-gray-300">No managed domains are currently in this support queue.</p>
                            @endforelse
                        </div>
                    </article>
                @endforeach
            </div>
        </x-filament::section>

        <div class="grid gap-6 xl:grid-cols-2">
            <x-filament::section heading="Managed domain queue" description="Use this queue to re-run readiness checks or DNS reprovisioning for Shopindy-managed purchases.">
                <div class="grid gap-4">
                    <div class="grid gap-4 md:grid-cols-3">
                        <article class="rounded-xl border border-gray-200 bg-white p-4 dark:border-white/10 dark:bg-white/5">
                            <p class="text-xs uppercase tracking-[0.14em] text-gray-500 dark:text-gray-400">Total</p>
                            <p class="mt-2 text-sm font-semibold text-gray-950 dark:text-white">{{ $managed['total'] }}</p>
                        </article>
                        <article class="rounded-xl border border-gray-200 bg-white p-4 dark:border-white/10 dark:bg-white/5">
                            <p class="text-xs uppercase tracking-[0.14em] text-gray-500 dark:text-gray-400">Ready</p>
                            <p class="mt-2 text-sm font-semibold text-gray-950 dark:text-white">{{ $managed['ready_count'] }}</p>
                        </article>
                        <article class="rounded-xl border border-gray-200 bg-white p-4 dark:border-white/10 dark:bg-white/5">
                            <p class="text-xs uppercase tracking-[0.14em] text-gray-500 dark:text-gray-400">Eligible for recheck</p>
                            <p class="mt-2 text-sm font-semibold text-gray-950 dark:text-white">{{ $managed['queue_count'] }}</p>
                        </article>
                    </div>

                    <div class="flex flex-wrap gap-3">
                        <x-filament::button type="button" wire:click="dispatchManagedReadinessChecks">
                            Queue managed rechecks
                        </x-filament::button>
                    </div>

                    <div class="grid gap-3">
                        @forelse ($managed_attention as $managedDomain)
                            <article class="rounded-xl border border-gray-200 bg-white p-4 dark:border-white/10 dark:bg-white/5">
                                <div class="flex flex-col gap-3 xl:flex-row xl:items-start xl:justify-between">
                                    <div class="space-y-1">
                                        <p class="text-sm font-semibold text-gray-950 dark:text-white">{{ $managedDomain->domain_name }}</p>
                                        <p class="text-sm text-gray-600 dark:text-gray-300">
                                            {{ $managedDomain->store?->name ?? 'Unknown store' }} • Lifecycle {{ str($managedDomain->lifecycle_status)->replace('_', ' ')->title() }}
                                        </p>
                                        <p class="text-sm text-gray-600 dark:text-gray-300">
                                            {{ $managedDomain->failure_reason ?: ($managedDomain->is_storefront_ready ? 'Storefront ready.' : 'Waiting on readiness checks.') }}
                                        </p>
                                    </div>

                                    <div class="flex flex-wrap gap-2">
                                        <x-filament::button type="button" size="sm" color="gray" outlined wire:click="queueManagedReadinessCheck({{ $managedDomain->id }})">
                                            Recheck
                                        </x-filament::button>

                                        <x-filament::button type="button" size="sm" color="gray" outlined wire:click="queueManagedDnsProvisioning({{ $managedDomain->id }})">
                                            Reprovision DNS
                                        </x-filament::button>
                                    </div>
                                </div>
                            </article>
                        @empty
                            <p class="text-sm text-gray-600 dark:text-gray-300">No managed domains currently require operational attention.</p>
                        @endforelse
                    </div>
                </div>
            </x-filament::section>

            <x-filament::section heading="External domain queue" description="Use this queue to re-run readiness checks for BYO domains that are still pending or have drifted.">
                <div class="grid gap-4">
                    <div class="grid gap-4 md:grid-cols-3">
                        <article class="rounded-xl border border-gray-200 bg-white p-4 dark:border-white/10 dark:bg-white/5">
                            <p class="text-xs uppercase tracking-[0.14em] text-gray-500 dark:text-gray-400">Total</p>
                            <p class="mt-2 text-sm font-semibold text-gray-950 dark:text-white">{{ $external['total'] }}</p>
                        </article>
                        <article class="rounded-xl border border-gray-200 bg-white p-4 dark:border-white/10 dark:bg-white/5">
                            <p class="text-xs uppercase tracking-[0.14em] text-gray-500 dark:text-gray-400">Active</p>
                            <p class="mt-2 text-sm font-semibold text-gray-950 dark:text-white">{{ $external['active_count'] }}</p>
                        </article>
                        <article class="rounded-xl border border-gray-200 bg-white p-4 dark:border-white/10 dark:bg-white/5">
                            <p class="text-xs uppercase tracking-[0.14em] text-gray-500 dark:text-gray-400">Eligible for recheck</p>
                            <p class="mt-2 text-sm font-semibold text-gray-950 dark:text-white">{{ $external['queue_count'] }}</p>
                        </article>
                    </div>

                    <div class="flex flex-wrap gap-3">
                        <x-filament::button type="button" wire:click="dispatchExternalReadinessChecks">
                            Queue external rechecks
                        </x-filament::button>
                    </div>

                    <div class="grid gap-3">
                        @forelse ($external_attention as $storeDomain)
                            <article class="rounded-xl border border-gray-200 bg-white p-4 dark:border-white/10 dark:bg-white/5">
                                <div class="flex flex-col gap-3 xl:flex-row xl:items-start xl:justify-between">
                                    <div class="space-y-1">
                                        <p class="text-sm font-semibold text-gray-950 dark:text-white">{{ $storeDomain->hostname }}</p>
                                        <p class="text-sm text-gray-600 dark:text-gray-300">
                                            {{ $storeDomain->store?->name ?? 'Unknown store' }} • {{ str($storeDomain->status)->replace('_', ' ')->title() }}
                                        </p>
                                    </div>

                                    <div class="flex flex-wrap gap-2">
                                        <x-filament::button type="button" size="sm" color="gray" outlined wire:click="queueExternalReadinessCheck({{ $storeDomain->id }})">
                                            Recheck
                                        </x-filament::button>
                                    </div>
                                </div>
                            </article>
                        @empty
                            <p class="text-sm text-gray-600 dark:text-gray-300">No external domains currently require operational attention.</p>
                        @endforelse
                    </div>
                </div>
            </x-filament::section>
        </div>
    </div>
</x-filament-panels::page>

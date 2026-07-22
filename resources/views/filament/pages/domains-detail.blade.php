@php
    $statusLabel = match ($domain?->status) {
        'active' => 'Active',
        'pending_dns' => 'Verification required',
        'pending_ssl' => 'Provisioning',
        'failed' => 'Failed',
        default => 'Unknown',
    };
    $statusColor = match ($domain?->status) {
        'active' => 'success',
        'pending_dns', 'pending_ssl' => 'warning',
        'failed' => 'danger',
        default => 'gray',
    };
@endphp

<x-filament-panels::page>
    <div class="mx-auto grid max-w-5xl gap-6">
        <x-filament::section heading="Status area" description="Review the source of this domain before changing storefront settings.">
            <div class="grid gap-4 md:grid-cols-2">
                <article class="rounded-xl border border-gray-200 bg-white p-4 dark:border-white/10 dark:bg-white/5">
                    <p class="text-xs uppercase tracking-[0.14em] text-gray-500 dark:text-gray-400">Domain</p>
                    <p class="mt-2 break-all text-sm font-semibold text-gray-950 dark:text-white">{{ $domain?->hostname }}</p>
                    <div class="mt-2 flex flex-wrap gap-2">
                        <x-filament::badge color="gray">
                            {{ $domainSourceContext['label'] ?? $domain?->sourceLabel() }}
                        </x-filament::badge>
                        <x-filament::badge :color="$domain?->is_primary ? 'success' : 'gray'">
                            {{ $domain?->is_primary ? 'Primary' : 'Alias' }}
                        </x-filament::badge>
                    </div>
                </article>

                <article class="rounded-xl border border-gray-200 bg-white p-4 dark:border-white/10 dark:bg-white/5">
                    <p class="text-xs uppercase tracking-[0.14em] text-gray-500 dark:text-gray-400">Current status</p>
                    <div class="mt-2 flex flex-wrap items-center gap-2">
                        <x-filament::badge :color="$statusColor">{{ $statusLabel }}</x-filament::badge>
                        <x-filament::badge :color="$domain?->is_primary ? 'success' : 'gray'">
                            {{ $domain?->is_primary ? 'Primary' : 'Alias' }}
                        </x-filament::badge>
                    </div>
                    <p class="mt-2 text-sm text-gray-600 dark:text-gray-300">
                        {{ $domain?->status === \App\Models\StoreDomain::STATUS_ACTIVE
                            ? 'This domain is active and can be used as the primary storefront domain.'
                            : 'Verification is required before this domain can receive storefront traffic as the primary domain.' }}
                    </p>
                </article>
            </div>
        </x-filament::section>

        <x-filament::section
            :heading="data_get($domainInstructions, 'title', 'Required DNS records')"
            :description="data_get($domainInstructions, 'description')"
        >
            <div class="overflow-x-auto rounded-xl border border-gray-200 bg-white dark:border-white/10 dark:bg-white/5">
                <table class="min-w-full divide-y divide-gray-200 text-sm dark:divide-white/10">
                    <thead class="bg-gray-50 text-left text-xs font-medium uppercase tracking-[0.16em] text-gray-500 dark:bg-white/5 dark:text-gray-400">
                        <tr>
                            <th class="px-4 py-3 font-medium">Type</th>
                            <th class="px-4 py-3 font-medium">Host</th>
                            <th class="px-4 py-3 font-medium">Value / points to</th>
                            <th class="px-4 py-3 font-medium">TTL</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-200 dark:divide-white/10">
                        @foreach (data_get($domainInstructions, 'records', []) as $record)
                            <tr>
                                <td class="px-4 py-3 font-semibold text-gray-950 dark:text-white">{{ $record['type'] }}</td>
                                <td class="px-4 py-3 font-semibold text-gray-950 dark:text-white">{{ $record['host'] }}</td>
                                <td class="px-4 py-3 font-semibold text-gray-950 dark:text-white">{{ $record['value'] }}</td>
                                <td class="px-4 py-3 text-gray-600 dark:text-gray-300">{{ $record['ttl'] }}</td>
                            </tr>
                            <tr>
                                <td colspan="4" class="px-4 py-3 text-xs text-gray-500 dark:text-gray-400">{{ $record['note'] }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </x-filament::section>

        <x-filament::section heading="{{ $domainSourceContext['title'] ?? 'Domain source' }}" description="{{ $domainSourceContext['description'] ?? 'Review where this domain came from and what Shopindy manages for it.' }}">
            <div class="grid gap-4 md:grid-cols-2">
                <article class="rounded-xl border border-gray-200 bg-white p-4 dark:border-white/10 dark:bg-white/5">
                    <p class="text-sm font-semibold text-gray-950 dark:text-white">Source details</p>
                    <p class="mt-2 text-sm leading-6 text-gray-600 dark:text-gray-300">{{ $domainSourceContext['note'] ?? 'Source-aware domain guidance appears here.' }}</p>
                    @if (filled($domainSourceContext['managed_purchase_url'] ?? null))
                        <div class="mt-4">
                            <x-filament::button tag="a" href="{{ $domainSourceContext['managed_purchase_url'] }}" color="gray" outlined>
                                View managed purchase
                            </x-filament::button>
                        </div>
                    @endif
                </article>

                <article class="rounded-xl border border-gray-200 bg-white p-4 dark:border-white/10 dark:bg-white/5">
                    <p class="text-sm font-semibold text-gray-950 dark:text-white">Storefront note</p>
                    <p class="mt-2 text-sm leading-6 text-gray-600 dark:text-gray-300">
                        {{ $domain?->isIdentityDomain()
                            ? 'Identity domains stay attached to the store as the permanent store identity, even when another domain becomes primary.'
                            : 'This page stays focused on source and DNS setup. It does not show transfer, EPP, or renewal controls.' }}
                    </p>
                </article>
            </div>
        </x-filament::section>

        <x-filament::section heading="DNS health" description="Review the host pair, current readiness state, and the last verification timestamp before retrying.">
            <div class="grid gap-4 md:grid-cols-2">
                <article class="rounded-xl border border-gray-200 bg-white p-4 dark:border-white/10 dark:bg-white/5">
                    <p class="text-sm font-semibold text-gray-950 dark:text-white">Current readiness</p>
                    <div class="mt-3 flex flex-wrap gap-2">
                        <x-filament::badge :color="$statusColor">{{ $dnsHealthContext['status_label'] ?? $statusLabel }}</x-filament::badge>
                    </div>
                    <p class="mt-3 text-sm leading-6 text-gray-600 dark:text-gray-300">{{ $dnsHealthContext['status_note'] ?? 'Retry verification after the DNS targets are in place.' }}</p>
                    <p class="mt-2 text-sm text-gray-600 dark:text-gray-300">Last checked: {{ $dnsHealthContext['last_checked'] ?? 'Not available yet' }}</p>
                </article>

                <article class="rounded-xl border border-gray-200 bg-white p-4 dark:border-white/10 dark:bg-white/5">
                    <p class="text-sm font-semibold text-gray-950 dark:text-white">Host pair</p>
                    <dl class="mt-3 grid gap-2 text-sm text-gray-600 dark:text-gray-300">
                        <div class="flex items-center justify-between gap-4">
                            <dt>Primary host</dt>
                            <dd class="font-semibold text-gray-950 dark:text-white">{{ $dnsHealthContext['primary_host'] ?? $domain?->hostname }}</dd>
                        </div>
                        <div class="flex items-center justify-between gap-4">
                            <dt>Companion host</dt>
                            <dd class="font-semibold text-gray-950 dark:text-white">{{ $dnsHealthContext['companion_host'] ?? 'Not required for this host' }}</dd>
                        </div>
                    </dl>
                </article>
            </div>
        </x-filament::section>

        <x-filament::section heading="Support & next steps">
            <div class="grid gap-4 xl:grid-cols-[minmax(0,1fr)_auto] xl:items-center">
                <div class="grid gap-2">
                    <p class="text-sm font-semibold text-gray-950 dark:text-white">
                        {{ $domain?->status === \App\Models\StoreDomain::STATUS_ACTIVE ? 'Verification complete' : 'Verification required' }}
                    </p>
                    <p class="text-sm text-gray-600 dark:text-gray-300">
                        {{ $domain?->status === \App\Models\StoreDomain::STATUS_ACTIVE
                            ? 'This domain is active and ready for primary-domain selection.'
                            : 'Complete the DNS records above, then retry verification to refresh the status.' }}
                    </p>
                    <p class="text-sm text-gray-600 dark:text-gray-300">
                        Last checked: {{ $domain?->updated_at?->format('Y-m-d H:i') ?? 'Not available yet' }}
                    </p>
                </div>

                <div class="flex flex-wrap gap-3">
                    @if ($domain?->type === \App\Models\StoreDomain::TYPE_CUSTOM && $domain?->managed_domain_id === null)
                        <form method="POST" action="{{ route('admin.settings.domains.retry', $domain) }}" class="inline">
                            @csrf
                            <x-filament::button type="submit">
                                Retry verification
                            </x-filament::button>
                        </form>
                    @endif

                    <x-filament::button tag="a" href="{{ url('/admin/settings/domains') }}" color="gray" outlined>
                        Back to Domains
                    </x-filament::button>
                </div>
            </div>
        </x-filament::section>
    </div>
</x-filament-panels::page>

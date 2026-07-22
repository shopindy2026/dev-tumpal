@php
    $statusLabel = static fn (?string $status): string => match ($status) {
        \App\Models\StoreDomain::STATUS_ACTIVE => 'Active',
        \App\Models\StoreDomain::STATUS_PENDING_DNS => 'Verification required',
        \App\Models\StoreDomain::STATUS_PENDING_SSL => 'Provisioning',
        \App\Models\StoreDomain::STATUS_FAILED => 'Failed',
        default => 'Unknown',
    };

    $statusPillClasses = static fn (?string $status): string => match ($status) {
        \App\Models\StoreDomain::STATUS_ACTIVE => 'bg-emerald-50 text-emerald-700 ring-emerald-100 dark:bg-emerald-500/10 dark:text-emerald-300 dark:ring-emerald-500/20',
        \App\Models\StoreDomain::STATUS_PENDING_DNS, \App\Models\StoreDomain::STATUS_PENDING_SSL => 'bg-amber-50 text-amber-700 ring-amber-100 dark:bg-amber-500/10 dark:text-amber-300 dark:ring-amber-500/20',
        \App\Models\StoreDomain::STATUS_FAILED => 'bg-red-50 text-red-700 ring-red-100 dark:bg-red-500/10 dark:text-red-300 dark:ring-red-500/20',
        default => 'bg-gray-50 text-gray-600 ring-gray-200 dark:bg-white/5 dark:text-gray-300 dark:ring-white/10',
    };

    $rolePillClasses = static fn (bool $isPrimary): string => $isPrimary
        ? 'bg-emerald-50 text-emerald-700 ring-emerald-100 dark:bg-emerald-500/10 dark:text-emerald-300 dark:ring-emerald-500/20'
        : 'bg-gray-50 text-gray-600 ring-gray-200 dark:bg-white/5 dark:text-gray-300 dark:ring-white/10';

    $sourceLabel = static function (\App\Models\StoreDomain $domain): string {
        if ($domain->type === \App\Models\StoreDomain::TYPE_IDENTITY) {
            return 'Identity domain';
        }

        return $domain->managed_domain_id !== null ? 'Shopindy domain' : 'External domain';
    };

    $domainSubtext = static function (\App\Models\StoreDomain $domain): string {
        if ($domain->type === \App\Models\StoreDomain::TYPE_IDENTITY) {
            return 'Identity domain';
        }

        return $domain->managed_domain_id !== null ? 'Purchased through Shopindy' : 'Connected external domain';
    };

    $primaryDomainRecord = $primaryDomain ?? $identityDomain;
    $primaryStatus = $primaryDomainRecord?->status;
    $connectedCount = $domains->count();
    $aliasCount = $domains->where('is_primary', false)->count();
    $domainHealthAttentionCount = (int) data_get($merchantRiskSummary ?? [], 'needs_attention', 0);
    $domainHealthHasRenewalFailure = (int) data_get($merchantRiskSummary ?? [], 'renewal_failed', 0) > 0;
    $domainHealthTitle = match (true) {
        $domainHealthAttentionCount === 0 => 'All good',
        $domainHealthHasRenewalFailure => 'Action required',
        default => 'Needs attention',
    };
    $domainHealthDescription = $domainHealthAttentionCount === 0
        ? 'No attention needed'
        : $domainHealthAttentionCount.' '.\Illuminate\Support\Str::plural('attention signal', $domainHealthAttentionCount).' '.($domainHealthAttentionCount === 1 ? 'needs' : 'need').' review';
    $domainHealthIcon = $domainHealthAttentionCount === 0 ? 'heroicon-m-check' : 'heroicon-m-exclamation-triangle';
    $domainHealthShellClasses = match (true) {
        $domainHealthAttentionCount === 0 => 'bg-sky-50 text-slate-700 ring-sky-100 dark:bg-sky-500/10 dark:text-slate-200 dark:ring-sky-500/20',
        $domainHealthHasRenewalFailure => 'bg-red-50 text-red-700 ring-red-100 dark:bg-red-500/10 dark:text-red-300 dark:ring-red-500/20',
        default => 'bg-amber-50 text-amber-700 ring-amber-100 dark:bg-amber-500/10 dark:text-amber-300 dark:ring-amber-500/20',
    };
    $domainHealthBadgeClasses = match (true) {
        $domainHealthAttentionCount === 0 => 'bg-emerald-500 text-white',
        $domainHealthHasRenewalFailure => 'bg-red-500 text-white',
        default => 'bg-amber-500 text-white',
    };
@endphp

<x-filament-panels::page>
    <div class="space-y-6">
        <section class="overflow-hidden rounded-3xl border border-gray-200 bg-white shadow-sm dark:border-white/10 dark:bg-gray-900">
            <div class="grid gap-0 lg:grid-cols-3">
                <article class="flex items-center gap-5 p-6 sm:p-7">
                    <span class="flex h-16 w-16 shrink-0 items-center justify-center rounded-xl bg-emerald-50 text-emerald-700 ring-1 ring-emerald-100 dark:bg-emerald-500/10 dark:text-emerald-300 dark:ring-emerald-500/20">
                        <x-filament::icon icon="heroicon-o-globe-alt" class="h-8 w-8" />
                    </span>
                    <div class="min-w-0">
                        <p class="text-sm font-medium text-gray-600 dark:text-gray-400">Primary domain</p>
                        <h2 class="mt-2 break-all text-xl font-semibold tracking-tight text-gray-950 dark:text-white">
                            {{ $primaryDomainRecord?->hostname ?? 'Not selected yet' }}
                        </h2>
                        <span class="mt-2 inline-flex items-center rounded-md px-2.5 py-1 text-xs font-semibold ring-1 {{ $statusPillClasses($primaryStatus) }}">
                            {{ $statusLabel($primaryStatus) }}
                        </span>
                    </div>
                </article>

                <article class="flex items-center gap-5 border-t border-gray-200 p-6 sm:p-7 lg:border-s lg:border-t-0 dark:border-white/10">
                    <span class="flex h-16 w-16 shrink-0 items-center justify-center rounded-xl ring-1 {{ $domainHealthShellClasses }}">
                        <x-filament::icon icon="heroicon-o-shield-check" class="h-8 w-8" />
                    </span>
                    <div class="min-w-0">
                        <p class="text-sm font-medium text-gray-600 dark:text-gray-400">Domain health</p>
                        <div class="mt-2 flex items-center gap-2">
                            <h2 class="text-xl font-semibold tracking-tight text-gray-950 dark:text-white">{{ $domainHealthTitle }}</h2>
                            <span class="inline-flex h-5 w-5 items-center justify-center rounded-full {{ $domainHealthBadgeClasses }}">
                                <x-filament::icon :icon="$domainHealthIcon" class="h-3.5 w-3.5" />
                            </span>
                        </div>
                        <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">{{ $domainHealthDescription }}</p>
                    </div>
                </article>

                <article class="flex items-center gap-5 border-t border-gray-200 p-6 sm:p-7 lg:border-s lg:border-t-0 dark:border-white/10">
                    <span class="flex h-16 w-16 shrink-0 items-center justify-center rounded-xl bg-violet-50 text-violet-700 ring-1 ring-violet-100 dark:bg-violet-500/10 dark:text-violet-300 dark:ring-violet-500/20">
                        <x-filament::icon icon="heroicon-o-share" class="h-8 w-8" />
                    </span>
                    <div class="min-w-0">
                        <p class="text-sm font-medium text-gray-600 dark:text-gray-400">Connected domains</p>
                        <h2 class="mt-2 text-xl font-semibold tracking-tight text-gray-950 dark:text-white">{{ $connectedCount }}</h2>
                        <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">{{ $aliasCount }} {{ \Illuminate\Support\Str::plural('alias', $aliasCount) }}</p>
                    </div>
                </article>
            </div>
        </section>

        <div class="grid gap-5 lg:grid-cols-3">
            <article class="flex h-full gap-5 rounded-3xl border border-gray-200 bg-white p-5 shadow-sm dark:border-white/10 dark:bg-gray-900">
                <span class="flex h-12 w-12 shrink-0 items-center justify-center rounded-full bg-gray-50 text-gray-600 ring-1 ring-gray-200 dark:bg-white/5 dark:text-gray-300 dark:ring-white/10">
                    <x-filament::icon icon="heroicon-o-user-circle" class="h-6 w-6" />
                </span>
                <div class="flex min-w-0 flex-1 flex-col">
                    <h3 class="text-base font-semibold text-gray-950 dark:text-white">Use your Shopindy identity domain</h3>
                    <p class="mt-2 text-sm leading-6 text-gray-500 dark:text-gray-400">Use your built-in identity domain for your storefront.</p>
                    <div class="mt-5">
                        @if ($identityDomain instanceof \App\Models\StoreDomain && ! $identityDomain->is_primary && $identityDomain->status === \App\Models\StoreDomain::STATUS_ACTIVE)
                            <form method="POST" action="{{ route('admin.settings.domains.set-primary', $identityDomain) }}">
                                @csrf
                                <x-filament::button type="submit" color="gray" outlined size="sm">
                                    Use identity domain
                                </x-filament::button>
                            </form>
                        @else
                            <x-filament::button type="button" color="gray" outlined size="sm" disabled>
                                Use identity domain
                            </x-filament::button>
                        @endif
                    </div>
                </div>
            </article>

            <article class="flex h-full gap-5 rounded-3xl border border-gray-200 bg-white p-5 shadow-sm dark:border-white/10 dark:bg-gray-900">
                <span class="flex h-12 w-12 shrink-0 items-center justify-center rounded-full bg-amber-50 text-amber-700 ring-1 ring-amber-100 dark:bg-amber-500/10 dark:text-amber-300 dark:ring-amber-500/20">
                    <x-filament::icon icon="heroicon-o-shopping-bag" class="h-6 w-6" />
                </span>
                <div class="flex min-w-0 flex-1 flex-col">
                    <h3 class="text-base font-semibold text-gray-950 dark:text-white">Buy a domain from Shopindy</h3>
                    <p class="mt-2 text-sm leading-6 text-gray-500 dark:text-gray-400">Find and buy the perfect domain for your store.</p>
                    <div class="mt-5">
                        <x-filament::button tag="a" href="{{ url('/admin/settings/domains/buy') }}" size="sm">
                            Browse domains
                        </x-filament::button>
                    </div>
                </div>
            </article>

            <article class="flex h-full gap-5 rounded-3xl border border-gray-200 bg-white p-5 shadow-sm dark:border-white/10 dark:bg-gray-900">
                <span class="flex h-12 w-12 shrink-0 items-center justify-center rounded-full bg-gray-50 text-gray-600 ring-1 ring-gray-200 dark:bg-white/5 dark:text-gray-300 dark:ring-white/10">
                    <x-filament::icon icon="heroicon-o-globe-alt" class="h-6 w-6" />
                </span>
                <div class="flex min-w-0 flex-1 flex-col">
                    <h3 class="text-base font-semibold text-gray-950 dark:text-white">Connect a domain you already own</h3>
                    <p class="mt-2 text-sm leading-6 text-gray-500 dark:text-gray-400">Connect your existing domain and manage DNS.</p>
                    <div class="mt-5">
                        <x-filament::button tag="a" href="{{ url('/admin/settings/domains/add') }}" color="gray" outlined size="sm">
                            Connect domain
                        </x-filament::button>
                    </div>
                </div>
            </article>
        </div>

        <div class="flex items-start gap-3 rounded-2xl border border-gray-200 bg-white px-5 py-3 text-sm text-gray-600 shadow-sm dark:border-white/10 dark:bg-gray-900 dark:text-gray-300">
            <span class="mt-0.5 flex h-6 w-6 shrink-0 items-center justify-center rounded-full bg-gray-100 text-gray-600 dark:bg-white/10 dark:text-gray-300">
                <x-filament::icon icon="heroicon-m-information-circle" class="h-4 w-4" />
            </span>
            <p>Your identity domain remains attached to the store, while active custom domains and aliases redirect to the current primary storefront domain.</p>
        </div>

        <section class="overflow-hidden rounded-3xl border border-gray-200 bg-white shadow-sm dark:border-white/10 dark:bg-gray-900">
            <div class="border-b border-gray-200 px-5 py-4 sm:px-6 dark:border-white/10">
                <div class="flex flex-col gap-1 sm:flex-row sm:items-center sm:justify-between">
                    <h2 class="text-lg font-semibold tracking-tight text-gray-950 dark:text-white">Connected domains</h2>
                    <p class="text-sm text-gray-500 dark:text-gray-400">{{ $connectedCount }} connected, {{ $aliasCount }} alias</p>
                </div>
            </div>

            @if ($domains->isNotEmpty())
                <div class="overflow-x-auto">
                    <table class="w-full min-w-[1080px] text-sm">
                        <thead class="border-b border-gray-200 bg-gray-50/70 text-left text-xs font-medium text-gray-500 dark:border-white/10 dark:bg-white/5 dark:text-gray-400">
                            <tr>
                                <th class="px-5 py-3 font-medium">Domain</th>
                                <th class="px-5 py-3 font-medium">Source</th>
                                <th class="px-5 py-3 font-medium">Status</th>
                                <th class="px-5 py-3 font-medium">Role</th>
                                <th class="px-5 py-3 font-medium">Last updated</th>
                                <th class="px-5 py-3 font-medium">Actions</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-200 dark:divide-white/10">
                            @foreach ($domains as $domain)
                                <tr>
                                    <td class="px-5 py-5 align-middle">
                                        <div class="flex items-center gap-4">
                                            <span @class([
                                                'flex h-11 w-11 shrink-0 items-center justify-center rounded-xl ring-1',
                                                'bg-emerald-50 text-emerald-700 ring-emerald-100 dark:bg-emerald-500/10 dark:text-emerald-300 dark:ring-emerald-500/20' => $domain->status === \App\Models\StoreDomain::STATUS_ACTIVE,
                                                'bg-amber-50 text-amber-700 ring-amber-100 dark:bg-amber-500/10 dark:text-amber-300 dark:ring-amber-500/20' => $domain->status !== \App\Models\StoreDomain::STATUS_ACTIVE,
                                            ])>
                                                <x-filament::icon icon="heroicon-o-globe-alt" class="h-6 w-6" />
                                            </span>
                                            <div class="min-w-0">
                                                <p class="break-all font-semibold text-gray-950 dark:text-white">{{ $domain->hostname }}</p>
                                                <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">{{ $domainSubtext($domain) }}</p>
                                            </div>
                                        </div>
                                    </td>
                                    <td class="px-5 py-5 align-middle">
                                        <span class="inline-flex items-center rounded-md bg-gray-50 px-2.5 py-1 text-xs font-medium text-gray-600 ring-1 ring-gray-200 dark:bg-white/5 dark:text-gray-300 dark:ring-white/10">
                                            {{ $sourceLabel($domain) }}
                                        </span>
                                    </td>
                                    <td class="px-5 py-5 align-middle">
                                        <span class="inline-flex items-center rounded-md px-2.5 py-1 text-xs font-semibold ring-1 {{ $statusPillClasses($domain->status) }}">
                                            {{ $statusLabel($domain->status) }}
                                        </span>
                                    </td>
                                    <td class="px-5 py-5 align-middle">
                                        <span class="inline-flex items-center rounded-md px-2.5 py-1 text-xs font-semibold ring-1 {{ $rolePillClasses((bool) $domain->is_primary) }}">
                                            {{ $domain->is_primary ? 'Primary' : 'Alias' }}
                                        </span>
                                    </td>
                                    <td class="px-5 py-5 align-middle text-gray-600 dark:text-gray-300">
                                        {{ $domain->updated_at?->format('Y-m-d H:i') ?? 'Not available yet' }}
                                    </td>
                                    <td class="px-5 py-5 align-middle">
                                        <div class="flex flex-wrap items-center gap-2">
                                            <x-filament::button tag="a" href="{{ url('/admin/settings/domains/'.$domain->id) }}" size="sm" color="gray" outlined>
                                                View details
                                            </x-filament::button>

                                            @if ($domain->managed_domain_id !== null)
                                                <x-filament::button tag="a" href="{{ url('/admin/settings/domains/managed/'.$domain->managed_domain_id) }}" size="sm" color="gray" outlined>
                                                    View purchase
                                                </x-filament::button>
                                            @endif

                                            @if ($domain->status === \App\Models\StoreDomain::STATUS_ACTIVE && ! $domain->is_primary)
                                                <form method="POST" action="{{ route('admin.settings.domains.set-primary', $domain) }}" class="inline">
                                                    @csrf
                                                    <x-filament::button type="submit" size="sm" color="gray" outlined>
                                                        Set primary
                                                    </x-filament::button>
                                                </form>
                                            @endif

                                            @if ($domain->type === \App\Models\StoreDomain::TYPE_CUSTOM && $domain->managed_domain_id === null)
                                                @if (in_array($domain->status, [
                                                    \App\Models\StoreDomain::STATUS_PENDING_DNS,
                                                    \App\Models\StoreDomain::STATUS_PENDING_SSL,
                                                ], true))
                                                    <form method="POST" action="{{ route('admin.settings.domains.retry', $domain) }}" class="inline">
                                                        @csrf
                                                        <x-filament::button type="submit" size="sm" color="gray" outlined>
                                                            Retry verification
                                                        </x-filament::button>
                                                    </form>
                                                @endif

                                                <form method="POST" action="{{ route('admin.settings.domains.destroy', $domain) }}" class="inline">
                                                    @csrf
                                                    @method('DELETE')
                                                    <x-filament::button type="submit" size="sm" color="danger" outlined>
                                                        Remove
                                                    </x-filament::button>
                                                </form>
                                            @endif

                                            <a href="{{ url('/admin/settings/domains/'.$domain->id) }}" class="inline-flex h-9 w-9 items-center justify-center rounded-lg border border-gray-200 bg-white text-gray-500 transition hover:bg-gray-50 hover:text-gray-700 dark:border-white/10 dark:bg-gray-900 dark:text-gray-400 dark:hover:bg-white/5 dark:hover:text-gray-200" aria-label="More actions for {{ $domain->hostname }}">
                                                <x-filament::icon icon="heroicon-m-ellipsis-horizontal" class="h-5 w-5" />
                                            </a>
                                        </div>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @else
                <div class="p-8 text-center">
                    <p class="font-semibold text-gray-950 dark:text-white">No connected domains yet</p>
                    <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">Add a domain to start routing customers to your storefront.</p>
                </div>
            @endif
        </section>
    </div>
</x-filament-panels::page>

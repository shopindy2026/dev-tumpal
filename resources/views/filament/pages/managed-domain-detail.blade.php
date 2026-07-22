<x-filament-panels::page>
    <div class="mx-auto grid max-w-5xl gap-6">
        <x-filament::section heading="Lifecycle snapshot" description="Review the current managed-domain state before taking the next step.">
            <div class="grid gap-4 md:grid-cols-2 xl:grid-cols-3">
                <article class="rounded-xl border border-gray-200 bg-white p-4 dark:border-white/10 dark:bg-white/5">
                    <p class="text-xs uppercase tracking-[0.14em] text-gray-500 dark:text-gray-400">Domain</p>
                    <p class="mt-2 break-all text-sm font-semibold text-gray-950 dark:text-white">{{ $managedDomain?->domain_name }}</p>
                    <p class="mt-2 text-sm text-gray-600 dark:text-gray-300">Shopindy-managed domain</p>
                </article>

                <article class="rounded-xl border border-gray-200 bg-white p-4 dark:border-white/10 dark:bg-white/5">
                    <p class="text-xs uppercase tracking-[0.14em] text-gray-500 dark:text-gray-400">Lifecycle</p>
                    <div class="mt-2 flex flex-wrap items-center gap-2">
                        <x-filament::badge :color="$lifecycleColor">{{ $lifecycleLabel }}</x-filament::badge>
                        <x-filament::badge :color="$expiryColor">{{ $expiryLabel }}</x-filament::badge>
                    </div>
                    <p class="mt-2 text-sm text-gray-600 dark:text-gray-300">
                        {{ $managedDomain?->is_storefront_ready ? 'This domain is storefront-ready and linked into the live storefront routing table.' : 'This domain is still moving through provisioning, renewal, or recovery work.' }}
                    </p>
                </article>

                <article class="rounded-xl border border-gray-200 bg-white p-4 dark:border-white/10 dark:bg-white/5">
                    <p class="text-xs uppercase tracking-[0.14em] text-gray-500 dark:text-gray-400">Last sync</p>
                    <p class="mt-2 text-sm font-semibold text-gray-950 dark:text-white">{{ $managedDomain?->last_synced_at?->format('Y-m-d H:i') ?? 'Not available yet' }}</p>
                    <p class="mt-2 text-sm text-gray-600 dark:text-gray-300">Keep this status in sync with the registrar before making storefront changes.</p>
                </article>
            </div>
        </x-filament::section>

        <x-filament::section heading="Alerts & notifications" description="Keep the current alert state and the most recent merchant notification in view while you manage this domain.">
            <div class="grid gap-4 md:grid-cols-2">
                <article class="rounded-xl border border-gray-200 bg-white p-4 dark:border-white/10 dark:bg-white/5">
                    <div class="flex items-center justify-between gap-3">
                        <p class="text-sm font-semibold text-gray-950 dark:text-white">Current alert state</p>
                        <x-filament::badge :color="$alertContext['state_color']">{{ $alertContext['state_label'] }}</x-filament::badge>
                    </div>

                    <p class="mt-3 text-sm leading-6 text-gray-600 dark:text-gray-300">{{ $alertContext['state_description'] }}</p>

                    <div class="mt-4 flex flex-wrap gap-2">
                        <x-filament::badge color="gray">{{ $alertContext['lifecycle_notifications'] }}</x-filament::badge>
                        <x-filament::badge color="gray">{{ $alertContext['dns_notifications'] }}</x-filament::badge>
                    </div>
                </article>

                <article class="rounded-xl border border-gray-200 bg-white p-4 dark:border-white/10 dark:bg-white/5">
                    <div class="flex items-center justify-between gap-3">
                        <p class="text-sm font-semibold text-gray-950 dark:text-white">Last notification sent</p>
                        @if ($alertContext['last_notification_present'])
                            <x-filament::badge color="gray">{{ $alertContext['last_notification_status_label'] }}</x-filament::badge>
                        @endif
                    </div>

                    @if ($alertContext['last_notification_present'])
                        <div class="mt-3 grid gap-2 text-sm text-gray-600 dark:text-gray-300">
                            <p class="font-semibold text-gray-950 dark:text-white">{{ $alertContext['last_notification_label'] }}</p>
                            <p class="text-sm leading-6">{{ $alertContext['last_notification_subject'] }}</p>
                            <p class="text-sm leading-6">{{ $alertContext['last_notification_body'] }}</p>
                            <p class="text-sm leading-6">Sent at: {{ $alertContext['last_notification_at'] }}</p>
                        </div>
                    @else
                        <p class="mt-3 text-sm leading-6 text-gray-600 dark:text-gray-300">No merchant notification has been sent yet.</p>
                    @endif
                </article>
            </div>
        </x-filament::section>

        <x-filament::section heading="DNS & readiness operations" description="Inspect the managed DNS contract, reconcile storefront defaults, and manage DNS records for this Shopindy-managed domain.">
            <div class="grid gap-4 md:grid-cols-2">
                <article class="rounded-xl border border-gray-200 bg-white p-4 dark:border-white/10 dark:bg-white/5">
                    <div class="flex items-center justify-between gap-3">
                        <p class="text-sm font-semibold text-gray-950 dark:text-white">Current readiness</p>
                        <x-filament::badge :color="$dnsOperationsContext['readiness_color']">{{ $dnsOperationsContext['readiness_label'] }}</x-filament::badge>
                    </div>

                    <div class="mt-3 grid gap-2 text-sm text-gray-600 dark:text-gray-300">
                        <p>Storefront hostname: <span class="font-semibold text-gray-950 dark:text-white">{{ $dnsOperationsContext['storefront_hostname'] }}</span></p>
                        <p>Last checked: <span class="font-semibold text-gray-950 dark:text-white">{{ $dnsOperationsContext['last_checked'] }}</span></p>
                        <p class="leading-6">{{ $dnsOperationsContext['readiness_note'] }}</p>
                    </div>

                    <div class="mt-4 flex flex-wrap gap-2">
                        @if ($dnsOperationsContext['can_recheck'])
                            <x-filament::button type="button" size="sm" color="gray" outlined wire:click="queueReadinessRecheck">
                                Recheck readiness
                            </x-filament::button>
                        @endif

                        @if ($dnsOperationsContext['can_reprovision'])
                            <x-filament::button type="button" size="sm" color="gray" outlined wire:click="queueDnsReprovision">
                                Reprovision DNS
                            </x-filament::button>
                        @endif

                        @if ($dnsOperationsContext['dns_editor_available'])
                            <x-filament::button type="button" size="sm" color="gray" outlined wire:click="resetStorefrontDnsDefaults">
                                Reset storefront defaults
                            </x-filament::button>
                        @endif
                    </div>
                </article>

                <article class="rounded-xl border border-gray-200 bg-white p-4 dark:border-white/10 dark:bg-white/5">
                    <p class="text-sm font-semibold text-gray-950 dark:text-white">Storefront defaults</p>
                    <div class="mt-3 grid gap-3">
                        @forelse ($dnsOperationsContext['storefront_defaults'] as $record)
                            <div class="rounded-xl border border-gray-200 bg-gray-50/80 p-3 dark:border-white/10 dark:bg-white/10">
                                <div class="grid gap-2 md:grid-cols-4">
                                    <div>
                                        <p class="text-xs uppercase tracking-[0.14em] text-gray-500 dark:text-gray-400">Type</p>
                                        <p class="mt-1 text-sm font-semibold text-gray-950 dark:text-white">{{ $record['type'] }}</p>
                                    </div>
                                    <div>
                                        <p class="text-xs uppercase tracking-[0.14em] text-gray-500 dark:text-gray-400">Host</p>
                                        <p class="mt-1 text-sm font-semibold text-gray-950 dark:text-white">{{ $record['host'] }}</p>
                                    </div>
                                    <div>
                                        <p class="text-xs uppercase tracking-[0.14em] text-gray-500 dark:text-gray-400">Value</p>
                                        <p class="mt-1 break-all text-sm font-semibold text-gray-950 dark:text-white">{{ $record['value'] }}</p>
                                    </div>
                                    <div>
                                        <p class="text-xs uppercase tracking-[0.14em] text-gray-500 dark:text-gray-400">Status</p>
                                        <div class="mt-1">
                                            @if ($record['is_satisfied'])
                                                <x-filament::badge color="success">Ready</x-filament::badge>
                                            @elseif ($record['is_drifted'])
                                                <x-filament::badge color="danger">Drifted</x-filament::badge>
                                            @else
                                                <x-filament::badge color="warning">Missing</x-filament::badge>
                                            @endif
                                        </div>
                                    </div>
                                </div>
                                <p class="mt-3 text-sm text-gray-600 dark:text-gray-300">{{ $record['note'] }}</p>
                            </div>
                        @empty
                            <p class="text-sm text-gray-600 dark:text-gray-300">Domain infrastructure targets are not configured yet.</p>
                        @endforelse
                    </div>
                </article>
            </div>

            <div class="mt-6 grid gap-4 xl:grid-cols-[minmax(0,1.45fr)_minmax(320px,0.95fr)]">
                <article class="rounded-xl border border-gray-200 bg-white p-4 dark:border-white/10 dark:bg-white/5">
                    <div class="flex items-center justify-between gap-3">
                        <div>
                            <p class="text-sm font-semibold text-gray-950 dark:text-white">DNS records</p>
                            <p class="mt-1 text-sm text-gray-600 dark:text-gray-300">Manage ResellerCamp-hosted DNS records for this purchased domain.</p>
                        </div>
                        @if (! $dnsOperationsContext['dns_editor_available'] && filled($dnsOperationsContext['dns_editor_unavailable_reason']))
                            <x-filament::badge color="warning">Unavailable</x-filament::badge>
                        @endif
                    </div>

                    @if (! $dnsOperationsContext['dns_editor_available'] && filled($dnsOperationsContext['dns_editor_unavailable_reason']))
                        <div class="mt-4 rounded-xl border border-warning-200 bg-warning-50/80 p-4 text-sm text-warning-800 dark:border-warning-500/30 dark:bg-warning-500/10 dark:text-warning-200">
                            {{ $dnsOperationsContext['dns_editor_unavailable_reason'] }}
                        </div>
                    @endif

                    <div class="mt-4 overflow-hidden rounded-xl border border-gray-200 dark:border-white/10">
                        <div class="overflow-x-auto">
                            <table class="min-w-full divide-y divide-gray-200 text-sm dark:divide-white/10">
                                <thead class="bg-gray-50 dark:bg-white/5">
                                    <tr class="text-left text-xs uppercase tracking-[0.14em] text-gray-500 dark:text-gray-400">
                                        <th class="px-4 py-3">Host</th>
                                        <th class="px-4 py-3">Type</th>
                                        <th class="px-4 py-3">Value</th>
                                        <th class="px-4 py-3">Source</th>
                                        <th class="px-4 py-3 text-right">Actions</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-gray-200 bg-white dark:divide-white/10 dark:bg-transparent">
                                    @forelse ($dnsOperationsContext['dns_records'] as $record)
                                        <tr>
                                            <td class="px-4 py-3 font-semibold text-gray-950 dark:text-white">{{ $record['host'] }}</td>
                                            <td class="px-4 py-3 text-gray-600 dark:text-gray-300">{{ $record['type'] }}</td>
                                            <td class="px-4 py-3 break-all text-gray-600 dark:text-gray-300">{{ $record['value'] }}</td>
                                            <td class="px-4 py-3">
                                                <div class="flex flex-wrap gap-2">
                                                    <x-filament::badge :color="$record['is_storefront_default'] ? 'success' : ($record['is_drifted_from_default'] ? 'danger' : 'gray')">
                                                        {{ $record['source_label'] }}
                                                    </x-filament::badge>
                                                    @if ($record['is_drifted_from_default'])
                                                        <x-filament::badge color="warning">Drifted from default</x-filament::badge>
                                                    @endif
                                                </div>
                                            </td>
                                            <td class="px-4 py-3">
                                                <div class="flex justify-end gap-2">
                                                    <x-filament::button type="button" size="xs" color="gray" outlined wire:click="editDnsRecord({{ $record['line'] }})">
                                                        Edit
                                                    </x-filament::button>
                                                    <x-filament::button type="button" size="xs" color="danger" outlined wire:click="requestDeleteDnsRecord({{ $record['line'] }})">
                                                        Delete
                                                    </x-filament::button>
                                                </div>
                                            </td>
                                        </tr>
                                    @empty
                                        <tr>
                                            <td colspan="5" class="px-4 py-6 text-center text-sm text-gray-600 dark:text-gray-300">
                                                No DNS records are available yet.
                                            </td>
                                        </tr>
                                    @endforelse
                                </tbody>
                            </table>
                        </div>
                    </div>
                </article>

                <article class="rounded-xl border border-gray-200 bg-white p-4 dark:border-white/10 dark:bg-white/5">
                    <div class="flex items-center justify-between gap-3">
                        <div>
                            <p class="text-sm font-semibold text-gray-950 dark:text-white">{{ filled($dnsEditorForm['line'] ?? null) ? 'Edit DNS record' : 'Add DNS record' }}</p>
                            <p class="mt-1 text-sm text-gray-600 dark:text-gray-300">Support the same practical record types Shopify exposes for managed domains.</p>
                        </div>
                        @if (filled($dnsEditorForm['line'] ?? null))
                            <x-filament::button type="button" size="sm" color="gray" outlined wire:click="clearDnsEditorForm">
                                Clear
                            </x-filament::button>
                        @endif
                    </div>

                    <div class="mt-4 grid gap-4">
                        <div class="grid gap-4 md:grid-cols-2">
                            <label class="space-y-2">
                                <span class="text-sm font-semibold text-gray-950 dark:text-white">Host</span>
                                <x-filament::input.wrapper>
                                    <x-filament::input type="text" wire:model.defer="dnsEditorForm.name" placeholder="@, www, mail" />
                                </x-filament::input.wrapper>
                                <p class="text-xs text-gray-500 dark:text-gray-400">Use `@` for apex or a relative hostname such as `www` or `mail`.</p>
                                @error('dnsEditorForm.name')
                                    <p class="text-sm text-danger-600 dark:text-danger-400">{{ $message }}</p>
                                @enderror
                            </label>

                            <label class="space-y-2">
                                <span class="text-sm font-semibold text-gray-950 dark:text-white">Type</span>
                                <x-filament::input.wrapper>
                                    <x-filament::input.select wire:model.defer="dnsEditorForm.type">
                                        @foreach (['A', 'AAAA', 'CNAME', 'MX', 'TXT', 'SRV'] as $recordType)
                                            <option value="{{ $recordType }}">{{ $recordType }}</option>
                                        @endforeach
                                    </x-filament::input.select>
                                </x-filament::input.wrapper>
                                @error('dnsEditorForm.type')
                                    <p class="text-sm text-danger-600 dark:text-danger-400">{{ $message }}</p>
                                @enderror
                            </label>
                        </div>

                        <div class="grid gap-4 md:grid-cols-2">
                            <label class="space-y-2">
                                <span class="text-sm font-semibold text-gray-950 dark:text-white">Value</span>
                                <x-filament::input.wrapper>
                                    <x-filament::input type="text" wire:model.defer="dnsEditorForm.value" placeholder="203.0.113.10 or mail.example.com" />
                                </x-filament::input.wrapper>
                                @error('dnsEditorForm.value')
                                    <p class="text-sm text-danger-600 dark:text-danger-400">{{ $message }}</p>
                                @enderror
                            </label>
                        </div>

                        <div class="grid gap-4 md:grid-cols-3">
                            <label class="space-y-2">
                                <span class="text-sm font-semibold text-gray-950 dark:text-white">Priority</span>
                                <x-filament::input.wrapper>
                                    <x-filament::input type="number" min="0" wire:model.defer="dnsEditorForm.priority" />
                                </x-filament::input.wrapper>
                                @error('dnsEditorForm.priority')
                                    <p class="text-sm text-danger-600 dark:text-danger-400">{{ $message }}</p>
                                @enderror
                            </label>

                            <label class="space-y-2">
                                <span class="text-sm font-semibold text-gray-950 dark:text-white">Weight</span>
                                <x-filament::input.wrapper>
                                    <x-filament::input type="number" min="0" wire:model.defer="dnsEditorForm.weight" />
                                </x-filament::input.wrapper>
                                @error('dnsEditorForm.weight')
                                    <p class="text-sm text-danger-600 dark:text-danger-400">{{ $message }}</p>
                                @enderror
                            </label>

                            <label class="space-y-2">
                                <span class="text-sm font-semibold text-gray-950 dark:text-white">Port / target</span>
                                <div class="grid gap-2">
                                    <x-filament::input.wrapper>
                                        <x-filament::input type="number" min="0" wire:model.defer="dnsEditorForm.port" placeholder="Port" />
                                    </x-filament::input.wrapper>
                                    <x-filament::input.wrapper>
                                        <x-filament::input type="text" wire:model.defer="dnsEditorForm.target" placeholder="Target hostname" />
                                    </x-filament::input.wrapper>
                                </div>
                                @error('dnsEditorForm.port')
                                    <p class="text-sm text-danger-600 dark:text-danger-400">{{ $message }}</p>
                                @enderror
                                @error('dnsEditorForm.target')
                                    <p class="text-sm text-danger-600 dark:text-danger-400">{{ $message }}</p>
                                @enderror
                            </label>
                        </div>

                        <label class="space-y-2 rounded-xl border border-warning-200 bg-warning-50/70 p-4 dark:border-warning-500/20 dark:bg-warning-500/10">
                            <div class="flex items-start gap-3">
                                <input type="checkbox" wire:model.defer="acknowledgeDnsRisk" class="mt-1 rounded border-gray-300 text-primary-600 focus:ring-primary-500" />
                                <div class="space-y-1">
                                    <p class="text-sm font-semibold text-warning-900 dark:text-warning-100">Storefront-critical changes require acknowledgement</p>
                                    <p class="text-sm text-warning-800 dark:text-warning-200">Editing apex `A/AAAA` or `www` `CNAME` records can interrupt storefront access. Shopindy can reset the defaults later if needed.</p>
                                </div>
                            </div>
                            @error('acknowledgeDnsRisk')
                                <p class="text-sm text-danger-600 dark:text-danger-400">{{ $message }}</p>
                            @enderror
                        </label>

                        <div class="flex flex-wrap gap-2">
                            <x-filament::button type="button" wire:click="saveDnsRecord">
                                {{ filled($dnsEditorForm['line'] ?? null) ? 'Save DNS record' : 'Add DNS record' }}
                            </x-filament::button>
                            <x-filament::button type="button" color="gray" outlined wire:click="clearDnsEditorForm">
                                Reset form
                            </x-filament::button>
                        </div>

                        @if ($pendingDnsDeleteLine)
                            <div class="rounded-xl border border-danger-200 bg-danger-50/80 p-4 dark:border-danger-500/20 dark:bg-danger-500/10">
                                <p class="text-sm font-semibold text-danger-900 dark:text-danger-100">Confirm storefront-critical deletion</p>
                                <p class="mt-2 text-sm text-danger-800 dark:text-danger-200">Deleting this storefront record may break apex or `www` access until the defaults are restored.</p>
                                <label class="mt-4 flex items-start gap-3">
                                    <input type="checkbox" wire:model.defer="acknowledgeDnsDeleteRisk" class="mt-1 rounded border-gray-300 text-danger-600 focus:ring-danger-500" />
                                    <span class="text-sm text-danger-800 dark:text-danger-200">I understand this may interrupt storefront access for the domain.</span>
                                </label>
                                @error('acknowledgeDnsDeleteRisk')
                                    <p class="mt-2 text-sm text-danger-600 dark:text-danger-400">{{ $message }}</p>
                                @enderror
                                <div class="mt-4 flex flex-wrap gap-2">
                                    <x-filament::button type="button" color="danger" wire:click="confirmDeleteDnsRecord">
                                        Delete record
                                    </x-filament::button>
                                    <x-filament::button type="button" color="gray" outlined wire:click="cancelDeleteDnsRecord">
                                        Cancel
                                    </x-filament::button>
                                </div>
                            </div>
                        @endif
                    </div>
                </article>
            </div>
        </x-filament::section>

        <x-filament::section heading="Renewal & recovery" description="Use this section to understand timing, restoration windows, and recent renewal attempts.">
            <div class="grid gap-4 md:grid-cols-2">
                <article class="rounded-xl border border-gray-200 bg-white p-4 dark:border-white/10 dark:bg-white/5">
                    <div class="grid gap-3">
                        <div class="flex items-center justify-between gap-3">
                            <p class="text-sm font-semibold text-gray-950 dark:text-white">Renewal timing</p>
                            <x-filament::badge color="gray">{{ $renewalContext['auto_renew_label'] }}</x-filament::badge>
                        </div>
                        <dl class="grid gap-2 text-sm text-gray-600 dark:text-gray-300">
                            <div class="flex items-center justify-between gap-4">
                                <dt>Renewal due</dt>
                                <dd class="font-semibold text-gray-950 dark:text-white">{{ $renewalContext['renewal_due_at'] }}</dd>
                            </div>
                            <div class="flex items-center justify-between gap-4">
                                <dt>Billing period ends</dt>
                                <dd class="font-semibold text-gray-950 dark:text-white">{{ $renewalContext['period_end_at'] }}</dd>
                            </div>
                            <div class="flex items-center justify-between gap-4">
                                <dt>Last renewed</dt>
                                <dd class="font-semibold text-gray-950 dark:text-white">{{ $renewalContext['last_renewed_at'] }}</dd>
                            </div>
                            <div class="flex items-center justify-between gap-4">
                                <dt>Last renewal failed</dt>
                                <dd class="font-semibold text-gray-950 dark:text-white">{{ $renewalContext['last_renewal_failed_at'] }}</dd>
                            </div>
                        </dl>
                    </div>
                </article>

                <article class="rounded-xl border border-gray-200 bg-white p-4 dark:border-white/10 dark:bg-white/5">
                    <p class="text-sm font-semibold text-gray-950 dark:text-white">Recovery guidance</p>
                    <div class="mt-3 grid gap-2 text-sm text-gray-600 dark:text-gray-300">
                        <p>Grace ends: <span class="font-semibold text-gray-950 dark:text-white">{{ $renewalContext['grace_period_ends_at'] }}</span></p>
                        <p>Redemption ends: <span class="font-semibold text-gray-950 dark:text-white">{{ $renewalContext['redemption_ends_at'] }}</span></p>
                        <p class="text-sm leading-6">{{ $renewalContext['next_action'] }}</p>
                    </div>
                    <div class="mt-4 flex flex-wrap gap-2">
                        <x-filament::button type="button" size="sm" color="gray" outlined wire:click="toggleAutoRenew">
                            {{ $renewalContext['auto_renew_action_label'] }}
                        </x-filament::button>

                        @if ($renewalContext['show_renew_now'])
                            @if (filled($renewalContext['renew_now_href']))
                                <x-filament::button tag="a" href="{{ $renewalContext['renew_now_href'] }}" size="sm" target="_blank">
                                    Renew now
                                </x-filament::button>
                            @else
                                <x-filament::button type="button" size="sm" wire:click="startRenewal">
                                    Renew now
                                </x-filament::button>
                            @endif
                        @endif

                        @if ($renewalContext['show_retry_renewal'])
                            @if (filled($renewalContext['retry_renewal_href']))
                                <x-filament::button tag="a" href="{{ $renewalContext['retry_renewal_href'] }}" target="_blank" size="sm" color="gray" outlined>
                                    Retry renewal
                                </x-filament::button>
                            @else
                                <x-filament::button type="button" size="sm" color="gray" outlined wire:click="startRenewal">
                                    Retry renewal
                                </x-filament::button>
                            @endif
                        @endif

                        @if ($renewalContext['show_restore_domain'])
                            @if (filled($renewalContext['restore_domain_href']))
                                <x-filament::button tag="a" href="{{ $renewalContext['restore_domain_href'] }}" target="_blank" size="sm" color="gray" outlined>
                                    Restore domain
                                </x-filament::button>
                            @else
                                <x-filament::button type="button" size="sm" color="gray" outlined wire:click="startRestore">
                                    Restore domain
                                </x-filament::button>
                            @endif
                        @endif
                    </div>
                </article>
            </div>
        </x-filament::section>

        <x-filament::section heading="Latest billing & order information" description="Use these values to understand the latest renewal or recovery charge before contacting support.">
            <div class="grid gap-4 md:grid-cols-2">
                <article class="rounded-xl border border-gray-200 bg-white p-4 dark:border-white/10 dark:bg-white/5">
                    <dl class="grid gap-2 text-sm text-gray-600 dark:text-gray-300">
                        <div class="flex items-center justify-between gap-4">
                            <dt>Billing status</dt>
                            <dd class="font-semibold text-gray-950 dark:text-white">{{ $billingContext['billing_status'] }}</dd>
                        </div>
                        <div class="flex items-center justify-between gap-4">
                            <dt>Reminder status</dt>
                            <dd class="font-semibold text-gray-950 dark:text-white">{{ $billingContext['reminder_status'] }}</dd>
                        </div>
                        <div class="flex items-center justify-between gap-4">
                            <dt>Retry count</dt>
                            <dd class="font-semibold text-gray-950 dark:text-white">{{ $billingContext['retry_count'] }}</dd>
                        </div>
                    </dl>
                </article>

                <article class="rounded-xl border border-gray-200 bg-white p-4 dark:border-white/10 dark:bg-white/5">
                    <dl class="grid gap-2 text-sm text-gray-600 dark:text-gray-300">
                        <div class="flex items-center justify-between gap-4">
                            <dt>Order type</dt>
                            <dd class="font-semibold text-gray-950 dark:text-white">{{ $billingContext['order_type'] }}</dd>
                        </div>
                        <div class="flex items-center justify-between gap-4">
                            <dt>Order status</dt>
                            <dd class="font-semibold text-gray-950 dark:text-white">{{ $billingContext['order_status'] }}</dd>
                        </div>
                        <div class="flex items-center justify-between gap-4">
                            <dt>Payment status</dt>
                            <dd class="font-semibold text-gray-950 dark:text-white">{{ $billingContext['payment_status'] }}</dd>
                        </div>
                        <div class="flex items-center justify-between gap-4">
                            <dt>Amount</dt>
                            <dd class="font-semibold text-gray-950 dark:text-white">{{ $billingContext['amount'] }}</dd>
                        </div>
                        <div class="flex items-center justify-between gap-4">
                            <dt>Due at</dt>
                            <dd class="font-semibold text-gray-950 dark:text-white">{{ $billingContext['due_at'] }}</dd>
                        </div>
                    </dl>
                </article>
            </div>
        </x-filament::section>

        <x-filament::section heading="Registrar details" description="Surface registrar ownership state without exposing self-service transfer controls.">
            <div class="grid gap-4 md:grid-cols-2">
                <article class="rounded-xl border border-gray-200 bg-white p-4 dark:border-white/10 dark:bg-white/5">
                    <div class="grid gap-3">
                        <p class="text-sm font-semibold text-gray-950 dark:text-white">Registrar source</p>
                        <dl class="grid gap-2 text-sm text-gray-600 dark:text-gray-300">
                            <div class="flex items-center justify-between gap-4">
                                <dt>Provider</dt>
                                <dd class="font-semibold text-gray-950 dark:text-white">{{ $ownershipContext['registrar_provider'] }}</dd>
                            </div>
                            <div class="flex items-center justify-between gap-4">
                                <dt>Registrar domain ID</dt>
                                <dd class="font-semibold text-gray-950 dark:text-white">{{ $ownershipContext['registrar_domain_id'] }}</dd>
                            </div>
                        </dl>
                    </div>
                </article>

                <article class="rounded-xl border border-gray-200 bg-white p-4 dark:border-white/10 dark:bg-white/5">
                    <p class="text-sm font-semibold text-gray-950 dark:text-white">Privacy state</p>
                    <div class="mt-3 flex flex-wrap gap-2">
                        <x-filament::badge :color="$managedDomain?->privacy_enabled ? 'success' : 'gray'">
                            Privacy {{ $managedDomain?->privacy_enabled ? 'enabled' : 'disabled' }}
                        </x-filament::badge>
                    </div>
                    <p class="mt-3 text-sm leading-6 text-gray-600 dark:text-gray-300">{{ $ownershipContext['ownership_note'] }}</p>
                </article>
            </div>
        </x-filament::section>

        <x-filament::section heading="Support & next steps">
            <div class="grid gap-4 xl:grid-cols-[minmax(0,1fr)_auto] xl:items-center">
                <div class="grid gap-2">
                    <p class="text-sm font-semibold text-gray-950 dark:text-white">
                        {{ $managedDomain?->is_storefront_ready ? 'Domain ready' : 'Action required' }}
                    </p>
                    <p class="text-sm text-gray-600 dark:text-gray-300">
                        {{ $managedDomain?->is_storefront_ready ? 'This managed domain is active, but renewal and ownership checks should still stay visible.' : 'Use the renewal and ownership details above to decide whether the domain needs attention.' }}
                    </p>
                </div>

                <div class="flex flex-wrap gap-3">
                    <x-filament::button tag="a" href="{{ url('/admin/settings/domains') }}" color="gray" outlined>
                        Back to Domains
                    </x-filament::button>
                </div>
            </div>
        </x-filament::section>

        <x-filament::section heading="Support & event history" description="Review the latest managed-domain events before escalating a renewal or lifecycle issue.">
            <div class="grid gap-4 md:grid-cols-2">
                <article class="rounded-xl border border-gray-200 bg-white p-4 dark:border-white/10 dark:bg-white/5">
                    <p class="text-sm font-semibold text-gray-950 dark:text-white">Storefront activation</p>
                    <p class="mt-2 text-sm text-gray-600 dark:text-gray-300">{{ $storefrontDomain?->hostname ?? 'This managed domain is not linked into store_domains yet.' }}</p>
                </article>

                <article class="rounded-xl border border-gray-200 bg-white p-4 dark:border-white/10 dark:bg-white/5">
                    <p class="text-sm font-semibold text-gray-950 dark:text-white">Recent events</p>
                    <div class="mt-3 grid gap-3 text-sm text-gray-600 dark:text-gray-300">
                        @forelse ($recentEvents as $event)
                            <div class="rounded-xl border border-gray-200 bg-gray-50/80 p-3 dark:border-white/10 dark:bg-white/10">
                                <p class="font-semibold text-gray-950 dark:text-white">{{ str($event->event_type)->replace('_', ' ')->title() }}</p>
                                <p class="mt-1">{{ $event->occurred_at?->format('Y-m-d H:i') ?? 'Not recorded' }}</p>
                            </div>
                        @empty
                            <p>No managed-domain events have been recorded yet.</p>
                        @endforelse
                    </div>
                </article>
            </div>
        </x-filament::section>
    </div>
</x-filament-panels::page>

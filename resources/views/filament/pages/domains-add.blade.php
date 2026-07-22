<x-filament-panels::page>
    <div class="mx-auto max-w-2xl">
        <form method="POST" action="{{ route('admin.settings.domains.store') }}" class="grid gap-6" novalidate>
            @csrf

            <x-filament::section heading="Connect existing domain" description="Connect a domain you already own and verify it before using it as your primary storefront domain.">
                <div class="grid gap-1.5">
                    <label for="domain" class="text-sm font-medium text-gray-950 dark:text-white">Domain</label>
                    <x-filament::input.wrapper :valid="! $errors->has('domain')">
                        <x-filament::input
                            id="domain"
                            name="domain"
                            type="text"
                            value="{{ old('domain') }}"
                            placeholder="yourbrand.com"
                            required
                        />
                    </x-filament::input.wrapper>
                    <p class="text-xs text-gray-500 dark:text-gray-400">Enter the root domain you already own and want to connect to Shopindy.</p>
                    <p class="text-xs text-gray-500 dark:text-gray-400">You will add apex/root records for @ plus a www CNAME during DNS setup.</p>
                    @error('domain')
                        <p class="text-sm text-danger-600 dark:text-danger-400">{{ $message }}</p>
                    @enderror
                </div>

                <div class="mt-6 rounded-2xl border border-gray-200 bg-gray-50/80 p-4 dark:border-white/10 dark:bg-white/5">
                    <div class="grid gap-1">
                        <p class="text-sm font-semibold text-gray-950 dark:text-white">{{ data_get($dnsSetupPreview, 'title', 'DNS records you will add') }}</p>
                        <p class="text-sm leading-6 text-gray-600 dark:text-gray-300">{{ data_get($dnsSetupPreview, 'description') }}</p>
                    </div>

                    <div class="mt-4 overflow-x-auto rounded-xl border border-gray-200 bg-white dark:border-white/10 dark:bg-white/5">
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
                                @foreach (data_get($dnsSetupPreview, 'records', []) as $record)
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
                </div>

                <div class="mt-6 flex flex-wrap gap-3">
                    <x-filament::button type="submit">
                        Connect domain
                    </x-filament::button>

                    <x-filament::button tag="a" href="{{ url('/admin/settings/domains') }}" color="gray" outlined>
                        Cancel
                    </x-filament::button>
                </div>
            </x-filament::section>
        </form>
    </div>
</x-filament-panels::page>

<x-filament-panels::page>
    <div class="space-y-6">
        <x-filament::section heading="Filters">
            <form method="GET" action="{{ url('/platform/stores') }}" class="grid gap-4 md:grid-cols-2 xl:grid-cols-6">
                <div class="space-y-2 md:col-span-2 xl:col-span-2">
                    <label for="platform_store_search" class="text-sm font-medium text-gray-700 dark:text-gray-200">Search</label>
                    <x-filament::input.wrapper>
                        <x-filament::input id="platform_store_search" type="text" name="search" value="{{ $filters['search'] }}" placeholder="Store name, handle, domain, or owner email" />
                    </x-filament::input.wrapper>
                </div>
                @foreach ([
                    'store_status' => ['label' => 'Store status', 'options' => ['coming_soon' => 'Coming soon', 'published' => 'Published', 'suspended' => 'Suspended']],
                    'payments_status' => ['label' => 'Payments', 'options' => ['not_connected' => 'Not connected', 'pending' => 'Pending', 'active' => 'Active', 'rejected' => 'Rejected']],
                    'billing_state' => ['label' => 'Billing', 'options' => ['active' => 'Active', 'past_due' => 'Past due', 'blocked' => 'Blocked', 'suspended' => 'Suspended']],
                    'shipping_readiness' => ['label' => 'Shipping', 'options' => ['ready' => 'Ready', 'needs_attention' => 'Needs attention']],
                    'domain_state' => ['label' => 'Domain state', 'options' => ['identity_only' => 'Identity only', 'custom_pending' => 'Custom pending', 'custom_active' => 'Custom active']],
                ] as $field => $config)
                    <div class="space-y-2">
                        <label for="platform_{{ $field }}" class="text-sm font-medium text-gray-700 dark:text-gray-200">{{ $config['label'] }}</label>
                        <x-filament::input.wrapper>
                            <x-filament::input.select id="platform_{{ $field }}" name="{{ $field }}">
                                <option value="">All</option>
                                @foreach ($config['options'] as $value => $label)
                                    <option value="{{ $value }}" @selected($filters[$field] === $value)>{{ $label }}</option>
                                @endforeach
                            </x-filament::input.select>
                        </x-filament::input.wrapper>
                    </div>
                @endforeach
                <div class="md:col-span-2 xl:col-span-6 flex gap-3">
                    <x-filament::button type="submit" size="sm">Apply filters</x-filament::button>
                    <x-filament::button tag="a" href="{{ url('/platform/stores') }}" size="sm" color="gray" outlined>Reset</x-filament::button>
                </div>
            </form>
        </x-filament::section>

        <x-filament::section heading="Stores table">
            @if ($stores->count() > 0)
                <div class="overflow-x-auto rounded-xl border border-gray-200 bg-white dark:border-white/10 dark:bg-white/5">
                    <table class="min-w-full divide-y divide-gray-200 text-sm dark:divide-white/10">
                        <thead class="bg-gray-50 dark:bg-white/5">
                            <tr>
                                @foreach (['Store', 'Owner / Primary contact', 'Store status', 'Primary domain', 'Payments', 'Billing', 'Shipping', 'Created', 'Action'] as $heading)
                                    <th class="px-4 py-3 text-left font-medium text-gray-600 dark:text-gray-300">{{ $heading }}</th>
                                @endforeach
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-200 dark:divide-white/10">
                            @foreach ($stores as $store)
                                @php($row = app(\App\Services\PlatformCoreOpsService::class)->storeTableRow($store))
                                <tr>
                                    <td class="px-4 py-3">
                                        <p class="font-medium text-gray-950 dark:text-white">{{ $store->name }}</p>
                                        <p class="mt-1 text-gray-600 dark:text-gray-300">{{ '@'.$store->handle }}</p>
                                    </td>
                                    <td class="px-4 py-3 text-gray-600 dark:text-gray-300">{{ $row['owner'] }}</td>
                                    <td class="px-4 py-3 text-gray-600 dark:text-gray-300">{{ ucfirst((string) $store->status) }}</td>
                                    <td class="px-4 py-3 text-gray-600 dark:text-gray-300">{{ $row['primary_domain'] ?: 'No primary domain' }}</td>
                                    <td class="px-4 py-3 text-gray-600 dark:text-gray-300">{{ $row['payments'] }}</td>
                                    <td class="px-4 py-3 text-gray-600 dark:text-gray-300">{{ $row['billing'] }}</td>
                                    <td class="px-4 py-3 text-gray-600 dark:text-gray-300">{{ $row['shipping'] }}</td>
                                    <td class="px-4 py-3 text-gray-600 dark:text-gray-300">{{ $store->created_at?->format('Y-m-d H:i') }}</td>
                                    <td class="px-4 py-3"><x-filament::button tag="a" href="{{ url('/platform/stores/'.$store->id) }}" size="sm" color="gray" outlined>View store profile</x-filament::button></td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                <div>{{ $stores->links() }}</div>
            @else
                <p class="text-sm text-gray-600 dark:text-gray-300">No stores matched the current filters.</p>
            @endif
        </x-filament::section>

        <x-filament::section heading="Empty/help state">
            <p class="text-sm text-gray-600 dark:text-gray-300">Search by store name, handle, domain, or merchant email to find stores quickly.</p>
        </x-filament::section>
    </div>
</x-filament-panels::page>

<x-filament-panels::page>
    <div class="space-y-6">
        <x-filament::section heading="Search input and filters">
            <form method="GET" action="{{ url('/platform/search') }}" class="grid gap-4 md:grid-cols-2 xl:grid-cols-5">
                <div class="space-y-2 md:col-span-2 xl:col-span-2">
                    <label for="platform_search_query" class="text-sm font-medium text-gray-700 dark:text-gray-200">Search</label>
                    <x-filament::input.wrapper>
                        <x-filament::input id="platform_search_query" type="text" name="query" value="{{ $filters['query'] }}" placeholder="Store handle, domain, owner email, or order number" />
                    </x-filament::input.wrapper>
                </div>
                <div class="space-y-2">
                    <label for="platform_result_type" class="text-sm font-medium text-gray-700 dark:text-gray-200">Result type</label>
                    <x-filament::input.wrapper>
                        <x-filament::input.select id="platform_result_type" name="result_type">
                            @foreach (['all' => 'All', 'stores' => 'Stores', 'orders' => 'Orders'] as $value => $label)
                                <option value="{{ $value }}" @selected($filters['result_type'] === $value)>{{ $label }}</option>
                            @endforeach
                        </x-filament::input.select>
                    </x-filament::input.wrapper>
                </div>
                <div class="space-y-2">
                    <label for="platform_store_status" class="text-sm font-medium text-gray-700 dark:text-gray-200">Store status</label>
                    <x-filament::input.wrapper>
                        <x-filament::input.select id="platform_store_status" name="store_status">
                            <option value="">All</option>
                            @foreach (['coming_soon' => 'Coming soon', 'published' => 'Published', 'suspended' => 'Suspended'] as $value => $label)
                                <option value="{{ $value }}" @selected($filters['store_status'] === $value)>{{ $label }}</option>
                            @endforeach
                        </x-filament::input.select>
                    </x-filament::input.wrapper>
                </div>
                <div class="space-y-2">
                    <label for="platform_payments_status" class="text-sm font-medium text-gray-700 dark:text-gray-200">Payments</label>
                    <x-filament::input.wrapper>
                        <x-filament::input.select id="platform_payments_status" name="payments_status">
                            <option value="">All</option>
                            @foreach (['not_connected' => 'Not connected', 'pending' => 'Pending', 'active' => 'Active', 'rejected' => 'Rejected'] as $value => $label)
                                <option value="{{ $value }}" @selected($filters['payments_status'] === $value)>{{ $label }}</option>
                            @endforeach
                        </x-filament::input.select>
                    </x-filament::input.wrapper>
                </div>
                <div class="space-y-2">
                    <label for="platform_billing_state" class="text-sm font-medium text-gray-700 dark:text-gray-200">Billing</label>
                    <x-filament::input.wrapper>
                        <x-filament::input.select id="platform_billing_state" name="billing_state">
                            <option value="">All</option>
                            @foreach (['active' => 'Active', 'past_due' => 'Past due', 'blocked' => 'Blocked', 'suspended' => 'Suspended'] as $value => $label)
                                <option value="{{ $value }}" @selected($filters['billing_state'] === $value)>{{ $label }}</option>
                            @endforeach
                        </x-filament::input.select>
                    </x-filament::input.wrapper>
                </div>
                <div class="md:col-span-2 xl:col-span-5 flex gap-3">
                    <x-filament::button type="submit" size="sm">Search</x-filament::button>
                    <x-filament::button tag="a" href="{{ url('/platform/search') }}" size="sm" color="gray" outlined>Reset</x-filament::button>
                </div>
            </form>
        </x-filament::section>

        <x-filament::section heading="Results summary">
            <div class="grid gap-4 md:grid-cols-3">
                <article class="rounded-xl border border-gray-200 bg-white p-4 dark:border-white/10 dark:bg-white/5">
                    <p class="text-xs uppercase tracking-[0.14em] text-gray-500 dark:text-gray-400">Query</p>
                    <p class="mt-2 text-sm font-semibold text-gray-950 dark:text-white">{{ $query !== '' ? $query : 'No query entered' }}</p>
                </article>
                <article class="rounded-xl border border-gray-200 bg-white p-4 dark:border-white/10 dark:bg-white/5">
                    <p class="text-xs uppercase tracking-[0.14em] text-gray-500 dark:text-gray-400">Total results</p>
                    <p class="mt-2 text-sm font-semibold text-gray-950 dark:text-white">{{ $summary['total'] }}</p>
                </article>
                <article class="rounded-xl border border-gray-200 bg-white p-4 dark:border-white/10 dark:bg-white/5">
                    <p class="text-xs uppercase tracking-[0.14em] text-gray-500 dark:text-gray-400">Grouping</p>
                    <p class="mt-2 text-sm font-semibold text-gray-950 dark:text-white">Stores: {{ $summary['stores'] }} • Orders: {{ $summary['orders'] }}</p>
                </article>
            </div>
        </x-filament::section>

        <x-filament::section heading="Stores results">
            @if (count($stores) > 0)
                <div class="overflow-x-auto rounded-xl border border-gray-200 bg-white dark:border-white/10 dark:bg-white/5">
                    <table class="min-w-full divide-y divide-gray-200 text-sm dark:divide-white/10">
                        <thead class="bg-gray-50 dark:bg-white/5">
                            <tr>
                                @foreach (['Store', 'Handle', 'Primary domain', 'Store status', 'Payments', 'Billing', 'Updated', 'Action'] as $heading)
                                    <th class="px-4 py-3 text-left font-medium text-gray-600 dark:text-gray-300">{{ $heading }}</th>
                                @endforeach
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-200 dark:divide-white/10">
                            @foreach ($stores as $row)
                                <tr>
                                    <td class="px-4 py-3 font-medium text-gray-950 dark:text-white">{{ $row['name'] }}</td>
                                    <td class="px-4 py-3 text-gray-600 dark:text-gray-300">{{ '@'.$row['handle'] }}</td>
                                    <td class="px-4 py-3 text-gray-600 dark:text-gray-300">{{ $row['primary_domain'] ?: 'No primary domain' }}</td>
                                    <td class="px-4 py-3 text-gray-600 dark:text-gray-300">{{ $row['status'] }}</td>
                                    <td class="px-4 py-3 text-gray-600 dark:text-gray-300">{{ $row['payments'] }}</td>
                                    <td class="px-4 py-3 text-gray-600 dark:text-gray-300">{{ $row['billing'] }}</td>
                                    <td class="px-4 py-3 text-gray-600 dark:text-gray-300">{{ optional($row['updated_at'])->format('Y-m-d H:i') }}</td>
                                    <td class="px-4 py-3"><x-filament::button tag="a" href="{{ url('/platform/stores/'.$row['store_id']) }}" size="sm" color="gray" outlined>View store profile</x-filament::button></td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @else
                <p class="text-sm text-gray-600 dark:text-gray-300">No store results matched this search.</p>
            @endif
        </x-filament::section>

        <x-filament::section heading="Order results">
            @if (count($orders) > 0)
                <div class="overflow-x-auto rounded-xl border border-gray-200 bg-white dark:border-white/10 dark:bg-white/5">
                    <table class="min-w-full divide-y divide-gray-200 text-sm dark:divide-white/10">
                        <thead class="bg-gray-50 dark:bg-white/5">
                            <tr>
                                @foreach (['Order number', 'Store', 'Customer', 'Payment status', 'Fulfillment status', 'Created', 'Action'] as $heading)
                                    <th class="px-4 py-3 text-left font-medium text-gray-600 dark:text-gray-300">{{ $heading }}</th>
                                @endforeach
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-200 dark:divide-white/10">
                            @foreach ($orders as $row)
                                <tr>
                                    <td class="px-4 py-3 font-medium text-gray-950 dark:text-white">{{ $row['order_number'] }}</td>
                                    <td class="px-4 py-3 text-gray-600 dark:text-gray-300">{{ $row['store_name'] }}</td>
                                    <td class="px-4 py-3 text-gray-600 dark:text-gray-300">{{ $row['customer'] ?: 'No customer snapshot' }}</td>
                                    <td class="px-4 py-3 text-gray-600 dark:text-gray-300">{{ $row['payment'] }}</td>
                                    <td class="px-4 py-3 text-gray-600 dark:text-gray-300">{{ $row['fulfillment'] }}</td>
                                    <td class="px-4 py-3 text-gray-600 dark:text-gray-300">{{ optional($row['created_at'])->format('Y-m-d H:i') }}</td>
                                    <td class="px-4 py-3"><x-filament::button tag="a" href="{{ url('/platform/stores/'.$row['store_id'].'?order='.$row['order_number']) }}" size="sm" color="gray" outlined>View store profile</x-filament::button></td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @else
                <p class="text-sm text-gray-600 dark:text-gray-300">No order results matched this search.</p>
            @endif
        </x-filament::section>

        <x-filament::section heading="Empty/help state">
            <p class="text-sm text-gray-600 dark:text-gray-300">Search by store handle, hostname or domain, merchant email, or order number to find platform records quickly.</p>
        </x-filament::section>
    </div>
</x-filament-panels::page>

<x-filament-panels::page>
    <div class="space-y-6">
        <x-filament::section heading="Filters">
            <form method="GET" action="{{ url('/platform/audit') }}" class="grid gap-4 md:grid-cols-2 xl:grid-cols-6">
                <div class="space-y-2">
                    <label for="platform_log_type" class="text-sm font-medium text-gray-700 dark:text-gray-200">Log type</label>
                    <x-filament::input.wrapper>
                        <x-filament::input.select id="platform_log_type" name="log_type">
                            @foreach (['all' => 'All', 'merchant' => 'Merchant', 'platform' => 'Platform'] as $value => $label)
                                <option value="{{ $value }}" @selected($filters['log_type'] === $value)>{{ $label }}</option>
                            @endforeach
                        </x-filament::input.select>
                    </x-filament::input.wrapper>
                </div>
                <div class="space-y-2">
                    <label for="platform_audit_store" class="text-sm font-medium text-gray-700 dark:text-gray-200">Store</label>
                    <x-filament::input.wrapper>
                        <x-filament::input.select id="platform_audit_store" name="store">
                            <option value="">All stores</option>
                            @foreach ($storeOptions as $id => $label)
                                <option value="{{ $id }}" @selected($filters['store'] === (string) $id)>{{ $label }}</option>
                            @endforeach
                        </x-filament::input.select>
                    </x-filament::input.wrapper>
                </div>
                <div class="space-y-2">
                    <label for="platform_audit_actor" class="text-sm font-medium text-gray-700 dark:text-gray-200">Actor</label>
                    <x-filament::input.wrapper>
                        <x-filament::input id="platform_audit_actor" type="text" name="actor" value="{{ $filters['actor'] }}" />
                    </x-filament::input.wrapper>
                </div>
                <div class="space-y-2">
                    <label for="platform_audit_action" class="text-sm font-medium text-gray-700 dark:text-gray-200">Action</label>
                    <x-filament::input.wrapper>
                        <x-filament::input id="platform_audit_action" type="text" name="action" value="{{ $filters['action'] }}" />
                    </x-filament::input.wrapper>
                </div>
                <div class="space-y-2">
                    <label for="platform_audit_timeframe" class="text-sm font-medium text-gray-700 dark:text-gray-200">Timeframe</label>
                    <x-filament::input.wrapper>
                        <x-filament::input.select id="platform_audit_timeframe" name="timeframe">
                            <option value="">All time</option>
                            @foreach (['7' => 'Last 7 days', '30' => 'Last 30 days', '90' => 'Last 90 days'] as $value => $label)
                                <option value="{{ $value }}" @selected($filters['timeframe'] === $value)>{{ $label }}</option>
                            @endforeach
                        </x-filament::input.select>
                    </x-filament::input.wrapper>
                </div>
                <div class="space-y-2 md:col-span-2 xl:col-span-2">
                    <label for="platform_audit_search" class="text-sm font-medium text-gray-700 dark:text-gray-200">Search</label>
                    <x-filament::input.wrapper>
                        <x-filament::input id="platform_audit_search" type="text" name="search" value="{{ $filters['search'] }}" placeholder="Action, entity type, entity id" />
                    </x-filament::input.wrapper>
                </div>
                <div class="md:col-span-2 xl:col-span-6 flex gap-3">
                    <x-filament::button type="submit" size="sm">Apply filters</x-filament::button>
                    <x-filament::button tag="a" href="{{ url('/platform/audit') }}" size="sm" color="gray" outlined>Reset</x-filament::button>
                </div>
            </form>
        </x-filament::section>

        <x-filament::section heading="Audit table">
            @if ($logs->count() > 0)
                <div class="overflow-x-auto rounded-xl border border-gray-200 bg-white dark:border-white/10 dark:bg-white/5">
                    <table class="min-w-full divide-y divide-gray-200 text-sm dark:divide-white/10">
                        <thead class="bg-gray-50 dark:bg-white/5">
                            <tr>
                                @foreach (['Time', 'Log type', 'Store', 'Actor', 'Action', 'Entity', 'Details'] as $heading)
                                    <th class="px-4 py-3 text-left font-medium text-gray-600 dark:text-gray-300">{{ $heading }}</th>
                                @endforeach
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-200 dark:divide-white/10">
                            @foreach ($logs as $row)
                                <tr>
                                    <td class="px-4 py-3 text-gray-600 dark:text-gray-300">{{ optional($row['time'])->format('Y-m-d H:i') }}</td>
                                    <td class="px-4 py-3 text-gray-600 dark:text-gray-300">{{ ucfirst($row['log_type']) }}</td>
                                    <td class="px-4 py-3 text-gray-600 dark:text-gray-300">{{ $row['store'] ?: 'Platform-wide' }}</td>
                                    <td class="px-4 py-3 text-gray-600 dark:text-gray-300">{{ $row['actor'] }}</td>
                                    <td class="px-4 py-3 font-medium text-gray-950 dark:text-white">{{ $row['action'] }}</td>
                                    <td class="px-4 py-3 text-gray-600 dark:text-gray-300">{{ $row['entity'] ?: 'No entity context' }}</td>
                                    <td class="px-4 py-3 text-gray-600 dark:text-gray-300">{{ \Illuminate\Support\Str::limit($row['details'], 100) }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                <div>{{ $logs->links() }}</div>
            @else
                <p class="text-sm text-gray-600 dark:text-gray-300">No audit logs matched the current filters.</p>
            @endif
        </x-filament::section>

        <x-filament::section heading="Help note">
            <p class="text-sm text-gray-600 dark:text-gray-300">Merchant logs come from store-side actions. Platform logs come from platform operator actions. The two log types stay visually separate here to avoid ambiguity.</p>
        </x-filament::section>
    </div>
</x-filament-panels::page>

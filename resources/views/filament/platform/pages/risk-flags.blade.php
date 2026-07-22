<x-filament-panels::page>
    <div class="space-y-6">
        <x-filament::section heading="Filters">
            <form method="GET" action="{{ url('/platform/risk/flags') }}" class="grid gap-4 md:grid-cols-2 xl:grid-cols-5">
                <div class="space-y-2 xl:col-span-2">
                    <label for="risk_flag_search" class="text-sm font-medium text-gray-700 dark:text-gray-200">Search</label>
                    <x-filament::input.wrapper>
                        <x-filament::input id="risk_flag_search" type="text" name="search" value="{{ $filters['search'] }}" placeholder="Store, signal key, or signal label" />
                    </x-filament::input.wrapper>
                </div>

                <div class="space-y-2">
                    <label for="risk_flag_store" class="text-sm font-medium text-gray-700 dark:text-gray-200">Store</label>
                    <x-filament::input.wrapper>
                        <x-filament::input.select id="risk_flag_store" name="store">
                            <option value="">All stores</option>
                            @foreach ($storeOptions as $store)
                                <option value="{{ $store->id }}" @selected($filters['store'] === (string) $store->id)>{{ $store->name }}</option>
                            @endforeach
                        </x-filament::input.select>
                    </x-filament::input.wrapper>
                </div>

                @foreach ([
                    'category' => ['label' => 'Category', 'options' => ['identity' => 'Identity', 'traffic' => 'Traffic', 'payments' => 'Payments', 'fulfillment' => 'Fulfillment', 'product' => 'Product']],
                    'status' => ['label' => 'Status', 'options' => ['active' => 'Active', 'resolved' => 'Resolved', 'ignored' => 'Ignored']],
                    'timeframe' => ['label' => 'Timeframe', 'options' => ['1' => 'Last 24 hours', '7' => 'Last 7 days', '30' => 'Last 30 days']],
                ] as $field => $config)
                    <div class="space-y-2">
                        <label for="risk_flag_{{ $field }}" class="text-sm font-medium text-gray-700 dark:text-gray-200">{{ $config['label'] }}</label>
                        <x-filament::input.wrapper>
                            <x-filament::input.select id="risk_flag_{{ $field }}" name="{{ $field }}">
                                <option value="">All</option>
                                @foreach ($config['options'] as $value => $label)
                                    <option value="{{ $value }}" @selected($filters[$field] === $value)>{{ $label }}</option>
                                @endforeach
                            </x-filament::input.select>
                        </x-filament::input.wrapper>
                    </div>
                @endforeach

                <div class="md:col-span-2 xl:col-span-5 flex gap-3">
                    <x-filament::button type="submit" size="sm">Apply filters</x-filament::button>
                    <x-filament::button tag="a" href="{{ url('/platform/risk/flags') }}" size="sm" color="gray" outlined>Reset</x-filament::button>
                </div>
            </form>
        </x-filament::section>

        <x-filament::section heading="Flags table">
            @if ($flags->count() > 0)
                <div class="overflow-x-auto rounded-xl border border-gray-200 bg-white dark:border-white/10 dark:bg-white/5">
                    <table class="min-w-full divide-y divide-gray-200 text-sm dark:divide-white/10">
                        <thead class="bg-gray-50 dark:bg-white/5">
                            <tr>
                                @foreach (['Store', 'Category', 'Signal', 'Severity / points', 'Status', 'First detected', 'Last detected', 'Reviewed by / action context'] as $heading)
                                    <th class="px-4 py-3 text-left font-medium text-gray-600 dark:text-gray-300">{{ $heading }}</th>
                                @endforeach
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-200 dark:divide-white/10">
                            @foreach ($flags as $flag)
                                <tr>
                                    <td class="px-4 py-3">
                                        <p class="font-medium text-gray-950 dark:text-white">{{ $flag->store?->name ?? 'Store removed' }}</p>
                                        <p class="mt-1 text-gray-600 dark:text-gray-300">{{ $flag->store?->handle ? '@'.$flag->store->handle : '' }}</p>
                                    </td>
                                    <td class="px-4 py-3 text-gray-600 dark:text-gray-300">{{ ucfirst($flag->category) }}</td>
                                    <td class="px-4 py-3">
                                        <p class="font-medium text-gray-950 dark:text-white">{{ $flag->signal_label }}</p>
                                        <p class="mt-1 text-gray-600 dark:text-gray-300">{{ $flag->signal_key }}</p>
                                    </td>
                                    <td class="px-4 py-3 text-gray-600 dark:text-gray-300">{{ $flag->points }}</td>
                                    <td class="px-4 py-3"><x-filament::badge :color="$flag->statusColor()">{{ $flag->statusLabel() }}</x-filament::badge></td>
                                    <td class="px-4 py-3 text-gray-600 dark:text-gray-300">{{ $flag->first_detected_at?->format('Y-m-d H:i') ?: '—' }}</td>
                                    <td class="px-4 py-3 text-gray-600 dark:text-gray-300">{{ $flag->last_detected_at?->format('Y-m-d H:i') ?: '—' }}</td>
                                    <td class="px-4 py-3 text-gray-600 dark:text-gray-300">{{ $flag->status === 'resolved' ? 'Resolved by recalculation' : 'No operator action context yet' }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                <div>{{ $flags->links() }}</div>
            @else
                <p class="text-sm text-gray-600 dark:text-gray-300">No risk flags matched the current filters.</p>
            @endif
        </x-filament::section>

        <x-filament::section heading="Help / signal interpretation note">
            <div class="space-y-2 text-sm text-gray-600 dark:text-gray-300">
                <p>Each row is an explainable signal, not a black-box fraud score.</p>
                <p>Resolved rows remain visible so operators can understand why a store’s score changed over time.</p>
            </div>
        </x-filament::section>
    </div>
</x-filament-panels::page>

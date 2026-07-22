<x-filament-panels::page>
    <div class="space-y-6">
        <x-filament::section heading="Risk summary">
            <div class="grid gap-4 md:grid-cols-2 xl:grid-cols-4">
                @foreach ([
                    'Total flagged stores' => $summary['total_flagged_stores'] ?? 0,
                    'Low risk stores' => $summary['low_risk_stores'] ?? 0,
                    'Medium risk stores' => $summary['medium_risk_stores'] ?? 0,
                    'High risk stores' => $summary['high_risk_stores'] ?? 0,
                    'Stores under monitoring' => $summary['monitoring_stores'] ?? 0,
                    'Restricted stores' => $summary['restricted_stores'] ?? 0,
                    'Checkout-blocked stores' => $summary['checkout_blocked_stores'] ?? 0,
                    'Suspended stores' => $summary['suspended_stores'] ?? 0,
                ] as $label => $value)
                    <article class="rounded-xl border border-gray-200 bg-white p-4 dark:border-white/10 dark:bg-white/5">
                        <p class="text-xs uppercase tracking-[0.14em] text-gray-500 dark:text-gray-400">{{ $label }}</p>
                        <p class="mt-2 text-2xl font-semibold text-gray-950 dark:text-white">{{ $value }}</p>
                    </article>
                @endforeach
            </div>
        </x-filament::section>

        <x-filament::section heading="Risk filters and queue controls">
            <form method="GET" action="{{ url('/platform/risk') }}" class="grid gap-4 md:grid-cols-2 xl:grid-cols-4">
                <div class="space-y-2 xl:col-span-2">
                    <label for="risk_search" class="text-sm font-medium text-gray-700 dark:text-gray-200">Search</label>
                    <x-filament::input.wrapper>
                        <x-filament::input id="risk_search" type="text" name="search" value="{{ $filters['search'] }}" placeholder="Store handle, name, or owner email" />
                    </x-filament::input.wrapper>
                </div>

                @foreach ([
                    'risk_level' => ['label' => 'Risk level', 'options' => ['low' => 'Low', 'medium' => 'Medium', 'high' => 'High']],
                    'operator_state' => ['label' => 'Operator state', 'options' => ['monitoring' => 'Monitoring', 'restricted' => 'Restricted', 'checkout_blocked' => 'Checkout blocked', 'suspended' => 'Suspended']],
                    'category' => ['label' => 'Signal category', 'options' => ['identity' => 'Identity', 'traffic' => 'Traffic', 'payments' => 'Payments', 'fulfillment' => 'Fulfillment', 'product' => 'Product']],
                    'recency' => ['label' => 'Flagged timeframe', 'options' => ['1' => 'Last 24 hours', '7' => 'Last 7 days', '30' => 'Last 30 days']],
                    'unresolved' => ['label' => 'Has unresolved flags', 'options' => ['yes' => 'Yes', 'no' => 'No']],
                    'sort' => ['label' => 'Sort queue', 'options' => ['score_desc' => 'Highest score', 'last_flagged_desc' => 'Most recently flagged', 'last_action_desc' => 'Most recent action']],
                ] as $field => $config)
                    <div class="space-y-2">
                        <label for="risk_{{ $field }}" class="text-sm font-medium text-gray-700 dark:text-gray-200">{{ $config['label'] }}</label>
                        <x-filament::input.wrapper>
                            <x-filament::input.select id="risk_{{ $field }}" name="{{ $field }}">
                                <option value="">All</option>
                                @foreach ($config['options'] as $value => $label)
                                    <option value="{{ $value }}" @selected($filters[$field] === $value)>{{ $label }}</option>
                                @endforeach
                            </x-filament::input.select>
                        </x-filament::input.wrapper>
                    </div>
                @endforeach

                <div class="md:col-span-2 xl:col-span-4 flex gap-3">
                    <x-filament::button type="submit" size="sm">Apply filters</x-filament::button>
                    <x-filament::button tag="a" href="{{ url('/platform/risk') }}" size="sm" color="gray" outlined>Reset</x-filament::button>
                </div>
            </form>
        </x-filament::section>

        <x-filament::section heading="Flagged stores table">
            @if ($stores->count() > 0)
                <div class="overflow-x-auto rounded-xl border border-gray-200 bg-white dark:border-white/10 dark:bg-white/5">
                    <table class="min-w-full divide-y divide-gray-200 text-sm dark:divide-white/10">
                        <thead class="bg-gray-50 dark:bg-white/5">
                            <tr>
                                @foreach (['Store', 'Risk level', 'Score', 'Top reasons', 'Operator state', 'Last flagged', 'Last action', 'Action'] as $heading)
                                    <th class="px-4 py-3 text-left font-medium text-gray-600 dark:text-gray-300">{{ $heading }}</th>
                                @endforeach
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-200 dark:divide-white/10">
                            @foreach ($stores as $row)
                                @php($state = $row['state'])
                                @php($store = $row['store'])
                                @php($latestAction = $row['latest_action'])
                                <tr>
                                    <td class="px-4 py-3">
                                        <p class="font-medium text-gray-950 dark:text-white">{{ $store?->name }}</p>
                                        <p class="mt-1 text-gray-600 dark:text-gray-300">{{ $store?->handle ? '@'.$store->handle : '' }}{{ $row['owner_email'] ? ' • '.$row['owner_email'] : '' }}</p>
                                    </td>
                                    <td class="px-4 py-3"><x-filament::badge :color="$state->riskLevelColor()">{{ $state->riskLevelLabel() }}</x-filament::badge></td>
                                    <td class="px-4 py-3 text-gray-600 dark:text-gray-300">{{ $state->score }}</td>
                                    <td class="px-4 py-3 text-gray-600 dark:text-gray-300">{{ count($row['top_reasons']) > 0 ? implode(', ', $row['top_reasons']) : 'No active reasons' }}</td>
                                    <td class="px-4 py-3"><x-filament::badge :color="$state->operatorStateColor()">{{ $state->operatorStateLabel() }}</x-filament::badge></td>
                                    <td class="px-4 py-3 text-gray-600 dark:text-gray-300">{{ $state->last_flagged_at?->format('Y-m-d H:i') ?: 'Not flagged yet' }}</td>
                                    <td class="px-4 py-3 text-gray-600 dark:text-gray-300">
                                        @if ($latestAction)
                                            {{ $latestAction->actionLabel() }}<br>
                                            <span class="text-xs text-gray-500 dark:text-gray-400">{{ $latestAction->created_at?->format('Y-m-d H:i') }}</span>
                                        @else
                                            No operator action yet
                                        @endif
                                    </td>
                                    <td class="px-4 py-3">
                                        <x-filament::button tag="a" href="{{ url('/platform/risk/'.$store->id) }}" size="sm" color="gray" outlined>Open risk review</x-filament::button>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                <div>{{ $stores->links() }}</div>
            @else
                <p class="text-sm text-gray-600 dark:text-gray-300">No stores matched the current risk queue filters.</p>
            @endif
        </x-filament::section>

        <x-filament::section heading="Recent operator actions">
            <div class="space-y-3">
                @forelse ($recentActions as $action)
                    <article class="rounded-xl border border-gray-200 bg-white p-4 dark:border-white/10 dark:bg-white/5">
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <p class="text-sm font-semibold text-gray-950 dark:text-white">{{ $action->store?->name ?? 'Store removed' }} • {{ $action->actionLabel() }}</p>
                            <p class="text-xs uppercase tracking-[0.14em] text-gray-500 dark:text-gray-400">{{ $action->created_at?->format('Y-m-d H:i') }}</p>
                        </div>
                        <p class="mt-2 text-sm text-gray-600 dark:text-gray-300">{{ $action->actor?->email ?? 'Platform operator' }}{{ $action->reason ? ' • '.$action->reason : '' }}</p>
                    </article>
                @empty
                    <p class="text-sm text-gray-600 dark:text-gray-300">No recent operator actions have been recorded yet.</p>
                @endforelse
            </div>
        </x-filament::section>

        <x-filament::section heading="Help / scoring note">
            <div class="space-y-2 text-sm text-gray-600 dark:text-gray-300">
                <p>Scores come from explainable signals only. The platform does not use opaque fraud-confidence labels here.</p>
                <p>Operator review is still required before applying any state change.</p>
                <p>Only actions with real runtime meaning are exposed in this queue.</p>
            </div>
        </x-filament::section>
    </div>
</x-filament-panels::page>

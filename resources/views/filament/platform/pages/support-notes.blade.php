<x-filament-panels::page>
    <div class="space-y-6">
        <x-filament::section heading="Filters">
            <form method="GET" action="{{ url('/platform/support') }}" class="grid gap-4 md:grid-cols-2 xl:grid-cols-4">
                <div class="space-y-2 md:col-span-2">
                    <label for="platform_support_search" class="text-sm font-medium text-gray-700 dark:text-gray-200">Search</label>
                    <x-filament::input.wrapper>
                        <x-filament::input id="platform_support_search" type="text" name="search" value="{{ $filters['search'] }}" placeholder="Store name, handle, or note text" />
                    </x-filament::input.wrapper>
                </div>
                <div class="space-y-2">
                    <label for="platform_support_store" class="text-sm font-medium text-gray-700 dark:text-gray-200">Store</label>
                    <x-filament::input.wrapper>
                        <x-filament::input.select id="platform_support_store" name="store">
                            <option value="">All stores</option>
                            @foreach ($storeOptions as $id => $label)
                                <option value="{{ $id }}" @selected($filters['store'] === (string) $id)>{{ $label }}</option>
                            @endforeach
                        </x-filament::input.select>
                    </x-filament::input.wrapper>
                </div>
                <div class="space-y-2">
                    <label for="platform_support_tag" class="text-sm font-medium text-gray-700 dark:text-gray-200">Tag</label>
                    <x-filament::input.wrapper>
                        <x-filament::input id="platform_support_tag" type="text" name="tag" value="{{ $filters['tag'] }}" placeholder="billing, payments, shipping" />
                    </x-filament::input.wrapper>
                </div>
                <div class="space-y-2">
                    <label for="platform_support_timeframe" class="text-sm font-medium text-gray-700 dark:text-gray-200">Recent timeframe</label>
                    <x-filament::input.wrapper>
                        <x-filament::input.select id="platform_support_timeframe" name="timeframe">
                            <option value="">All time</option>
                            @foreach (['7' => 'Last 7 days', '30' => 'Last 30 days', '90' => 'Last 90 days'] as $value => $label)
                                <option value="{{ $value }}" @selected($filters['timeframe'] === $value)>{{ $label }}</option>
                            @endforeach
                        </x-filament::input.select>
                    </x-filament::input.wrapper>
                </div>
                <div class="md:col-span-2 xl:col-span-4 flex gap-3">
                    <x-filament::button type="submit" size="sm">Apply filters</x-filament::button>
                    <x-filament::button tag="a" href="{{ url('/platform/support') }}" size="sm" color="gray" outlined>Reset</x-filament::button>
                </div>
            </form>
        </x-filament::section>

        <x-filament::section heading="Support notes table">
            @if ($notes->count() > 0)
                <div class="overflow-x-auto rounded-xl border border-gray-200 bg-white dark:border-white/10 dark:bg-white/5">
                    <table class="min-w-full divide-y divide-gray-200 text-sm dark:divide-white/10">
                        <thead class="bg-gray-50 dark:bg-white/5">
                            <tr>
                                @foreach (['Store', 'Tag(s)', 'Note preview', 'Added by', 'Created', 'Action'] as $heading)
                                    <th class="px-4 py-3 text-left font-medium text-gray-600 dark:text-gray-300">{{ $heading }}</th>
                                @endforeach
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-200 dark:divide-white/10">
                            @foreach ($notes as $note)
                                <tr>
                                    <td class="px-4 py-3 font-medium text-gray-950 dark:text-white">{{ $note->store?->name ?? 'Unknown store' }}</td>
                                    <td class="px-4 py-3 text-gray-600 dark:text-gray-300">{{ $note->tagSummary() }}</td>
                                    <td class="px-4 py-3 text-gray-600 dark:text-gray-300">{{ \Illuminate\Support\Str::limit($note->body, 100) }}</td>
                                    <td class="px-4 py-3 text-gray-600 dark:text-gray-300">{{ $note->platformAdmin?->email ?? 'Platform admin' }}</td>
                                    <td class="px-4 py-3 text-gray-600 dark:text-gray-300">{{ $note->created_at?->format('Y-m-d H:i') }}</td>
                                    <td class="px-4 py-3"><x-filament::button tag="a" href="{{ url('/platform/stores/'.$note->store_id) }}" size="sm" color="gray" outlined>View store profile</x-filament::button></td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                <div>{{ $notes->links() }}</div>
            @else
                <p class="text-sm text-gray-600 dark:text-gray-300">No support notes matched the current filters.</p>
            @endif
        </x-filament::section>

        <x-filament::section heading="Add note entry point or contextual guidance">
            <p class="text-sm text-gray-600 dark:text-gray-300">Support notes are added from each store profile so notes stay attached to the correct store context. Use Global Search or Stores to open the store profile first.</p>
        </x-filament::section>
    </div>
</x-filament-panels::page>

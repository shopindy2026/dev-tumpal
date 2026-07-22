<x-filament-panels::page>
    <div class="space-y-6">
        <x-filament::section heading="Filters">
            <form method="GET" action="{{ url('/platform/cms/pages') }}" class="grid gap-4 md:grid-cols-3">
                <div class="space-y-2">
                    <label class="text-sm font-medium text-gray-700 dark:text-gray-200">Search</label>
                    <x-filament::input.wrapper>
                        <x-filament::input type="text" name="search" value="{{ $filters['search'] }}" placeholder="Page name, type, or slug" />
                    </x-filament::input.wrapper>
                </div>
                <div class="space-y-2">
                    <label class="text-sm font-medium text-gray-700 dark:text-gray-200">Page type</label>
                    <x-filament::input.wrapper>
                        <x-filament::input.select name="page_type">
                            <option value="">All page types</option>
                            @foreach ($pageTypes as $pageType)
                                <option value="{{ $pageType['value'] }}" @selected($filters['page_type'] === $pageType['value'])>{{ $pageType['label'] }}</option>
                            @endforeach
                        </x-filament::input.select>
                    </x-filament::input.wrapper>
                </div>
                <div class="space-y-2">
                    <label class="text-sm font-medium text-gray-700 dark:text-gray-200">Status</label>
                    <x-filament::input.wrapper>
                        <x-filament::input.select name="status">
                            <option value="">All statuses</option>
                            <option value="draft" @selected($filters['status'] === 'draft')>Draft</option>
                            <option value="published" @selected($filters['status'] === 'published')>Published</option>
                            <option value="draft_changes" @selected($filters['status'] === 'draft_changes')>Draft changes</option>
                        </x-filament::input.select>
                    </x-filament::input.wrapper>
                </div>
                <div class="md:col-span-3 flex gap-3">
                    <x-filament::button type="submit">Apply filters</x-filament::button>
                    <x-filament::button tag="a" href="{{ url('/platform/cms/pages') }}" color="gray" outlined>Reset</x-filament::button>
                </div>
            </form>
        </x-filament::section>

        <x-filament::section heading="Pages table">
            <div class="overflow-x-auto rounded-xl border border-gray-200 bg-white dark:border-white/10 dark:bg-white/5">
                <table class="min-w-full divide-y divide-gray-200 text-sm dark:divide-white/10">
                    <thead class="bg-gray-50 dark:bg-white/5">
                        <tr>
                            @foreach (['Page', 'Type', 'Slug', 'Status', 'Languages', 'Last updated', 'Last published', 'Action'] as $heading)
                                <th class="px-4 py-3 text-left font-medium text-gray-600 dark:text-gray-300">{{ $heading }}</th>
                            @endforeach
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-200 dark:divide-white/10">
                        @foreach ($pages as $page)
                            <tr>
                                <td class="px-4 py-3">
                                    <p class="font-medium text-gray-950 dark:text-white">{{ $page->name }}</p>
                                    <p class="mt-1 text-gray-600 dark:text-gray-300">{{ $page->page_key }}</p>
                                </td>
                                <td class="px-4 py-3 text-gray-600 dark:text-gray-300">{{ ucwords(str_replace('_', ' ', $page->page_type)) }}</td>
                                <td class="px-4 py-3 text-gray-600 dark:text-gray-300">{{ $page->slug }}</td>
                                <td class="px-4 py-3 text-gray-600 dark:text-gray-300">
                                    {{ $page->published_at ? ($page->has_unpublished_changes ? 'Draft changes' : 'Published') : 'Draft' }}
                                </td>
                                <td class="px-4 py-3 text-gray-600 dark:text-gray-300">
                                    {{ collect($page->locale_visibility_json ?? [])->filter()->keys()->map(fn ($locale) => strtoupper($locale))->implode(', ') }}
                                </td>
                                <td class="px-4 py-3 text-gray-600 dark:text-gray-300">{{ $page->draft_updated_at?->format('Y-m-d H:i') ?: 'Not edited yet' }}</td>
                                <td class="px-4 py-3 text-gray-600 dark:text-gray-300">{{ $page->published_at?->format('Y-m-d H:i') ?: 'Not published yet' }}</td>
                                <td class="px-4 py-3">
                                    <x-filament::button tag="a" href="{{ url('/platform/cms/pages/'.$page->id) }}" size="sm" color="gray" outlined>
                                        Edit
                                    </x-filament::button>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <div>{{ $pages->links() }}</div>
        </x-filament::section>

        <x-filament::section heading="Empty/help state">
            <p class="text-sm text-gray-600 dark:text-gray-300">
                Every locked marketing page family is pre-created here so operators edit effective records instead of inventing structure from scratch.
            </p>
        </x-filament::section>
    </div>
</x-filament-panels::page>

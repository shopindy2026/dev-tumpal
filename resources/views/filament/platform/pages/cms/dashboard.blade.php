<x-filament-panels::page>
    <div class="space-y-6">
        <x-filament::section heading="CMS overview">
            <p class="text-sm text-gray-600 dark:text-gray-300">
                This backend manages structured marketing content only. Public rendering and visual preview stay out of scope in this milestone.
            </p>
        </x-filament::section>

        <x-filament::section heading="Page summary">
            <div class="grid gap-4 md:grid-cols-2 xl:grid-cols-4">
                @foreach ($overview['counts'] as $label => $value)
                    <div class="rounded-xl border border-gray-200 bg-white p-4 dark:border-white/10 dark:bg-white/5">
                        <p class="text-sm font-medium text-gray-600 dark:text-gray-300">{{ ucwords(str_replace('_', ' ', $label)) }}</p>
                        <p class="mt-2 text-2xl font-semibold text-gray-950 dark:text-white">{{ $value }}</p>
                    </div>
                @endforeach
            </div>
        </x-filament::section>

        <x-filament::section heading="Reusable content summary">
            <div class="grid gap-4 md:grid-cols-2 xl:grid-cols-4">
                @foreach ($reusableCounts as $label => $value)
                    <div class="rounded-xl border border-gray-200 bg-white p-4 dark:border-white/10 dark:bg-white/5">
                        <p class="text-sm font-medium text-gray-600 dark:text-gray-300">{{ ucfirst($label) }}</p>
                        <p class="mt-2 text-2xl font-semibold text-gray-950 dark:text-white">{{ $value }}</p>
                    </div>
                @endforeach
            </div>
        </x-filament::section>

        <x-filament::section heading="Quick links">
            <div class="flex flex-wrap gap-3">
                @foreach ($overview['quick_links'] as $link)
                    <x-filament::button tag="a" href="{{ url($link['url']) }}" color="gray" outlined>
                        {{ $link['label'] }}
                    </x-filament::button>
                @endforeach
            </div>
        </x-filament::section>

        <x-filament::section heading="Publish/update summary">
            <div class="space-y-3 text-sm text-gray-600 dark:text-gray-300">
                @foreach ($overview['recent_pages'] as $page)
                    <div class="rounded-xl border border-gray-200 bg-white p-4 dark:border-white/10 dark:bg-white/5">
                        <div class="flex items-center justify-between gap-4">
                            <div>
                                <p class="font-medium text-gray-950 dark:text-white">{{ $page->name }}</p>
                                <p>{{ ucfirst(str_replace('_', ' ', $page->page_type)) }} · {{ $page->slug }}</p>
                            </div>
                            <x-filament::button tag="a" href="{{ url('/platform/cms/pages/'.$page->id) }}" size="sm" color="gray" outlined>
                                Open editor
                            </x-filament::button>
                        </div>
                    </div>
                @endforeach
            </div>
        </x-filament::section>
    </div>
</x-filament-panels::page>

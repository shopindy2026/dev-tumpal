<x-filament-panels::page>
    <div class="space-y-6">
        <x-filament::section heading="Filters">
            <form method="GET" action="{{ url(request()->path()) }}" class="grid gap-4 md:grid-cols-2">
                <label class="space-y-2">
                    <span class="text-sm font-medium text-gray-700 dark:text-gray-200">Search</span>
                    <x-filament::input.wrapper>
                        <x-filament::input type="text" name="search" value="{{ $filters['search'] }}" placeholder="Search library content" />
                    </x-filament::input.wrapper>
                </label>
                <div class="flex items-end gap-3">
                    <x-filament::button type="submit">Apply filters</x-filament::button>
                    <x-filament::button tag="a" href="{{ url(request()->path()) }}" color="gray" outlined>Reset</x-filament::button>
                </div>
            </form>
        </x-filament::section>

        <x-filament::section :heading="ucwords(str_replace('_', ' ', $libraryType)).' table'">
            <div class="space-y-3">
                @foreach ($items as $item)
                    <div class="rounded-xl border border-gray-200 bg-white p-4 dark:border-white/10 dark:bg-white/5">
                        <div class="flex flex-wrap items-center justify-between gap-3">
                            <div>
                                <p class="font-medium text-gray-950 dark:text-white">
                                    {{ $libraryType === 'features' ? $item->title_en : $item->name }}
                                </p>
                                <p class="text-sm text-gray-600 dark:text-gray-300">Sort {{ $item->sort_order }} · {{ ($item->is_active ?? false) ? 'Active' : 'Inactive' }}</p>
                            </div>
                            <div class="flex gap-2">
                                <x-filament::button size="sm" color="gray" outlined wire:click="selectItem({{ $item->id }})">Edit</x-filament::button>
                                <x-filament::button size="sm" color="gray" outlined wire:click="moveItem({{ $item->id }}, 'up')">Up</x-filament::button>
                                <x-filament::button size="sm" color="gray" outlined wire:click="moveItem({{ $item->id }}, 'down')">Down</x-filament::button>
                            </div>
                        </div>
                    </div>
                @endforeach
            </div>
            <div class="mt-4">{{ $items->links() }}</div>
        </x-filament::section>

        <x-filament::section heading="Editor">
            <div class="mb-4">
                <x-filament::button color="gray" outlined wire:click="createNew">New item</x-filament::button>
            </div>
            <div class="grid gap-4 md:grid-cols-2">
                @if ($libraryType === 'testimonials')
                    @foreach (['name' => 'Name', 'role_or_company' => 'Role or company', 'quote_id' => 'Quote (ID)', 'quote_en' => 'Quote (EN)', 'image' => 'Image URL', 'brand_logo' => 'Brand logo URL', 'link' => 'Link', 'sort_order' => 'Sort order'] as $field => $label)
                        <label class="space-y-2 {{ str_starts_with($field, 'quote_') ? 'md:col-span-2' : '' }}">
                            <span class="text-sm font-medium text-gray-700 dark:text-gray-200">{{ $label }}</span>
                            <x-filament::input.wrapper>
                                @if (str_starts_with($field, 'quote_'))
                                    <textarea wire:model.defer="editorForm.{{ $field }}" rows="4" class="fi-input block w-full border-none bg-transparent px-3 py-2 text-sm text-gray-950 outline-none ring-0 placeholder:text-gray-400 dark:text-white"></textarea>
                                @else
                                    <x-filament::input wire:model.defer="editorForm.{{ $field }}" type="text" />
                                @endif
                            </x-filament::input.wrapper>
                        </label>
                    @endforeach
                @elseif ($libraryType === 'logos')
                    @foreach (['name' => 'Name', 'logo_image' => 'Logo image URL', 'alt_text_id' => 'Alt text (ID)', 'alt_text_en' => 'Alt text (EN)', 'url' => 'URL', 'sort_order' => 'Sort order'] as $field => $label)
                        <label class="space-y-2">
                            <span class="text-sm font-medium text-gray-700 dark:text-gray-200">{{ $label }}</span>
                            <x-filament::input.wrapper>
                                <x-filament::input wire:model.defer="editorForm.{{ $field }}" type="text" />
                            </x-filament::input.wrapper>
                        </label>
                    @endforeach
                @else
                    @foreach (['feature_key' => 'Feature key', 'icon_or_image' => 'Icon or image URL', 'title_id' => 'Title (ID)', 'title_en' => 'Title (EN)', 'body_id' => 'Body (ID)', 'body_en' => 'Body (EN)', 'cta_label_id' => 'CTA label (ID)', 'cta_label_en' => 'CTA label (EN)', 'cta_url' => 'CTA URL', 'sort_order' => 'Sort order'] as $field => $label)
                        <label class="space-y-2 {{ str_starts_with($field, 'body_') ? 'md:col-span-2' : '' }}">
                            <span class="text-sm font-medium text-gray-700 dark:text-gray-200">{{ $label }}</span>
                            <x-filament::input.wrapper>
                                @if (str_starts_with($field, 'body_'))
                                    <textarea wire:model.defer="editorForm.{{ $field }}" rows="4" class="fi-input block w-full border-none bg-transparent px-3 py-2 text-sm text-gray-950 outline-none ring-0 placeholder:text-gray-400 dark:text-white"></textarea>
                                @else
                                    <x-filament::input wire:model.defer="editorForm.{{ $field }}" type="text" />
                                @endif
                            </x-filament::input.wrapper>
                        </label>
                    @endforeach
                @endif
                <div class="rounded-xl border border-gray-200 bg-white px-4 py-3 dark:border-white/10 dark:bg-white/5">
                    <label class="flex items-center gap-2 text-sm text-gray-700 dark:text-gray-200">
                        <input type="checkbox" wire:model.defer="editorForm.is_active">
                        <span>Active</span>
                    </label>
                </div>
            </div>
        </x-filament::section>

        <x-filament::section heading="Ordering / visibility controls">
            <div class="flex gap-3">
                <x-filament::button wire:click="saveItem">Save item</x-filament::button>
            </div>
        </x-filament::section>
    </div>
</x-filament-panels::page>

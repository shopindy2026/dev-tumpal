<x-filament-panels::page>
    <form wire:submit.prevent="saveNavigation" class="space-y-6">
        @foreach ([
            'header_groups' => 'Header navigation',
            'mega_groups' => 'Grouped/mega-menu structure',
            'footer_groups' => 'Footer groups',
            'cta_groups' => 'CTA links',
        ] as $groupKey => $heading)
            <x-filament::section :heading="$heading">
                <div class="space-y-4">
                    @foreach ($formData[$groupKey] as $groupIndex => $group)
                        <div class="rounded-xl border border-gray-200 bg-white p-4 dark:border-white/10 dark:bg-white/5">
                            <div class="grid gap-4 md:grid-cols-2">
                                @foreach (['group_key' => 'Group key', 'label_id' => 'Label (ID)', 'label_en' => 'Label (EN)', 'description_id' => 'Description (ID)', 'description_en' => 'Description (EN)'] as $field => $label)
                                    <label class="space-y-2">
                                        <span class="text-sm font-medium text-gray-700 dark:text-gray-200">{{ $label }}</span>
                                        <x-filament::input.wrapper>
                                            <x-filament::input wire:model.defer="formData.{{ $groupKey }}.{{ $groupIndex }}.{{ $field }}" type="text" />
                                        </x-filament::input.wrapper>
                                    </label>
                                @endforeach
                            </div>
                            <div class="mt-4 space-y-3">
                                <p class="text-sm font-medium text-gray-700 dark:text-gray-200">Items</p>
                                @foreach ($group['items'] as $itemIndex => $item)
                                    <div class="grid gap-4 rounded-xl border border-gray-200 p-4 md:grid-cols-2 dark:border-white/10">
                                        @foreach (['label_id' => 'Label (ID)', 'label_en' => 'Label (EN)', 'url' => 'URL', 'page_reference' => 'Page reference'] as $field => $label)
                                            <label class="space-y-2">
                                                <span class="text-sm font-medium text-gray-700 dark:text-gray-200">{{ $label }}</span>
                                                <x-filament::input.wrapper>
                                                    <x-filament::input wire:model.defer="formData.{{ $groupKey }}.{{ $groupIndex }}.items.{{ $itemIndex }}.{{ $field }}" type="text" />
                                                </x-filament::input.wrapper>
                                            </label>
                                        @endforeach
                                        <label class="space-y-2">
                                            <span class="text-sm font-medium text-gray-700 dark:text-gray-200">Item type</span>
                                            <x-filament::input.wrapper>
                                                <x-filament::input.select wire:model.defer="formData.{{ $groupKey }}.{{ $groupIndex }}.items.{{ $itemIndex }}.item_type">
                                                    <option value="url">URL</option>
                                                    <option value="page">Page</option>
                                                </x-filament::input.select>
                                            </x-filament::input.wrapper>
                                        </label>
                                        <div class="rounded-xl border border-gray-200 bg-white px-4 py-3 dark:border-white/10 dark:bg-white/5">
                                            <label class="flex items-center gap-2 text-sm text-gray-700 dark:text-gray-200">
                                                <input type="checkbox" wire:model.defer="formData.{{ $groupKey }}.{{ $groupIndex }}.items.{{ $itemIndex }}.is_enabled">
                                                <span>Enabled</span>
                                            </label>
                                        </div>
                                    </div>
                                @endforeach
                            </div>
                        </div>
                    @endforeach
                </div>
            </x-filament::section>
        @endforeach

        <x-filament::section heading="Locale selector config">
            <div class="grid gap-4 md:grid-cols-3">
                <div class="rounded-xl border border-gray-200 bg-white px-4 py-3 dark:border-white/10 dark:bg-white/5">
                    <label class="flex items-center gap-2 text-sm text-gray-700 dark:text-gray-200">
                        <input type="checkbox" wire:model.defer="formData.locale_selector.is_enabled">
                        <span>Locale selector enabled</span>
                    </label>
                </div>
                <label class="space-y-2">
                    <span class="text-sm font-medium text-gray-700 dark:text-gray-200">Default locale</span>
                    <x-filament::input.wrapper>
                        <x-filament::input.select wire:model.defer="formData.locale_selector.default_locale">
                            <option value="id">Indonesian</option>
                            <option value="en">English</option>
                        </x-filament::input.select>
                    </x-filament::input.wrapper>
                </label>
                <label class="space-y-2">
                    <span class="text-sm font-medium text-gray-700 dark:text-gray-200">Available locales</span>
                    <div class="rounded-xl border border-gray-200 bg-white px-4 py-3 dark:border-white/10 dark:bg-white/5">
                        <label class="flex items-center gap-2 text-sm text-gray-700 dark:text-gray-200">
                            <input type="checkbox" wire:model.defer="formData.locale_selector.available_locales" value="id">
                            <span>Indonesian</span>
                        </label>
                        <label class="mt-2 flex items-center gap-2 text-sm text-gray-700 dark:text-gray-200">
                            <input type="checkbox" wire:model.defer="formData.locale_selector.available_locales" value="en">
                            <span>English</span>
                        </label>
                    </div>
                </label>
            </div>
        </x-filament::section>

        <x-filament::section heading="Save actions">
            <x-filament::button type="submit">Save navigation</x-filament::button>
        </x-filament::section>
    </form>
</x-filament-panels::page>

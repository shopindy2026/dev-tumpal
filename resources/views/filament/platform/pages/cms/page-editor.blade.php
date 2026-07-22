<x-filament-panels::page>
    <div class="space-y-6">
        <x-filament::section heading="Page settings">
            <div class="grid gap-4 md:grid-cols-2 xl:grid-cols-3">
                <label class="space-y-2">
                    <span class="text-sm font-medium text-gray-700 dark:text-gray-200">Page name</span>
                    <x-filament::input.wrapper>
                        <x-filament::input wire:model.defer="pageForm.name" type="text" />
                    </x-filament::input.wrapper>
                    @error('pageForm.name') <p class="text-sm text-danger-600">{{ $message }}</p> @enderror
                </label>
                <label class="space-y-2">
                    <span class="text-sm font-medium text-gray-700 dark:text-gray-200">Page type</span>
                    <x-filament::input.wrapper>
                        <x-filament::input.select wire:model.defer="pageForm.page_type">
                            @foreach ($pageTypeOptions as $pageType)
                                <option value="{{ $pageType['value'] }}">{{ $pageType['label'] }}</option>
                            @endforeach
                        </x-filament::input.select>
                    </x-filament::input.wrapper>
                </label>
                <label class="space-y-2">
                    <span class="text-sm font-medium text-gray-700 dark:text-gray-200">Slug</span>
                    <x-filament::input.wrapper>
                        <x-filament::input wire:model.defer="pageForm.slug" type="text" />
                    </x-filament::input.wrapper>
                    @error('pageForm.slug') <p class="text-sm text-danger-600">{{ $message }}</p> @enderror
                </label>
                <div class="space-y-2">
                    <span class="text-sm font-medium text-gray-700 dark:text-gray-200">Status</span>
                    <div class="rounded-xl border border-gray-200 bg-white px-4 py-3 text-sm text-gray-700 dark:border-white/10 dark:bg-white/5 dark:text-gray-200">
                        {{ $pageForm['status'] }}
                    </div>
                </div>
                <div class="space-y-2">
                    <span class="text-sm font-medium text-gray-700 dark:text-gray-200">Locale visibility / support</span>
                    <div class="flex gap-4 rounded-xl border border-gray-200 bg-white px-4 py-3 dark:border-white/10 dark:bg-white/5">
                        <label class="flex items-center gap-2 text-sm text-gray-700 dark:text-gray-200">
                            <input type="checkbox" wire:model.defer="pageForm.locale_visibility_json.id">
                            <span>ID</span>
                        </label>
                        <label class="flex items-center gap-2 text-sm text-gray-700 dark:text-gray-200">
                            <input type="checkbox" wire:model.defer="pageForm.locale_visibility_json.en">
                            <span>EN</span>
                        </label>
                    </div>
                </div>
                <div class="space-y-2">
                    <span class="text-sm font-medium text-gray-700 dark:text-gray-200">Enabled state</span>
                    <div class="rounded-xl border border-gray-200 bg-white px-4 py-3 dark:border-white/10 dark:bg-white/5">
                        <label class="flex items-center gap-2 text-sm text-gray-700 dark:text-gray-200">
                            <input type="checkbox" wire:model.defer="pageForm.is_enabled">
                            <span>Page enabled</span>
                        </label>
                    </div>
                </div>
            </div>
            <div class="mt-4">
                <x-filament::button wire:click="savePageSettings">Save page settings</x-filament::button>
            </div>
        </x-filament::section>

        <x-filament::section heading="SEO settings">
            <div class="grid gap-4 md:grid-cols-2">
                @foreach ([
                    'seo_title_id' => 'Meta title (ID)',
                    'seo_title_en' => 'Meta title (EN)',
                    'seo_description_id' => 'Meta description (ID)',
                    'seo_description_en' => 'Meta description (EN)',
                    'og_title_id' => 'OG title (ID)',
                    'og_title_en' => 'OG title (EN)',
                    'og_description_id' => 'OG description (ID)',
                    'og_description_en' => 'OG description (EN)',
                    'og_image' => 'OG image',
                ] as $field => $label)
                    <label class="space-y-2">
                        <span class="text-sm font-medium text-gray-700 dark:text-gray-200">{{ $label }}</span>
                        <x-filament::input.wrapper>
                            <x-filament::input wire:model.defer="pageForm.{{ $field }}" type="text" />
                        </x-filament::input.wrapper>
                    </label>
                @endforeach
                <div class="md:col-span-2 rounded-xl border border-gray-200 bg-white px-4 py-3 dark:border-white/10 dark:bg-white/5">
                    <label class="flex items-center gap-2 text-sm text-gray-700 dark:text-gray-200">
                        <input type="checkbox" wire:model.defer="pageForm.is_noindex">
                        <span>Noindex</span>
                    </label>
                </div>
            </div>
        </x-filament::section>

        <x-filament::section heading="Sections list">
            <div class="space-y-4">
                <div class="flex flex-wrap items-end gap-3">
                    <div class="space-y-2">
                        <span class="text-sm font-medium text-gray-700 dark:text-gray-200">Add allowed section</span>
                        <x-filament::input.wrapper>
                            <x-filament::input.select wire:model="newSectionType">
                                <option value="">Select section type</option>
                                @foreach ($allowedSectionOptions as $sectionOption)
                                    <option value="{{ $sectionOption['value'] }}">{{ $sectionOption['label'] }}</option>
                                @endforeach
                            </x-filament::input.select>
                        </x-filament::input.wrapper>
                        @error('newSectionType') <p class="text-sm text-danger-600">{{ $message }}</p> @enderror
                    </div>
                    <x-filament::button wire:click="addSection">Add section</x-filament::button>
                </div>

                <div class="space-y-3">
                    @foreach ($pageRecord->sections as $section)
                        <div class="rounded-xl border {{ $selectedSection?->id === $section->id ? 'border-primary-500' : 'border-gray-200 dark:border-white/10' }} bg-white p-4 dark:bg-white/5">
                            <div class="flex flex-wrap items-center justify-between gap-3">
                                <div>
                                    <p class="font-medium text-gray-950 dark:text-white">{{ $section->section_type }}</p>
                                    <p class="text-sm text-gray-600 dark:text-gray-300">Order {{ $section->sort_order }} · {{ $section->is_enabled ? 'Enabled' : 'Disabled' }}</p>
                                </div>
                                <div class="flex flex-wrap gap-2">
                                    <x-filament::button size="sm" color="gray" outlined wire:click="selectSection({{ $section->id }})">Edit</x-filament::button>
                                    <x-filament::button size="sm" color="gray" outlined wire:click="moveSection({{ $section->id }}, 'up')">Up</x-filament::button>
                                    <x-filament::button size="sm" color="gray" outlined wire:click="moveSection({{ $section->id }}, 'down')">Down</x-filament::button>
                                    <x-filament::button size="sm" color="gray" outlined wire:click="toggleSection({{ $section->id }})">{{ $section->is_enabled ? 'Disable' : 'Enable' }}</x-filament::button>
                                    <x-filament::button size="sm" color="danger" outlined wire:click="removeSection({{ $section->id }})">Remove</x-filament::button>
                                </div>
                            </div>
                        </div>
                    @endforeach
                </div>
            </div>
        </x-filament::section>

        <x-filament::section heading="Section editor">
            @if ($selectedSection && $selectedSectionDefinition)
                <div class="space-y-4">
                    <div>
                        <p class="font-medium text-gray-950 dark:text-white">{{ $selectedSectionDefinition['label'] }}</p>
                        <p class="text-sm text-gray-600 dark:text-gray-300">{{ $selectedSection->section_type }}</p>
                    </div>
                    <div class="grid gap-4 md:grid-cols-2">
                        @foreach ($selectedSectionDefinition['fields'] as $field)
                            <label class="space-y-2 {{ $field['type'] === 'textarea' ? 'md:col-span-2' : '' }}">
                                <span class="text-sm font-medium text-gray-700 dark:text-gray-200">{{ $field['label'] }}</span>
                                <x-filament::input.wrapper>
                                    @if ($field['type'] === 'select')
                                        <x-filament::input.select wire:model.defer="selectedSectionForm.{{ $field['key'] }}">
                                            <option value="">Select option</option>
                                            @foreach ($field['options'] as $optionValue => $optionLabel)
                                                <option value="{{ $optionValue }}">{{ $optionLabel }}</option>
                                            @endforeach
                                        </x-filament::input.select>
                                    @elseif ($field['type'] === 'textarea')
                                        <textarea wire:model.defer="selectedSectionForm.{{ $field['key'] }}" rows="4" class="fi-input block w-full border-none bg-transparent px-3 py-2 text-sm text-gray-950 outline-none ring-0 placeholder:text-gray-400 dark:text-white"></textarea>
                                    @elseif ($field['type'] === 'tags')
                                        <x-filament::input wire:model.defer="selectedSectionForm.{{ $field['key'] }}" type="text" placeholder="Comma-separated values" />
                                    @else
                                        <x-filament::input wire:model.defer="selectedSectionForm.{{ $field['key'] }}" type="text" />
                                    @endif
                                </x-filament::input.wrapper>
                            </label>
                        @endforeach
                    </div>
                    <x-filament::button wire:click="saveSelectedSection">Save section draft</x-filament::button>
                </div>
            @else
                <p class="text-sm text-gray-600 dark:text-gray-300">Select a section to edit its structured draft content.</p>
            @endif
        </x-filament::section>

        <x-filament::section heading="Publish actions">
            <div class="flex flex-wrap items-center justify-between gap-4">
                <div class="text-sm text-gray-600 dark:text-gray-300">
                    <p>Last published: {{ $pageRecord->published_at?->format('Y-m-d H:i') ?: 'Not published yet' }}</p>
                    <p>Published by: {{ $pageRecord->publishedBy?->name ?? $pageRecord->publishedBy?->email ?? '—' }}</p>
                </div>
                <div class="flex gap-3">
                    <x-filament::button color="gray" outlined wire:click="saveDraft">Save draft</x-filament::button>
                    <x-filament::button wire:click="publishPage">Publish</x-filament::button>
                </div>
            </div>
            @error('publish') <p class="mt-3 text-sm text-danger-600">{{ $message }}</p> @enderror
        </x-filament::section>

        <x-filament::section heading="Audit / last updated context">
            <div class="grid gap-4 md:grid-cols-2">
                <div class="rounded-xl border border-gray-200 bg-white p-4 text-sm text-gray-600 dark:border-white/10 dark:bg-white/5 dark:text-gray-300">
                    <p class="font-medium text-gray-950 dark:text-white">Draft updated</p>
                    <p>{{ $pageRecord->draft_updated_at?->format('Y-m-d H:i') ?: 'Not updated yet' }}</p>
                    <p>{{ $pageRecord->draftUpdatedBy?->name ?? $pageRecord->draftUpdatedBy?->email ?? '—' }}</p>
                </div>
                <div class="rounded-xl border border-gray-200 bg-white p-4 text-sm text-gray-600 dark:border-white/10 dark:bg-white/5 dark:text-gray-300">
                    <p class="font-medium text-gray-950 dark:text-white">Published</p>
                    <p>{{ $pageRecord->published_at?->format('Y-m-d H:i') ?: 'Not published yet' }}</p>
                    <p>{{ $pageRecord->publishedBy?->name ?? $pageRecord->publishedBy?->email ?? '—' }}</p>
                </div>
            </div>
        </x-filament::section>
    </div>
</x-filament-panels::page>

<x-filament-panels::page>
    <div class="space-y-6">
        <x-filament::section heading="Filters">
            <form method="GET" action="{{ url('/platform/cms/faq') }}" class="grid gap-4 md:grid-cols-3">
                <label class="space-y-2">
                    <span class="text-sm font-medium text-gray-700 dark:text-gray-200">Search</span>
                    <x-filament::input.wrapper>
                        <x-filament::input type="text" name="search" value="{{ $filters['search'] }}" placeholder="Question or category" />
                    </x-filament::input.wrapper>
                </label>
                <label class="space-y-2">
                    <span class="text-sm font-medium text-gray-700 dark:text-gray-200">Category</span>
                    <x-filament::input.wrapper>
                        <x-filament::input type="text" name="category" value="{{ $filters['category'] }}" placeholder="general, pricing, support" />
                    </x-filament::input.wrapper>
                </label>
                <div class="flex items-end gap-3">
                    <x-filament::button type="submit">Apply filters</x-filament::button>
                    <x-filament::button tag="a" href="{{ url('/platform/cms/faq') }}" color="gray" outlined>Reset</x-filament::button>
                </div>
            </form>
        </x-filament::section>

        <x-filament::section heading="FAQ list">
            @php
                $faqListQuery = ['page' => $items->currentPage()];

                if ($filters['search'] !== '') {
                    $faqListQuery['search'] = $filters['search'];
                }

                if ($filters['category'] !== '') {
                    $faqListQuery['category'] = $filters['category'];
                }
            @endphp

            <div class="space-y-3">
                @foreach ($items as $item)
                    <div class="rounded-xl border border-gray-200 bg-white p-4 dark:border-white/10 dark:bg-white/5">
                        <div class="flex flex-wrap items-center justify-between gap-3">
                            <div>
                                <p class="font-medium text-gray-950 dark:text-white">{{ $item->question_en }}</p>
                                <p class="text-sm text-gray-600 dark:text-gray-300">{{ $item->category }} · sort {{ $item->sort_order }}</p>
                            </div>
                            <div class="flex flex-wrap gap-2">
                                <x-filament::button tag="a" :href="url('/platform/cms/faq').'?'.http_build_query([...$faqListQuery, 'selected_faq' => $item->id]).'#faq-editor'" size="sm" color="gray" outlined>Edit</x-filament::button>
                                <x-filament::button size="sm" color="gray" outlined wire:click="moveFaq({{ $item->id }}, 'up')">Up</x-filament::button>
                                <x-filament::button size="sm" color="gray" outlined wire:click="moveFaq({{ $item->id }}, 'down')">Down</x-filament::button>
                                <x-filament::button size="sm" color="danger" outlined wire:click="deleteFaq({{ $item->id }})" wire:confirm="Delete this FAQ item? This cannot be undone.">Delete</x-filament::button>
                            </div>
                        </div>
                    </div>
                @endforeach
            </div>
            <div class="mt-4">{{ $items->links() }}</div>
        </x-filament::section>

        <x-filament::section id="faq-editor" heading="FAQ editor">
            <div class="mb-4">
                <x-filament::button color="gray" outlined wire:click="createNew">New FAQ item</x-filament::button>
            </div>
            <div class="grid gap-4 md:grid-cols-2">
                @foreach (['category' => 'Category', 'faq_group' => 'FAQ group', 'question_id' => 'Question (ID)', 'question_en' => 'Question (EN)', 'answer_id' => 'Answer (ID)', 'answer_en' => 'Answer (EN)', 'sort_order' => 'Sort order'] as $field => $label)
                    <label class="space-y-2 {{ str_starts_with($field, 'answer_') ? 'md:col-span-2' : '' }}">
                        <span class="text-sm font-medium text-gray-700 dark:text-gray-200">{{ $label }}</span>
                        <x-filament::input.wrapper>
                            @if (str_starts_with($field, 'answer_'))
                                <textarea wire:model.defer="editorForm.{{ $field }}" rows="4" class="fi-input block w-full border-none bg-transparent px-3 py-2 text-sm text-gray-950 outline-none ring-0 placeholder:text-gray-400 dark:text-white"></textarea>
                            @else
                                <x-filament::input wire:model.defer="editorForm.{{ $field }}" type="text" />
                            @endif
                        </x-filament::input.wrapper>
                    </label>
                @endforeach
                <div class="rounded-xl border border-gray-200 bg-white p-4 dark:border-white/10 dark:bg-white/5">
                    <label class="flex items-center gap-2 text-sm text-gray-700 dark:text-gray-200">
                        <input type="checkbox" wire:model.defer="editorForm.is_visible">
                        <span>Visible</span>
                    </label>
                    <label class="mt-3 flex items-center gap-2 text-sm text-gray-700 dark:text-gray-200">
                        <input type="checkbox" wire:model.defer="editorForm.is_featured_home">
                        <span>Featured Home</span>
                    </label>
                    <label class="mt-3 flex items-center gap-2 text-sm text-gray-700 dark:text-gray-200">
                        <input type="checkbox" wire:model.defer="editorForm.is_featured_pricing">
                        <span>Featured Pricing</span>
                    </label>
                </div>
            </div>
            <div class="mt-4 flex flex-wrap gap-3">
                <x-filament::button wire:click="saveFaq">Save FAQ item</x-filament::button>
                @if ($selectedFaq)
                    <x-filament::button color="danger" outlined wire:click="deleteFaq({{ $selectedFaq->id }})" wire:confirm="Delete this FAQ item? This cannot be undone.">Delete FAQ item</x-filament::button>
                @endif
            </div>
        </x-filament::section>

        <x-filament::section heading="Ordering / visibility controls">
            <p class="text-sm text-gray-600 dark:text-gray-300">
                Ordering and visibility are controlled per FAQ item so homepage previews, pricing support content, and full FAQ pages can reuse the same structured source.
            </p>
        </x-filament::section>
    </div>
</x-filament-panels::page>

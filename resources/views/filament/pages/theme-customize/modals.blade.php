<x-filament::modal id="theme-add-section-modal" :heading="__('Add section')" :description="__('Choose which section to add to your draft homepage.')" width="md">
    <div class="grid gap-4">
        <div class="grid gap-1.5">
            <label for="new_section_type" class="text-sm font-medium text-gray-950 dark:text-white">{{ __('Section type') }}</label>
            <x-filament::input.wrapper>
                <x-filament::input.select id="new_section_type" x-model="newSectionType">
                    @foreach ($this->sectionTypeOptions as $sectionType => $sectionLabel)
                        <option value="{{ $sectionType }}">{{ $sectionLabel }}</option>
                    @endforeach
                </x-filament::input.select>
            </x-filament::input.wrapper>
        </div>
    </div>

    <x-slot name="footer">
        <div class="flex justify-end gap-3">
            <x-filament::button type="button" color="gray" outlined x-on:click="$dispatch('close-modal', { id: 'theme-add-section-modal' })">
                {{ __('Cancel') }}
            </x-filament::button>
            <x-filament::button type="button" x-on:click="addSelectedSection()">
                {{ __('Add section') }}
            </x-filament::button>
        </div>
    </x-slot>
</x-filament::modal>

<x-filament::modal id="theme-remove-section-modal" :heading="__('Remove section')" :description="__('Remove this section from your draft homepage?')" width="md">
    <x-slot name="footer">
        <div class="flex justify-end gap-3">
            <x-filament::button type="button" color="gray" outlined x-on:click="$dispatch('close-modal', { id: 'theme-remove-section-modal' })">
                {{ __('Cancel') }}
            </x-filament::button>
            <x-filament::button type="button" color="danger" x-on:click="confirmRemove()">
                {{ __('Remove') }}
            </x-filament::button>
        </div>
    </x-slot>
</x-filament::modal>

<x-filament::modal id="theme-publish-modal" :heading="__('Publish storefront')" :description="__('Publish your current draft homepage changes?')" slide-over width="lg" sticky-header>
    <div class="grid gap-3">
        <p class="text-sm text-gray-600 dark:text-gray-300">{{ __('Publishing copies the current draft homepage layout to the live version customers see.') }}</p>
        <p class="text-sm text-gray-600 dark:text-gray-300">{{ __('If your store has at least one product, this action also publishes storefront browsing. Checkout availability is still controlled separately by payments and billing.') }}</p>
    </div>

    <x-slot name="footer">
        <div class="flex justify-end gap-3">
            <x-filament::button type="button" color="gray" outlined x-on:click="$dispatch('close-modal', { id: 'theme-publish-modal' })">
                {{ __('Cancel') }}
            </x-filament::button>
            <x-filament::button type="button" x-bind:disabled="isSubmitting" x-on:click="submitPublish()">
                {{ __('Publish') }}
            </x-filament::button>
        </div>
    </x-slot>
</x-filament::modal>

<x-filament-panels::page>
    <div class="space-y-6">
        @if (! empty($validationErrors))
            <x-filament::section heading="Save error">
                <div class="rounded-xl border border-danger-200 bg-danger-50 p-4 text-sm text-danger-700 dark:border-danger-500/30 dark:bg-danger-500/10 dark:text-danger-200">
                    <p class="font-semibold">Pricing was not saved. Fix the highlighted fields and try again.</p>
                    <ul class="mt-3 list-disc space-y-1 ps-5">
                        @foreach ($validationErrors as $message)
                            <li>{{ $message }}</li>
                        @endforeach
                    </ul>
                </div>
            </x-filament::section>
        @endif

        <form wire:submit.prevent="savePricing" class="space-y-6">
            <x-filament::section heading="Pricing behavior">
                <p class="mb-5 text-sm text-gray-600 dark:text-gray-300">
                    These values are used when merchants click <span class="font-semibold">Renew now</span> or <span class="font-semibold">Restore domain</span> for Shopindy-managed domains.
                </p>

                <div class="grid gap-4 md:grid-cols-2 xl:grid-cols-3">
                    <label class="space-y-2 rounded-xl border border-gray-200 bg-white p-4 dark:border-white/10 dark:bg-white/5">
                        <div class="flex items-center justify-between gap-3">
                            <span class="text-sm font-semibold text-gray-950 dark:text-white">Currency</span>
                            <x-filament::badge color="gray">Editable</x-filament::badge>
                        </div>
                        <x-filament::input.wrapper>
                            <x-filament::input
                                type="text"
                                maxlength="3"
                                wire:model.live.debounce.500ms="formData.currency"
                            />
                        </x-filament::input.wrapper>
                        <p class="text-xs text-gray-500 dark:text-gray-400">Use a 3-letter currency code. Current lifecycle checkout expects IDR.</p>
                        @error('formData.currency')
                            <p class="text-sm text-danger-600 dark:text-danger-400">{{ $message }}</p>
                        @enderror
                    </label>

                    <label class="space-y-2 rounded-xl border border-gray-200 bg-white p-4 dark:border-white/10 dark:bg-white/5">
                        <div class="flex items-center justify-between gap-3">
                            <span class="text-sm font-semibold text-gray-950 dark:text-white">Restore multiplier</span>
                            <x-filament::badge color="gray">Editable</x-filament::badge>
                        </div>
                        <x-filament::input.wrapper>
                            <x-filament::input
                                type="number"
                                min="1"
                                max="20"
                                wire:model.live.debounce.500ms="formData.restore_multiplier"
                            />
                        </x-filament::input.wrapper>
                        <p class="text-xs text-gray-500 dark:text-gray-400">Used only when a TLD does not have an explicit restore override. Adjust it to match your current ResellerCamp restore pricing policy.</p>
                        @error('formData.restore_multiplier')
                            <p class="text-sm text-danger-600 dark:text-danger-400">{{ $message }}</p>
                        @enderror
                    </label>
                </div>
            </x-filament::section>

            <x-filament::section heading="Renewal pricing matrix">
                <p class="mb-5 text-sm text-gray-600 dark:text-gray-300">
                    Enter a JSON object keyed by TLD. Example: <code>{"com": 185000, "id": 225000, "co.id": 275000}</code>
                </p>

                <label class="space-y-2">
                    <x-filament::input.wrapper>
                        <textarea wire:model.live.debounce.500ms="formData.renewal_amounts_json" rows="12" class="fi-input block w-full border-none bg-transparent px-3 py-2 text-sm text-gray-950 outline-none ring-0 placeholder:text-gray-400 dark:text-white"></textarea>
                    </x-filament::input.wrapper>
                    @error('formData.renewal_amounts_json')
                        <p class="text-sm text-danger-600 dark:text-danger-400">{{ $message }}</p>
                    @enderror
                </label>
            </x-filament::section>

            <x-filament::section heading="Restore pricing overrides">
                <p class="mb-5 text-sm text-gray-600 dark:text-gray-300">
                    Optional JSON object keyed by TLD. Leave a TLD out if restore should use the multiplier from renewal pricing.
                </p>

                <label class="space-y-2">
                    <x-filament::input.wrapper>
                        <textarea wire:model.live.debounce.500ms="formData.restore_amounts_json" rows="12" class="fi-input block w-full border-none bg-transparent px-3 py-2 text-sm text-gray-950 outline-none ring-0 placeholder:text-gray-400 dark:text-white"></textarea>
                    </x-filament::input.wrapper>
                    @error('formData.restore_amounts_json')
                        <p class="text-sm text-danger-600 dark:text-danger-400">{{ $message }}</p>
                    @enderror
                </label>
            </x-filament::section>

            <x-filament::section heading="Save actions">
                <div class="flex flex-col gap-3 sm:flex-row">
                    <x-filament::button type="submit" size="sm" :disabled="! $isDirty" wire:loading.attr="disabled">
                        Save managed domain pricing
                    </x-filament::button>

                    <x-filament::button
                        type="button"
                        size="sm"
                        color="gray"
                        outlined
                        :disabled="! $isDirty"
                        wire:click="resetUnsavedChanges"
                        wire:loading.attr="disabled"
                    >
                        Reset unsaved changes
                    </x-filament::button>
                </div>
            </x-filament::section>
        </form>
    </div>
</x-filament-panels::page>

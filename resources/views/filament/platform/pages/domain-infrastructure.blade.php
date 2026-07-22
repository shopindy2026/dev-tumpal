@php
    use Illuminate\Support\Arr;

    $primaryHost = data_get($persistedData, 'default_primary_host', 'apex');
@endphp

<x-filament-panels::page>
    <div class="space-y-6">
        @if (! empty($validationErrors))
            <x-filament::section heading="Save error">
                <div class="rounded-xl border border-danger-200 bg-danger-50 p-4 text-sm text-danger-700 dark:border-danger-500/30 dark:bg-danger-500/10 dark:text-danger-200">
                    <p class="font-semibold">Domain infrastructure was not saved. Fix the highlighted fields and try again.</p>
                    <ul class="mt-3 list-disc space-y-1 ps-5">
                        @foreach (Arr::wrap($validationErrors) as $message)
                            <li>{{ is_array($message) ? implode(' ', Arr::wrap($message)) : $message }}</li>
                        @endforeach
                    </ul>
                </div>
            </x-filament::section>
        @endif

        <form wire:submit.prevent="saveInfrastructure" class="space-y-6">
            <x-filament::section heading="Storefront hostname">
                <p class="mb-5 text-sm text-gray-600 dark:text-gray-300">
                    Set the shared storefront hostname that managed domains point toward before apex and `www` activation.
                </p>

                <div class="grid gap-4 md:grid-cols-2">
                    <label class="space-y-2 rounded-xl border border-gray-200 bg-white p-4 dark:border-white/10 dark:bg-white/5">
                        <div class="flex items-center justify-between gap-3">
                            <span class="text-sm font-semibold text-gray-950 dark:text-white">Storefront hostname</span>
                            <x-filament::badge color="gray">Editable</x-filament::badge>
                        </div>
                        <x-filament::input.wrapper>
                            <x-filament::input
                                type="text"
                                wire:model.live.debounce.500ms="formData.storefront_hostname"
                                placeholder="stores.shopindy.com"
                            />
                        </x-filament::input.wrapper>
                        <p class="text-xs text-gray-500 dark:text-gray-400">Use a valid hostname such as `stores.shopindy.com`. This value is stored through platform settings.</p>
                        @error('formData.storefront_hostname')
                            <p class="text-sm text-danger-600 dark:text-danger-400">{{ $message }}</p>
                        @enderror
                    </label>

                    <div class="space-y-2 rounded-xl border border-gray-200 bg-white p-4 dark:border-white/10 dark:bg-white/5">
                        <div class="flex items-center justify-between gap-3">
                            <span class="text-sm font-semibold text-gray-950 dark:text-white">Primary host</span>
                            <x-filament::badge color="success">Locked</x-filament::badge>
                        </div>
                        <div class="rounded-lg border border-dashed border-gray-300 px-4 py-3 text-sm text-gray-600 dark:border-white/20 dark:text-gray-300">
                            <div class="text-base font-semibold text-gray-950 dark:text-white">{{ $primaryHost }}</div>
                            <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">This setting is fixed to apex-first routing and is always saved as `apex`.</p>
                        </div>
                        @error('formData.default_primary_host')
                            <p class="text-sm text-danger-600 dark:text-danger-400">{{ $message }}</p>
                        @enderror
                    </div>
                </div>
            </x-filament::section>

            <x-filament::section heading="Apex DNS targets">
                <p class="mb-5 text-sm text-gray-600 dark:text-gray-300">
                    Enter JSON arrays of IP addresses. These values are copied into DNS provisioning and readiness checks for apex storefront activation.
                </p>

                <div class="grid gap-4 xl:grid-cols-2">
                    <label class="space-y-2 rounded-xl border border-gray-200 bg-white p-4 dark:border-white/10 dark:bg-white/5">
                        <div class="flex items-center justify-between gap-3">
                            <span class="text-sm font-semibold text-gray-950 dark:text-white">Apex IPv4 targets</span>
                            <x-filament::badge color="gray">JSON array</x-filament::badge>
                        </div>
                        <x-filament::input.wrapper>
                            <textarea
                                wire:model.live.debounce.500ms="formData.apex_ipv4_targets_json"
                                rows="12"
                                class="fi-input block w-full border-none bg-transparent px-3 py-2 text-sm text-gray-950 outline-none ring-0 placeholder:text-gray-400 dark:text-white"
                                placeholder='["203.0.113.10", "203.0.113.11"]'
                            ></textarea>
                        </x-filament::input.wrapper>
                        <p class="text-xs text-gray-500 dark:text-gray-400">Use IPv4 addresses only. Leave the array empty if no IPv4 targets are ready yet.</p>
                        @error('formData.apex_ipv4_targets_json')
                            <p class="text-sm text-danger-600 dark:text-danger-400">{{ $message }}</p>
                        @enderror
                    </label>

                    <label class="space-y-2 rounded-xl border border-gray-200 bg-white p-4 dark:border-white/10 dark:bg-white/5">
                        <div class="flex items-center justify-between gap-3">
                            <span class="text-sm font-semibold text-gray-950 dark:text-white">Apex IPv6 targets</span>
                            <x-filament::badge color="gray">JSON array</x-filament::badge>
                        </div>
                        <x-filament::input.wrapper>
                            <textarea
                                wire:model.live.debounce.500ms="formData.apex_ipv6_targets_json"
                                rows="12"
                                class="fi-input block w-full border-none bg-transparent px-3 py-2 text-sm text-gray-950 outline-none ring-0 placeholder:text-gray-400 dark:text-white"
                                placeholder='["2001:db8::10"]'
                            ></textarea>
                        </x-filament::input.wrapper>
                        <p class="text-xs text-gray-500 dark:text-gray-400">Use IPv6 addresses only. Leave the array empty if no IPv6 targets are ready yet.</p>
                        @error('formData.apex_ipv6_targets_json')
                            <p class="text-sm text-danger-600 dark:text-danger-400">{{ $message }}</p>
                        @enderror
                    </label>
                </div>
            </x-filament::section>

            <x-filament::section heading="Save actions">
                <div class="flex flex-col gap-3 sm:flex-row">
                    <x-filament::button type="submit" size="sm" :disabled="! $isDirty" wire:loading.attr="disabled">
                        Save domain infrastructure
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

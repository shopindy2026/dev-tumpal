<x-filament-panels::page>
    <form wire:submit.prevent="savePricingContent" class="space-y-6">
        <x-filament::section heading="Pricing truth summary">
            <div class="grid gap-4 md:grid-cols-2 xl:grid-cols-4">
                @foreach ([
                    'Trial days' => $pricingTruth['trial_days'],
                    'Intro price' => 'IDR '.number_format((int) $pricingTruth['intro_price_amount']),
                    'Standard monthly' => 'IDR '.number_format((int) $pricingTruth['standard_monthly_price_amount']),
                    'Grace period days' => $pricingTruth['grace_period_days'],
                ] as $label => $value)
                    <div class="rounded-xl border border-gray-200 bg-white p-4 dark:border-white/10 dark:bg-white/5">
                        <p class="text-sm font-medium text-gray-600 dark:text-gray-300">{{ $label }}</p>
                        <p class="mt-2 text-xl font-semibold text-gray-950 dark:text-white">{{ $value }}</p>
                    </div>
                @endforeach
            </div>
        </x-filament::section>

        <x-filament::section heading="Pricing copy/content">
            <div class="grid gap-4 md:grid-cols-2">
                @foreach (['hero_title_id' => 'Hero title (ID)', 'hero_title_en' => 'Hero title (EN)', 'hero_body_id' => 'Hero body (ID)', 'hero_body_en' => 'Hero body (EN)'] as $field => $label)
                    <label class="space-y-2 {{ str_contains($field, 'body') ? 'md:col-span-2' : '' }}">
                        <span class="text-sm font-medium text-gray-700 dark:text-gray-200">{{ $label }}</span>
                        <x-filament::input.wrapper>
                            @if (str_contains($field, 'body'))
                                <textarea wire:model.defer="formData.{{ $field }}" rows="4" class="fi-input block w-full border-none bg-transparent px-3 py-2 text-sm text-gray-950 outline-none ring-0 placeholder:text-gray-400 dark:text-white"></textarea>
                            @else
                                <x-filament::input wire:model.defer="formData.{{ $field }}" type="text" />
                            @endif
                        </x-filament::input.wrapper>
                    </label>
                @endforeach
            </div>
        </x-filament::section>

        <x-filament::section heading="Pricing FAQ / support content">
            <div class="grid gap-4 md:grid-cols-2">
                @foreach (['support_title_id' => 'Support title (ID)', 'support_title_en' => 'Support title (EN)', 'support_body_id' => 'Support body (ID)', 'support_body_en' => 'Support body (EN)', 'sales_cta_label_id' => 'Sales CTA label (ID)', 'sales_cta_label_en' => 'Sales CTA label (EN)', 'sales_cta_url' => 'Sales CTA URL'] as $field => $label)
                    <label class="space-y-2 {{ str_contains($field, 'body') ? 'md:col-span-2' : '' }}">
                        <span class="text-sm font-medium text-gray-700 dark:text-gray-200">{{ $label }}</span>
                        <x-filament::input.wrapper>
                            @if (str_contains($field, 'body'))
                                <textarea wire:model.defer="formData.{{ $field }}" rows="4" class="fi-input block w-full border-none bg-transparent px-3 py-2 text-sm text-gray-950 outline-none ring-0 placeholder:text-gray-400 dark:text-white"></textarea>
                            @else
                                <x-filament::input wire:model.defer="formData.{{ $field }}" type="text" />
                            @endif
                        </x-filament::input.wrapper>
                    </label>
                @endforeach
            </div>
        </x-filament::section>

        <x-filament::section heading="Save actions">
            <x-filament::button type="submit">Save pricing content</x-filament::button>
        </x-filament::section>

        <x-filament::section heading="Help note">
            <p class="text-sm text-gray-600 dark:text-gray-300">
                Pricing truth remains owned by platform system settings. This screen only manages marketing copy and supporting content around those values.
            </p>
        </x-filament::section>
    </form>
</x-filament-panels::page>

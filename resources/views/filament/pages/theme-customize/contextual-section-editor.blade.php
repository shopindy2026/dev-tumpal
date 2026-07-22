<section
    class="rounded-2xl border border-primary-200 bg-white p-4 shadow-sm ring-1 ring-primary-500/20 dark:border-primary-500/30 dark:bg-gray-900"
    x-on:input.debounce.250ms.stop="queuePreviewUpdate()"
    x-on:change.stop="queuePreviewUpdate()"
    data-theme-contextual-section-editor
>
    <div class="mb-4 flex items-start justify-between gap-3">
        <div class="min-w-0">
            <div class="mb-3">
                <x-filament::button type="button" color="gray" outlined size="sm" icon="heroicon-m-arrow-left" x-on:click="showSectionsTab()" data-theme-context-section-back-action>
                    {{ __('Kembali ke bagian') }}
                </x-filament::button>
            </div>
            <h2 class="truncate text-sm font-semibold text-gray-950 dark:text-white" x-text="activeSection ? sectionLabel(activeSection.type) : copy.sectionSettings"></h2>
            <p class="mt-1 text-xs leading-5 text-gray-500 dark:text-gray-400">{{ __('Edit the selected homepage section. Changes update the preview instantly.') }}</p>
        </div>

        <x-filament::button type="button" color="gray" outlined size="sm" x-on:click="showSectionsTab()">
            {{ __('Done') }}
        </x-filament::button>
    </div>

    <div class="grid gap-4">
        <x-filament::section compact secondary :heading="__('Tampilkan')" data-theme-section-visibility-control>
            <x-slot name="afterHeader">
                <button
                    type="button"
                    class="fi-toggle"
                    x-bind:class="isActiveSectionEnabled()
                        ? 'fi-toggle-on fi-color fi-color-primary fi-bg-color-600 fi-text-color-0 dark:fi-bg-color-500 dark:fi-text-color-0'
                        : 'fi-toggle-off'"
                    x-bind:aria-checked="isActiveSectionEnabled().toString()"
                    x-bind:disabled="isSubmitting"
                    x-on:click="toggleActiveSectionEnabled()"
                    role="switch"
                    data-theme-context-section-visibility-toggle
                >
                    <div>
                        <div aria-hidden="true"></div>
                        <div aria-hidden="true"></div>
                    </div>
                    <span class="sr-only">{{ __('Sembunyikan bagian') }}</span>
                </button>
            </x-slot>

        </x-filament::section>

        <template x-if="activeSection.type === 'announcement_bar'">
            <div class="grid gap-4">
                <div class="grid gap-1.5">
                    <label class="text-sm font-medium text-gray-950 dark:text-white">{{ __('Text') }}</label>
                    <x-filament::input.wrapper>
                        <x-filament::input type="text" x-model="activeSection.settings.text" />
                    </x-filament::input.wrapper>
                </div>
                <div class="grid gap-1.5">
                    <label class="text-sm font-medium text-gray-950 dark:text-white">{{ __('Link label') }}</label>
                    <x-filament::input.wrapper>
                        <x-filament::input type="text" x-model="activeSection.settings.link_label" />
                    </x-filament::input.wrapper>
                </div>
                <div class="grid gap-1.5">
                    <label class="text-sm font-medium text-gray-950 dark:text-white">{{ __('Link URL') }}</label>
                    <x-filament::input.wrapper>
                        <x-filament::input type="text" x-model="activeSection.settings.link_url" />
                    </x-filament::input.wrapper>
                </div>
            </div>
        </template>

        <template x-if="activeSection.type === 'hero'">
            <div class="grid gap-4">
                <div class="grid gap-1.5">
                    <label class="text-sm font-medium text-gray-950 dark:text-white">{{ __('Eyebrow label') }}</label>
                    <x-filament::input.wrapper>
                        <x-filament::input type="text" x-model="activeSection.settings.eyebrow" />
                    </x-filament::input.wrapper>
                </div>
                <div class="grid gap-1.5">
                    <label class="text-sm font-medium text-gray-950 dark:text-white">{{ __('Heading') }}</label>
                    <x-filament::input.wrapper>
                        <x-filament::input type="text" x-model="activeSection.settings.heading" />
                    </x-filament::input.wrapper>
                </div>
                <div class="grid gap-1.5">
                    <label class="text-sm font-medium text-gray-950 dark:text-white">{{ __('Subheading') }}</label>
                    <textarea rows="4" class="block w-full rounded-xl border border-gray-300 bg-white px-3 py-2 text-sm text-gray-950 shadow-sm outline-none ring-primary-500/50 transition focus:border-primary-500 focus:ring-2 dark:border-gray-700 dark:bg-gray-900 dark:text-white" x-model="activeSection.settings.subheading"></textarea>
                </div>
                @include('filament.pages.theme-customize.image-upload-control')
                <div class="grid gap-3 md:grid-cols-2">
                    <div class="grid gap-1.5">
                        <label class="text-sm font-medium text-gray-950 dark:text-white">{{ __('Primary CTA label') }}</label>
                        <x-filament::input.wrapper>
                            <x-filament::input type="text" x-model="activeSection.settings.primary_cta_label" />
                        </x-filament::input.wrapper>
                    </div>
                    <div class="grid gap-1.5">
                        <label class="text-sm font-medium text-gray-950 dark:text-white">{{ __('Primary CTA URL') }}</label>
                        <x-filament::input.wrapper>
                            <x-filament::input type="text" x-model="activeSection.settings.primary_cta_url" />
                        </x-filament::input.wrapper>
                    </div>
                    <div class="grid gap-1.5">
                        <label class="text-sm font-medium text-gray-950 dark:text-white">{{ __('Secondary CTA label') }}</label>
                        <x-filament::input.wrapper>
                            <x-filament::input type="text" x-model="activeSection.settings.secondary_cta_label" />
                        </x-filament::input.wrapper>
                    </div>
                    <div class="grid gap-1.5">
                        <label class="text-sm font-medium text-gray-950 dark:text-white">{{ __('Secondary CTA URL') }}</label>
                        <x-filament::input.wrapper>
                            <x-filament::input type="text" x-model="activeSection.settings.secondary_cta_url" />
                        </x-filament::input.wrapper>
                    </div>
                </div>
            </div>
        </template>

        <template x-if="activeSection.type === 'collections_grid'">
            <div class="grid gap-4">
                <div class="grid gap-1.5">
                    <label class="text-sm font-medium text-gray-950 dark:text-white">{{ __('Heading') }}</label>
                    <x-filament::input.wrapper>
                        <x-filament::input type="text" x-model="activeSection.settings.heading" />
                    </x-filament::input.wrapper>
                </div>
                <div class="grid gap-1.5">
                    <label class="text-sm font-medium text-gray-950 dark:text-white">{{ __('Selected collections') }}</label>
                    <div class="rounded-xl border border-dashed border-gray-300 bg-gray-50 px-3 py-3 text-sm text-gray-600 dark:border-white/15 dark:bg-white/5 dark:text-gray-300" x-show="availableCollections.length === 0" data-theme-section-empty-state>
                        {{ __('No collections available yet. Create collections first, then come back to connect them here.') }}
                    </div>
                    <x-filament::input.wrapper>
                        <select multiple class="w-full border-none bg-transparent text-sm" x-model="activeSection.settings.collection_ids">
                            @foreach ($this->availableCollections as $collection)
                                <option value="{{ $collection['id'] }}">{{ $collection['name'] }}</option>
                            @endforeach
                        </select>
                    </x-filament::input.wrapper>
                </div>
                <div class="grid gap-1.5">
                    <label class="text-sm font-medium text-gray-950 dark:text-white">{{ __('Max items or layout count') }}</label>
                    <x-filament::input.wrapper>
                        <x-filament::input type="number" min="1" x-model="activeSection.settings.max_items" />
                    </x-filament::input.wrapper>
                </div>
                <div class="grid gap-3">
                    <div class="flex items-center justify-between gap-3">
                        <label class="text-sm font-medium text-gray-950 dark:text-white">{{ __('Theme demo collections') }}</label>
                        <x-filament::button type="button" color="gray" outlined size="sm" x-on:click="addRepeaterItem('items', repeaterTemplateFor(activeSection.type))">{{ __('Add item') }}</x-filament::button>
                    </div>
                    <template x-for="(item, itemIndex) in activeSection.settings.items" x-bind:key="'collection-demo-' + itemIndex">
                        <div class="rounded-2xl border border-gray-200 bg-white p-4 shadow-sm dark:border-white/10 dark:bg-gray-900">
                            <div class="grid gap-3">
                                <div class="grid gap-1.5">
                                    <label class="text-sm font-medium text-gray-950 dark:text-white">{{ __('Name') }}</label>
                                    <x-filament::input.wrapper>
                                        <x-filament::input type="text" x-model="item.name" />
                                    </x-filament::input.wrapper>
                                </div>
                                <div class="grid gap-1.5">
                                    <label class="text-sm font-medium text-gray-950 dark:text-white">{{ __('Helper text') }}</label>
                                    <x-filament::input.wrapper>
                                        <x-filament::input type="text" x-model="item.description" />
                                    </x-filament::input.wrapper>
                                </div>
                                @include('filament.pages.theme-customize.image-upload-control', [
                                    'itemIndex' => 'itemIndex',
                                    'helper' => __('Recommended: 1200 x 1500 px. JPG, PNG, or WEBP up to 5 MB.'),
                                ])
                                <div class="grid gap-1.5">
                                    <label class="text-sm font-medium text-gray-950 dark:text-white">{{ __('Link URL') }}</label>
                                    <x-filament::input.wrapper>
                                        <x-filament::input type="text" x-model="item.url" />
                                    </x-filament::input.wrapper>
                                </div>
                                <div class="flex justify-end">
                                    <x-filament::button type="button" color="danger" outlined size="sm" x-on:click="removeRepeaterItem('items', itemIndex)">{{ __('Remove item') }}</x-filament::button>
                                </div>
                            </div>
                        </div>
                    </template>
                </div>
            </div>
        </template>

        <template x-if="activeSection.type === 'featured_products'">
            <div class="grid gap-4">
                <div class="grid gap-1.5">
                    <label class="text-sm font-medium text-gray-950 dark:text-white">{{ __('Eyebrow label') }}</label>
                    <x-filament::input.wrapper>
                        <x-filament::input type="text" x-model="activeSection.settings.eyebrow" />
                    </x-filament::input.wrapper>
                </div>
                <div class="grid gap-1.5">
                    <label class="text-sm font-medium text-gray-950 dark:text-white">{{ __('Heading') }}</label>
                    <x-filament::input.wrapper>
                        <x-filament::input type="text" x-model="activeSection.settings.heading" />
                    </x-filament::input.wrapper>
                </div>
                <div class="grid gap-1.5">
                    <label class="text-sm font-medium text-gray-950 dark:text-white">{{ __('Selected products') }}</label>
                    <div class="rounded-xl border border-dashed border-gray-300 bg-gray-50 px-3 py-3 text-sm text-gray-600 dark:border-white/15 dark:bg-white/5 dark:text-gray-300" x-show="availableProducts.length === 0" data-theme-section-empty-state>
                        {{ __('No products available yet. Add products first, then come back to feature them here.') }}
                    </div>
                    <x-filament::input.wrapper>
                        <select multiple class="w-full border-none bg-transparent text-sm" x-model="activeSection.settings.product_ids">
                            @foreach ($this->availableProducts as $product)
                                <option value="{{ $product['id'] }}">{{ $product['title'] }}</option>
                            @endforeach
                        </select>
                    </x-filament::input.wrapper>
                </div>
                <div class="grid gap-1.5">
                    <label class="text-sm font-medium text-gray-950 dark:text-white">{{ __('Source collection') }}</label>
                    <x-filament::input.wrapper>
                        <x-filament::input.select x-model="activeSection.settings.source_collection_id">
                            <option value="">{{ __('Choose a collection') }}</option>
                            @foreach ($this->availableCollections as $collection)
                                <option value="{{ $collection['id'] }}">{{ $collection['name'] }}</option>
                            @endforeach
                        </x-filament::input.select>
                    </x-filament::input.wrapper>
                </div>
                <div class="grid gap-1.5">
                    <label class="text-sm font-medium text-gray-950 dark:text-white">{{ __('Max items') }}</label>
                    <x-filament::input.wrapper>
                        <x-filament::input type="number" min="1" x-model="activeSection.settings.max_items" />
                    </x-filament::input.wrapper>
                </div>
                <div class="grid gap-3 md:grid-cols-2">
                    <div class="grid gap-1.5">
                        <label class="text-sm font-medium text-gray-950 dark:text-white">{{ __('CTA label') }}</label>
                        <x-filament::input.wrapper>
                            <x-filament::input type="text" x-model="activeSection.settings.cta_label" />
                        </x-filament::input.wrapper>
                    </div>
                    <div class="grid gap-1.5">
                        <label class="text-sm font-medium text-gray-950 dark:text-white">{{ __('CTA URL') }}</label>
                        <x-filament::input.wrapper>
                            <x-filament::input type="text" x-model="activeSection.settings.cta_url" />
                        </x-filament::input.wrapper>
                    </div>
                </div>
                <div class="grid gap-3">
                    <div class="flex items-center justify-between gap-3">
                        <label class="text-sm font-medium text-gray-950 dark:text-white">{{ __('Theme demo products') }}</label>
                        <x-filament::button type="button" color="gray" outlined size="sm" x-on:click="addRepeaterItem('items', repeaterTemplateFor(activeSection.type))">{{ __('Add item') }}</x-filament::button>
                    </div>
                    <template x-for="(item, itemIndex) in activeSection.settings.items" x-bind:key="'product-demo-' + itemIndex">
                        <div class="rounded-2xl border border-gray-200 bg-white p-4 shadow-sm dark:border-white/10 dark:bg-gray-900">
                            <div class="grid gap-3">
                                <div class="grid gap-1.5">
                                    <label class="text-sm font-medium text-gray-950 dark:text-white">{{ __('Title') }}</label>
                                    <x-filament::input.wrapper>
                                        <x-filament::input type="text" x-model="item.title" />
                                    </x-filament::input.wrapper>
                                </div>
                                <div class="grid gap-1.5">
                                    <label class="text-sm font-medium text-gray-950 dark:text-white">{{ __('Price') }}</label>
                                    <x-filament::input.wrapper>
                                        <x-filament::input type="number" min="0" x-model="item.price_amount" />
                                    </x-filament::input.wrapper>
                                </div>
                                @include('filament.pages.theme-customize.image-upload-control', [
                                    'itemIndex' => 'itemIndex',
                                    'helper' => __('Recommended: 1000 x 1500 px. JPG, PNG, or WEBP up to 5 MB.'),
                                ])
                                <div class="grid gap-1.5">
                                    <label class="text-sm font-medium text-gray-950 dark:text-white">{{ __('Link URL') }}</label>
                                    <x-filament::input.wrapper>
                                        <x-filament::input type="text" x-model="item.url" />
                                    </x-filament::input.wrapper>
                                </div>
                                <div class="flex justify-end">
                                    <x-filament::button type="button" color="danger" outlined size="sm" x-on:click="removeRepeaterItem('items', itemIndex)">{{ __('Remove item') }}</x-filament::button>
                                </div>
                            </div>
                        </div>
                    </template>
                </div>
            </div>
        </template>

        <template x-if="['promo_banner', 'story_block', 'footer_cta'].includes(activeSection.type)">
            <div class="grid gap-4">
                <div class="grid gap-1.5" x-show="activeSection.type !== 'footer_cta'">
                    <label class="text-sm font-medium text-gray-950 dark:text-white">{{ __('Eyebrow label') }}</label>
                    <x-filament::input.wrapper>
                        <x-filament::input type="text" x-model="activeSection.settings.eyebrow" />
                    </x-filament::input.wrapper>
                </div>
                <div class="grid gap-1.5" x-show="activeSection.type === 'promo_banner'">
                    <label class="text-sm font-medium text-gray-950 dark:text-white">{{ __('Title') }}</label>
                    <x-filament::input.wrapper>
                        <x-filament::input type="text" x-model="activeSection.settings.title" />
                    </x-filament::input.wrapper>
                </div>
                <div class="grid gap-1.5" x-show="activeSection.type !== 'promo_banner'">
                    <label class="text-sm font-medium text-gray-950 dark:text-white">{{ __('Heading') }}</label>
                    <x-filament::input.wrapper>
                        <x-filament::input type="text" x-model="activeSection.settings.heading" />
                    </x-filament::input.wrapper>
                </div>
                <div class="grid gap-1.5">
                    <label class="text-sm font-medium text-gray-950 dark:text-white">{{ __('Text') }}</label>
                    <textarea rows="4" class="block w-full rounded-xl border border-gray-300 bg-white px-3 py-2 text-sm text-gray-950 shadow-sm outline-none ring-primary-500/50 transition focus:border-primary-500 focus:ring-2 dark:border-gray-700 dark:bg-gray-900 dark:text-white" x-model="activeSection.settings.text"></textarea>
                </div>
                <div x-show="activeSection.type !== 'footer_cta'">
                    @include('filament.pages.theme-customize.image-upload-control')
                </div>
                <div class="grid gap-3 md:grid-cols-2">
                    <div class="grid gap-1.5">
                        <label class="text-sm font-medium text-gray-950 dark:text-white">{{ __('CTA label') }}</label>
                        <x-filament::input.wrapper>
                            <x-filament::input type="text" x-model="activeSection.settings.cta_label" />
                        </x-filament::input.wrapper>
                    </div>
                    <div class="grid gap-1.5">
                        <label class="text-sm font-medium text-gray-950 dark:text-white">{{ __('CTA URL') }}</label>
                        <x-filament::input.wrapper>
                            <x-filament::input type="text" x-model="activeSection.settings.cta_url" />
                        </x-filament::input.wrapper>
                    </div>
                </div>
            </div>
        </template>

        <template x-if="['benefits_icons', 'testimonials', 'faq', 'gallery_ugc'].includes(activeSection.type)">
            <div class="grid gap-4">
                <div class="grid gap-1.5" x-show="activeSection.type === 'gallery_ugc'">
                    <label class="text-sm font-medium text-gray-950 dark:text-white">{{ __('Eyebrow label') }}</label>
                    <x-filament::input.wrapper>
                        <x-filament::input type="text" x-model="activeSection.settings.eyebrow" />
                    </x-filament::input.wrapper>
                </div>
                <div class="grid gap-1.5">
                    <label class="text-sm font-medium text-gray-950 dark:text-white">{{ __('Heading') }}</label>
                    <x-filament::input.wrapper>
                        <x-filament::input type="text" x-model="activeSection.settings.heading" />
                    </x-filament::input.wrapper>
                </div>

                <div class="grid gap-3">
                    <div class="flex items-center justify-between gap-3">
                        <label class="text-sm font-medium text-gray-950 dark:text-white">{{ __('Items') }}</label>
                        <x-filament::button type="button" color="gray" outlined size="sm" x-on:click="addRepeaterItem('items', repeaterTemplateFor(activeSection.type))">{{ __('Add item') }}</x-filament::button>
                    </div>

                    <div class="space-y-3">
                        <div class="rounded-xl border border-dashed border-gray-300 bg-gray-50 px-3 py-3 text-sm text-gray-600 dark:border-white/15 dark:bg-white/5 dark:text-gray-300" x-show="! activeSection.settings.items || activeSection.settings.items.length === 0" data-theme-section-empty-state>
                            {{ __('No items in this section yet. Add one item to start filling this section.') }}
                        </div>

                        <template x-for="(item, itemIndex) in activeSection.settings.items" x-bind:key="activeSection.type + '-' + itemIndex">
                            <div class="rounded-2xl border border-gray-200 bg-white p-4 shadow-sm dark:border-white/10 dark:bg-gray-900">
                                <div class="grid gap-3">
                                    <template x-if="activeSection.type === 'benefits_icons'">
                                        <div class="grid gap-3">
                                            <div class="grid gap-1.5">
                                                <label class="text-sm font-medium text-gray-950 dark:text-white">{{ __('Icon') }}</label>
                                                <x-filament::input.wrapper>
                                                    <x-filament::input type="text" x-model="item.icon" />
                                                </x-filament::input.wrapper>
                                            </div>
                                            <div class="grid gap-1.5">
                                                <label class="text-sm font-medium text-gray-950 dark:text-white">{{ __('Short text') }}</label>
                                                <x-filament::input.wrapper>
                                                    <x-filament::input type="text" x-model="item.text" />
                                                </x-filament::input.wrapper>
                                            </div>
                                            <div class="grid gap-1.5">
                                                <label class="text-sm font-medium text-gray-950 dark:text-white">{{ __('Helper text') }}</label>
                                                <x-filament::input.wrapper>
                                                    <x-filament::input type="text" x-model="item.subtext" />
                                                </x-filament::input.wrapper>
                                            </div>
                                        </div>
                                    </template>

                                    <template x-if="activeSection.type === 'testimonials'">
                                        <div class="grid gap-3">
                                            <div class="grid gap-1.5">
                                                <label class="text-sm font-medium text-gray-950 dark:text-white">{{ __('Quote') }}</label>
                                                <textarea rows="3" class="block w-full rounded-xl border border-gray-300 bg-white px-3 py-2 text-sm text-gray-950 shadow-sm outline-none ring-primary-500/50 transition focus:border-primary-500 focus:ring-2 dark:border-gray-700 dark:bg-gray-900 dark:text-white" x-model="item.quote"></textarea>
                                            </div>
                                            <div class="grid gap-1.5">
                                                <label class="text-sm font-medium text-gray-950 dark:text-white">{{ __('Author') }}</label>
                                                <x-filament::input.wrapper>
                                                    <x-filament::input type="text" x-model="item.author" />
                                                </x-filament::input.wrapper>
                                            </div>
                                        </div>
                                    </template>

                                    <template x-if="activeSection.type === 'faq'">
                                        <div class="grid gap-3">
                                            <div class="grid gap-1.5">
                                                <label class="text-sm font-medium text-gray-950 dark:text-white">{{ __('Question') }}</label>
                                                <x-filament::input.wrapper>
                                                    <x-filament::input type="text" x-model="item.question" />
                                                </x-filament::input.wrapper>
                                            </div>
                                            <div class="grid gap-1.5">
                                                <label class="text-sm font-medium text-gray-950 dark:text-white">{{ __('Answer') }}</label>
                                                <textarea rows="3" class="block w-full rounded-xl border border-gray-300 bg-white px-3 py-2 text-sm text-gray-950 shadow-sm outline-none ring-primary-500/50 transition focus:border-primary-500 focus:ring-2 dark:border-gray-700 dark:bg-gray-900 dark:text-white" x-model="item.answer"></textarea>
                                            </div>
                                        </div>
                                    </template>

                                    <template x-if="activeSection.type === 'gallery_ugc'">
                                        <div class="grid gap-3">
                                            @include('filament.pages.theme-customize.image-upload-control', [
                                                'itemIndex' => 'itemIndex',
                                                'helper' => __('Recommended: 1200 x 1200 px. JPG, PNG, or WEBP up to 5 MB.'),
                                                'previewAspect' => 'square',
                                            ])
                                            <div class="grid gap-1.5">
                                                <label class="text-sm font-medium text-gray-950 dark:text-white">{{ __('Caption') }}</label>
                                                <x-filament::input.wrapper>
                                                    <x-filament::input type="text" x-model="item.caption" />
                                                </x-filament::input.wrapper>
                                            </div>
                                        </div>
                                    </template>

                                    <div class="flex justify-end">
                                        <x-filament::button type="button" color="danger" outlined size="sm" x-on:click="removeRepeaterItem('items', itemIndex)">{{ __('Remove item') }}</x-filament::button>
                                    </div>
                                </div>
                            </div>
                        </template>
                    </div>
                </div>
            </div>
        </template>

        <x-filament::section compact secondary :heading="__('Hapus bagian')" data-theme-section-danger-zone>
            <x-filament::button type="button" color="danger" outlined size="sm" x-bind:disabled="isSubmitting" x-on:click="requestActiveSectionRemove()" data-theme-context-section-remove-action>
                {{ __('Hapus bagian') }}
            </x-filament::button>
        </x-filament::section>
    </div>
</section>

<div class="space-y-4">
    @error('sections_json')
        <p class="text-sm text-danger-600 dark:text-danger-400">{{ $message }}</p>
    @enderror

    @error('sections')
        <p class="text-sm text-danger-600 dark:text-danger-400">{{ $message }}</p>
    @enderror

    <template x-if="sections.length === 0">
        <div class="rounded-2xl border border-dashed border-gray-300 bg-gray-50/80 px-6 py-10 text-center dark:border-white/15 dark:bg-white/5">
            <h3 class="text-base font-semibold text-gray-950 dark:text-white">{{ __('No sections in your draft homepage') }}</h3>
            <p class="mt-2 text-sm text-gray-600 dark:text-gray-300">
                {{ __('Add a section or apply a preset to start building your homepage.') }}
            </p>
            <div class="mt-5">
                <x-filament::button type="button" color="gray" outlined x-on:click="openAddSectionModal()">
                    {{ __('Add section') }}
                </x-filament::button>
            </div>
        </div>
    </template>

    <template x-if="sections.length > 0">
        <div class="space-y-3">
            <template x-for="(section, index) in sections" x-bind:key="section.id">
                <article
                    class="rounded-2xl border bg-white p-4 shadow-sm transition hover:border-primary-200 hover:ring-1 hover:ring-primary-500/20 dark:bg-gray-900 dark:hover:border-primary-500/40"
                    x-bind:class="[
                        selectedSectionId === sectionIdentity(section, index)
                            ? 'border-primary-300 ring-2 ring-primary-500/30 dark:border-primary-500/50'
                            : 'border-gray-200 dark:border-white/10',
                        dragOverSectionIndex === index ? 'border-primary-400 ring-2 ring-primary-500/40 dark:border-primary-400' : '',
                        draggedSectionIndex === index ? 'opacity-60' : '',
                        canMoveSection(section) && ! isSubmitting ? 'cursor-grab active:cursor-grabbing' : 'cursor-pointer',
                    ].join(' ')"
                    x-bind:draggable="canMoveSection(section) && ! isSubmitting"
                    x-on:click="openSectionInline(index)"
                    x-on:dragstart="startSectionDrag(index, $event)"
                    x-on:dragover="dragOverSection(index, $event)"
                    x-on:drop="dropSection(index, $event)"
                    x-on:dragend="finishSectionDrag()"
                    data-theme-section-card
                >
                    <div class="flex flex-col gap-4 xl:flex-row xl:items-start xl:justify-between">
                        <div class="space-y-2">
                            <div class="flex flex-wrap items-center gap-2">
                                <h3 class="text-sm font-semibold text-gray-950 dark:text-white" x-text="sectionLabel(section.type)"></h3>
                                <span
                                    class="inline-flex items-center rounded-md px-2.5 py-1 text-xs font-medium ring-1 ring-inset"
                                    x-bind:class="isSectionEnabled(section)
                                        ? 'bg-success-50 text-success-700 ring-success-600/20 dark:bg-success-500/10 dark:text-success-300'
                                        : 'bg-gray-50 text-gray-700 ring-gray-600/20 dark:bg-white/5 dark:text-gray-300'"
                                    x-text="isSectionEnabled(section) ? copy.enabled : copy.disabled"
                                ></span>
                            </div>

                            <p class="text-sm leading-6 text-gray-600 dark:text-gray-300" x-text="sectionSummary(section)"></p>
                            <p class="text-xs font-medium text-gray-500 dark:text-gray-400" x-show="! canMoveSection(section)" x-text="copy.pinnedHeaderSection"></p>
                        </div>
                    </div>
                </article>
            </template>
        </div>
    </template>
</div>

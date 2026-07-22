@php
    $themeEditorCopy = [
        'enabled' => __('Enabled'),
        'disabled' => __('Disabled'),
        'sectionSettings' => __('Section settings'),
        'uploadImage' => __('Upload image'),
        'changeImage' => __('Change image'),
        'replaceImage' => __('Replace image'),
        'removeImage' => __('Remove image'),
        'uploadingImage' => __('Uploading image...'),
        'imageUploadFailed' => __('Image upload failed. Please try again.'),
        'noImageSelected' => __('No image selected yet.'),
        'announcementFallback' => __('Announcement bar content'),
        'heroFallback' => __('Hero content'),
        'collectionsSelected' => __('collections selected'),
        'sourcePrefix' => __('Source:'),
        'sourceCollectionSelected' => __('Source collection selected'),
        'productsSelected' => __('products selected'),
        'benefitItems' => __('benefit items'),
        'promoFallback' => __('Promo banner content'),
        'testimonials' => __('testimonials'),
        'storyFallback' => __('Story block content'),
        'faqItems' => __('FAQ items'),
        'galleryItems' => __('gallery items'),
        'footerFallback' => __('Footer CTA content'),
        'pinnedHeaderSection' => __('Pinned to storefront header'),
        'sectionReady' => __('Section settings ready'),
        'unsavedChanges' => __('Unsaved changes'),
        'allChangesSaved' => __('All changes saved'),
        'leaveUnsavedWarning' => __('You have unsaved theme changes. Leave without saving?'),
    ];
@endphp

<x-filament-panels::page>
    <div
        x-data="themeEditorPage({
            routes: {
                saveDraft: @js(route('admin.theme.save-draft')),
                publish: @js(route('admin.theme.publish')),
                uploadMedia: @js(route('admin.theme.media')),
            },
            sectionTypeOptions: @js($this->sectionTypeOptions),
            sectionTemplates: @js($this->sectionTemplates),
            initialPresetKey: @js($this->initialPresetKey()),
            initialSections: @js($this->initialSections()),
            initialGlobalSettings: @js($this->globalSettings()),
            themeAssetUrls: @js($this->themeAssetUrls()),
            availableCollections: @js($this->availableCollections),
            availableProducts: @js($this->availableProducts),
            storeName: @js($this->store?->name ?? config('app.name', 'Shopindy')),
            copy: @js($themeEditorCopy),
        })"
        x-on:input.debounce.250ms="queuePreviewUpdate()"
        x-on:change="queuePreviewUpdate()"
        class="fixed inset-0 z-[999] h-screen w-screen overflow-hidden bg-gray-100 text-gray-950 dark:bg-gray-950 dark:text-white"
        data-theme-editor-fullscreen
    >
        <form
            x-ref="themeForm"
            method="POST"
            action="{{ route('admin.theme.save-draft') }}"
            novalidate
            class="grid h-full min-h-0 grid-cols-1 lg:grid-cols-[minmax(24rem,30rem)_minmax(0,1fr)]"
        >
            @csrf
            <input type="hidden" name="redirect_to" value="/admin/themes/customize">
            <input type="hidden" name="preset_key" x-bind:value="presetSelection">
            <input type="hidden" name="sections_json" x-bind:value="sectionsPayload()">

            <aside class="flex min-h-0 flex-col border-r border-gray-200 bg-white dark:border-white/10 dark:bg-gray-950" data-theme-editor-pane>
                <div class="shrink-0 border-b border-gray-200 px-4 py-3 dark:border-white/10" data-theme-editor-toolbar>
                    <div class="mb-3 flex items-center justify-between gap-3">
                        <x-filament::button tag="a" href="{{ url('/admin/themes') }}" color="gray" outlined size="sm" icon="heroicon-m-arrow-left">
                            {{ __('Kembali ke Tema') }}
                        </x-filament::button>

                        <div class="flex items-center gap-2">
                            <div class="inline-flex rounded-xl bg-gray-100 p-1 dark:bg-white/10" aria-label="{{ __('Theme edit history') }}" data-theme-history-actions>
                                <button
                                    type="button"
                                    class="inline-flex h-8 w-8 items-center justify-center rounded-lg text-gray-600 transition hover:text-gray-950 disabled:cursor-not-allowed disabled:opacity-40 dark:text-gray-300 dark:hover:text-white"
                                    x-bind:disabled="! canUndo()"
                                    x-on:click="undoThemeChange()"
                                    aria-label="{{ __('Undo') }}"
                                    title="{{ __('Undo') }}"
                                >
                                    <x-filament::icon icon="heroicon-m-arrow-uturn-left" class="h-4 w-4" />
                                    <span class="sr-only">{{ __('Undo') }}</span>
                                </button>

                                <button
                                    type="button"
                                    class="inline-flex h-8 w-8 items-center justify-center rounded-lg text-gray-600 transition hover:text-gray-950 disabled:cursor-not-allowed disabled:opacity-40 dark:text-gray-300 dark:hover:text-white"
                                    x-bind:disabled="! canRedo()"
                                    x-on:click="redoThemeChange()"
                                    aria-label="{{ __('Redo') }}"
                                    title="{{ __('Redo') }}"
                                >
                                    <x-filament::icon icon="heroicon-m-arrow-uturn-right" class="h-4 w-4" />
                                    <span class="sr-only">{{ __('Redo') }}</span>
                                </button>
                            </div>

                            <p class="hidden text-xs font-semibold text-gray-500 dark:text-gray-400 sm:block">{{ __('Live theme editor') }}</p>
                        </div>
                    </div>

                    <div class="grid gap-2">
                        <div class="grid grid-cols-2 rounded-xl bg-gray-100 p-1 dark:bg-white/10" aria-label="{{ __('Storefront preview') }}">
                            <button
                                type="button"
                                class="flex items-center justify-center rounded-lg px-3 py-2 text-xs font-semibold transition"
                                x-bind:class="previewMode === 'desktop' ? 'bg-white text-gray-950 shadow-sm dark:bg-gray-800 dark:text-white' : 'text-gray-600 dark:text-gray-300'"
                                x-on:click="previewMode = 'desktop'"
                                aria-label="{{ __('Desktop preview') }}"
                                title="{{ __('Desktop preview') }}"
                                data-theme-preview-device-button="desktop"
                            >
                                <span class="inline-flex h-5 w-5 items-center justify-center" aria-hidden="true" data-theme-preview-device-icon="desktop">
                                    <x-filament::icon icon="heroicon-m-computer-desktop" class="h-5 w-5" />
                                </span>
                                <span class="sr-only">{{ __('Desktop preview') }}</span>
                            </button>
                            <button
                                type="button"
                                class="flex items-center justify-center rounded-lg px-3 py-2 text-xs font-semibold transition"
                                x-bind:class="previewMode === 'mobile' ? 'bg-white text-gray-950 shadow-sm dark:bg-gray-800 dark:text-white' : 'text-gray-600 dark:text-gray-300'"
                                x-on:click="previewMode = 'mobile'"
                                aria-label="{{ __('Mobile preview') }}"
                                title="{{ __('Mobile preview') }}"
                                data-theme-preview-device-button="mobile"
                            >
                                <span class="inline-flex h-5 w-5 items-center justify-center" aria-hidden="true" data-theme-preview-device-icon="mobile">
                                    <x-filament::icon icon="heroicon-m-device-phone-mobile" class="h-5 w-5" />
                                </span>
                                <span class="sr-only">{{ __('Mobile preview') }}</span>
                            </button>
                        </div>

                        <div class="grid grid-cols-2 rounded-xl bg-gray-100 p-1 dark:bg-white/10" aria-label="{{ __('Editor mode') }}">
                            <button
                                type="button"
                                class="rounded-lg px-2.5 py-1.5 text-xs font-semibold transition"
                                x-bind:class="editorMode === 'edit' ? 'bg-white text-gray-950 shadow-sm dark:bg-gray-800 dark:text-white' : 'text-gray-600 dark:text-gray-300'"
                                x-on:click="setEditorMode('edit')"
                            >
                                {{ __('Edit mode') }}
                            </button>
                            <button
                                type="button"
                                class="rounded-lg px-2.5 py-1.5 text-xs font-semibold transition"
                                x-bind:class="editorMode === 'browse' ? 'bg-white text-gray-950 shadow-sm dark:bg-gray-800 dark:text-white' : 'text-gray-600 dark:text-gray-300'"
                                x-on:click="setEditorMode('browse')"
                            >
                                {{ __('Browse mode') }}
                            </button>
                        </div>
                    </div>
                </div>

                <div class="min-h-0 flex-1 overflow-y-auto px-4 py-4">
                    @if ($this->validationErrors() !== [])
                        <div class="mb-4 rounded-xl border border-danger-200 bg-danger-50 px-4 py-3 text-sm text-danger-700 dark:border-danger-500/30 dark:bg-danger-500/10 dark:text-danger-300">
                            <p class="font-semibold">{{ __('Please review the items below and try again.') }}</p>
                            <ul class="mt-2 list-disc space-y-1 ps-5">
                                @foreach ($this->validationErrors() as $validationError)
                                    <li>{{ $validationError }}</li>
                                @endforeach
                            </ul>
                        </div>
                    @endif

                    <div class="mb-4 inline-flex w-fit rounded-xl bg-gray-100 p-1 dark:bg-white/10">
                        <button
                            type="button"
                            class="rounded-lg px-3 py-1.5 text-xs font-semibold transition"
                            x-bind:class="editorTab === 'sections' ? 'bg-white text-gray-950 shadow-sm dark:bg-gray-800 dark:text-white' : 'text-gray-600 dark:text-gray-300'"
                            x-on:click="showSectionsTab()"
                        >
                            {{ __('Sections') }}
                        </button>
                        <button
                            type="button"
                            class="rounded-lg px-3 py-1.5 text-xs font-semibold transition"
                            x-bind:class="editorTab === 'theme' ? 'bg-white text-gray-950 shadow-sm dark:bg-gray-800 dark:text-white' : 'text-gray-600 dark:text-gray-300'"
                            x-on:click="showThemeTab()"
                        >
                            {{ __('Theme settings') }}
                        </button>
                    </div>

                    <template x-if="editorTab === 'section' && activeSection">
                        @include('filament.pages.theme-customize.contextual-section-editor')
                    </template>

                    <div class="grid gap-4" x-show="editorTab === 'sections'">
                        <section class="rounded-2xl border border-gray-200 bg-white p-4 shadow-sm dark:border-white/10 dark:bg-gray-900">
                            <div class="mb-4 flex items-center justify-between gap-3">
                                <div>
                                    <h2 class="text-sm font-semibold text-gray-950 dark:text-white">{{ __('Homepage sections editor') }}</h2>
                                    <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">{{ __('Add, remove, reorder, and edit the sections shown on your homepage.') }}</p>
                                </div>

                                <x-filament::button type="button" color="gray" outlined size="sm" icon="heroicon-m-plus" x-bind:disabled="isSubmitting" x-on:click="openAddSectionModal()">
                                    {{ __('Add section') }}
                                </x-filament::button>
                            </div>

                            @include('filament.pages.theme-customize.section-editor')
                        </section>
                    </div>

                    <div class="grid gap-4" x-show="editorTab === 'theme'">
                        <section class="rounded-2xl border border-gray-200 bg-white p-4 shadow-sm dark:border-white/10 dark:bg-gray-900">
                            <div class="mb-4">
                                <h2 class="text-sm font-semibold text-gray-950 dark:text-white">{{ __('Global theme settings') }}</h2>
                                <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">{{ __('Update the shared branding and contact settings used across your storefront.') }}</p>
                            </div>

                            @include('filament.pages.theme-customize.global-settings', [
                                'globalSettings' => $this->globalSettings(),
                                'availableMenus' => $this->availableMenus,
                            ])
                        </section>
                    </div>
                </div>

                <div class="shrink-0 border-t border-gray-200 bg-white/95 px-4 py-3 shadow-[0_-12px_24px_-24px_rgba(15,23,42,0.9)] backdrop-blur dark:border-white/10 dark:bg-gray-950/95" data-theme-editor-actions>
                    <div class="mb-3 flex items-center justify-between gap-3">
                        <span class="text-[11px] font-semibold uppercase tracking-[0.14em] text-gray-400 dark:text-gray-500">
                            {{ __('Status') }}
                        </span>
                        <span
                            class="inline-flex items-center rounded-full px-2.5 py-1 text-[11px] font-semibold ring-1 ring-inset"
                            x-bind:class="hasUnsavedChanges
                                ? 'bg-warning-50 text-warning-700 ring-warning-600/20 dark:bg-warning-500/10 dark:text-warning-300 dark:ring-warning-500/30'
                                : 'bg-success-50 text-success-700 ring-success-600/20 dark:bg-success-500/10 dark:text-success-300 dark:ring-success-500/30'"
                            x-text="hasUnsavedChanges ? copy.unsavedChanges : copy.allChangesSaved"
                            data-theme-save-state
                        ></span>
                    </div>

                    <div class="grid grid-cols-2 gap-2">
                        <x-filament::button type="button" color="gray" outlined size="sm" class="w-full justify-center" x-bind:disabled="isSubmitting || ! hasUnsavedChanges" x-on:click="submitDraft()">
                            <span x-show="! (isSubmitting && submitAction === 'draft')">{{ __('Save draft') }}</span>
                            <span x-show="isSubmitting && submitAction === 'draft'">{{ __('Saving draft...') }}</span>
                        </x-filament::button>

                        <x-filament::button type="button" size="sm" class="w-full justify-center" x-bind:disabled="isSubmitting" x-on:click="requestPublish()">
                            <span x-show="! (isSubmitting && submitAction === 'publish')">{{ __('Publish') }}</span>
                            <span x-show="isSubmitting && submitAction === 'publish'">{{ __('Publishing...') }}</span>
                        </x-filament::button>
                    </div>
                </div>
            </aside>

            <section class="h-full min-h-0 min-w-0 overflow-hidden transition-colors" x-bind:class="previewShellClass()" data-theme-preview-pane>
                @include('filament.pages.theme-customize.live-preview', [
                    'draftPreviewUrl' => $this->draftPreviewUrl,
                ])
            </section>
        </form>

        @include('filament.pages.theme-customize.modals')
    </div>
</x-filament-panels::page>

@once
    @push('scripts')
        <script>
            window.themeEditorPage = function (config) {
                const PREVIEW_READY_MESSAGE = 'shopindy:theme-preview:ready';
                const PREVIEW_SELECT_SECTION_MESSAGE = 'shopindy:theme-preview:select-section';

                return {
                    presetSelection: config.initialPresetKey,
                    sections: Array.isArray(config.initialSections) ? config.initialSections : [],
                    globalSettings: config.initialGlobalSettings || {},
                    sectionTypeOptions: config.sectionTypeOptions || {},
                    sectionTemplates: config.sectionTemplates || {},
                    availableCollections: Array.isArray(config.availableCollections) ? config.availableCollections : [],
                    availableProducts: Array.isArray(config.availableProducts) ? config.availableProducts : [],
                    themeAssetUrls: config.themeAssetUrls || {},
                    storeName: config.storeName || 'Shopindy',
                    copy: config.copy || {},
                    routes: config.routes || {},
                    previewMode: 'desktop',
                    editorMode: 'edit',
                    editorTab: 'sections',
                    previewSelectionVersion: 0,
                    initialEditorSnapshot: '',
                    hasUnsavedChanges: false,
                    historyPast: [],
                    historyFuture: [],
                    historyLimit: 50,
                    isRestoringHistory: false,
                    isSubmitting: false,
                    submitAction: '',
                    previewUpdateTimer: null,
                    selectedSectionId: null,
                    newSectionType: Object.keys(config.sectionTypeOptions || {})[0] || 'hero',
                    activeEditorIndex: null,
                    activeSection: null,
                    isCreatingSection: false,
                    pendingRemoveIndex: null,
                    draggedSectionIndex: null,
                    dragOverSectionIndex: null,
                    uploadingImageKey: null,
                    imageUploadErrors: {},
                    previewFrameLoadHandlerAttached: false,

                    init() {
                        this.sections = this.sections.map((section) => this.prepareSection(section));
                        this.initialEditorSnapshot = this.editorSnapshot();
                        this.refreshDirtyState();
                        window.addEventListener('message', (event) => this.handlePreviewMessage(event));
                        window.addEventListener('beforeunload', (event) => {
                            if (! this.hasUnsavedChanges || this.isSubmitting) {
                                return;
                            }

                            event.preventDefault();
                            event.returnValue = this.copy.leaveUnsavedWarning || '';
                        });
                        this.$watch('activeSection', () => this.queuePreviewUpdate());
                        this.$watch('sections', () => this.queuePreviewUpdate());
                        this.$watch('globalSettings', () => this.queuePreviewUpdate());
                        this.$nextTick(() => {
                            this.attachPreviewFrameLoadHandler();
                            this.queuePreviewUpdate();
                        });
                    },

                    prepareSection(section) {
                        const clone = this.clone(section);

                        if (! clone.id) {
                            clone.id = this.generateId();
                        }

                        if (! clone.settings || typeof clone.settings !== 'object') {
                            clone.settings = {};
                        }

                        this.ensureSectionShape(clone);

                        return clone;
                    },

                    clone(value) {
                        return JSON.parse(JSON.stringify(value));
                    },

                    generateId() {
                        return 'section_' + Math.random().toString(36).slice(2, 10) + Date.now().toString(36).slice(-4);
                    },

                    sectionsPayload() {
                        return JSON.stringify(this.currentSections());
                    },

                    sectionLabel(type) {
                        return this.sectionTypeOptions[type] || type;
                    },

                    sectionIdentity(section, index) {
                        return section?.id || `${section?.type}:${index}`;
                    },

                    canMoveSection(section) {
                        return section?.type !== 'announcement_bar';
                    },

                    isSectionEnabled(section) {
                        return (section?.settings || {}).enabled !== false;
                    },

                    t(key, fallback) {
                        return this.copy[key] || fallback;
                    },

                    editorSnapshot() {
                        return JSON.stringify({
                            preset: this.presetSelection,
                            sections: this.currentSections(),
                            globalSettings: this.globalSettings,
                        });
                    },

                    refreshDirtyState() {
                        this.hasUnsavedChanges = this.initialEditorSnapshot !== '' && this.editorSnapshot() !== this.initialEditorSnapshot;
                    },

                    historySnapshot(includeActive = true) {
                        return {
                            presetSelection: this.presetSelection,
                            sections: includeActive ? this.currentSections() : this.clone(this.sections),
                            globalSettings: this.clone(this.globalSettings),
                            editorTab: this.editorTab,
                            selectedSectionId: this.selectedSectionId,
                        };
                    },

                    rememberHistory(includeActive = true) {
                        if (this.isRestoringHistory) {
                            return;
                        }

                        const snapshot = this.historySnapshot(includeActive);
                        const encoded = JSON.stringify(snapshot);
                        const previous = this.historyPast[this.historyPast.length - 1];

                        if (previous?.encoded === encoded) {
                            return;
                        }

                        this.historyPast.push({ encoded, snapshot });

                        if (this.historyPast.length > this.historyLimit) {
                            this.historyPast.shift();
                        }

                        this.historyFuture = [];
                    },

                    canUndo() {
                        return this.historyPast.length > 0 && ! this.isSubmitting;
                    },

                    canRedo() {
                        return this.historyFuture.length > 0 && ! this.isSubmitting;
                    },

                    restoreHistorySnapshot(snapshot) {
                        this.isRestoringHistory = true;
                        this.presetSelection = snapshot.presetSelection || this.presetSelection;
                        this.sections = Array.isArray(snapshot.sections)
                            ? snapshot.sections.map((section) => this.prepareSection(section))
                            : [];
                        this.globalSettings = this.clone(snapshot.globalSettings || {});
                        this.activeEditorIndex = null;
                        this.activeSection = null;
                        this.isCreatingSection = false;
                        this.selectedSectionId = snapshot.selectedSectionId || null;
                        this.editorTab = snapshot.editorTab === 'theme' ? 'theme' : 'sections';
                        this.previewSelectionVersion += 1;
                        this.isRestoringHistory = false;
                        this.queuePreviewUpdate();
                    },

                    undoThemeChange() {
                        if (! this.canUndo()) {
                            return;
                        }

                        const currentSnapshot = this.historySnapshot();
                        this.historyFuture.push({
                            encoded: JSON.stringify(currentSnapshot),
                            snapshot: currentSnapshot,
                        });

                        const previous = this.historyPast.pop();
                        this.restoreHistorySnapshot(previous.snapshot);
                    },

                    redoThemeChange() {
                        if (! this.canRedo()) {
                            return;
                        }

                        const currentSnapshot = this.historySnapshot();
                        this.historyPast.push({
                            encoded: JSON.stringify(currentSnapshot),
                            snapshot: currentSnapshot,
                        });

                        if (this.historyPast.length > this.historyLimit) {
                            this.historyPast.shift();
                        }

                        const next = this.historyFuture.pop();
                        this.restoreHistorySnapshot(next.snapshot);
                    },

                    openAddSectionModal() {
                        this.$dispatch('open-modal', { id: 'theme-add-section-modal' });
                    },

                    setEditorMode(mode) {
                        this.editorMode = mode === 'browse' ? 'browse' : 'edit';
                        this.queuePreviewUpdate();
                    },

                    showSectionsTab() {
                        this.commitActiveSection();
                        this.editorTab = 'sections';
                        this.clearActiveSection();
                    },

                    showThemeTab() {
                        this.commitActiveSection();
                        this.editorTab = 'theme';
                        this.clearActiveSection();
                    },

                    handlePreviewMessage(event) {
                        if (event.origin !== window.location.origin) {
                            return;
                        }

                        if (event.data?.type === PREVIEW_READY_MESSAGE) {
                            this.sendPreviewUpdate();

                            return;
                        }

                        if (event.data?.type !== PREVIEW_SELECT_SECTION_MESSAGE) {
                            return;
                        }

                        this.selectSectionById(event.data?.payload?.sectionId);
                    },

                    addSelectedSection() {
                        const template = this.clone(this.sectionTemplates[this.newSectionType] || this.sectionTemplates.hero);

                        if (! template) {
                            return;
                        }

                        this.rememberHistory();
                        template.id = this.generateId();
                        this.ensureSectionShape(template);
                        this.activeEditorIndex = null;
                        this.activeSection = template;
                        this.isCreatingSection = true;
                        this.selectedSectionId = template.id;
                        this.previewSelectionVersion += 1;
                        this.editorTab = 'section';
                        this.$dispatch('close-modal', { id: 'theme-add-section-modal' });
                        this.queuePreviewUpdate();
                    },

                    openSectionInline(index) {
                        this.commitActiveSection();
                        this.activeEditorIndex = index;
                        this.activeSection = this.clone(this.sections[index]);
                        this.isCreatingSection = false;
                        this.selectedSectionId = this.sectionIdentity(this.sections[index], index);
                        this.previewSelectionVersion += 1;
                        this.editorTab = 'section';
                        this.ensureSectionShape(this.activeSection);
                        this.queuePreviewUpdate();
                    },

                    selectSectionById(sectionId) {
                        if (this.editorMode !== 'edit' || ! sectionId) {
                            return;
                        }

                        const index = this.currentSections().findIndex((section, sectionIndex) => this.sectionIdentity(section, sectionIndex) === sectionId);

                        if (index === -1) {
                            return;
                        }

                        this.openSectionInline(index);
                    },

                    clearActiveSection() {
                        this.activeEditorIndex = null;
                        this.activeSection = null;
                        this.isCreatingSection = false;
                        this.selectedSectionId = null;
                        this.queuePreviewUpdate();
                    },

                    currentSections() {
                        const sections = this.clone(this.sections);

                        if (! this.activeSection) {
                            return sections;
                        }

                        const activeSection = this.clone(this.activeSection);

                        if (this.isCreatingSection) {
                            sections.push(activeSection);
                        } else if (this.activeEditorIndex !== null) {
                            sections.splice(this.activeEditorIndex, 1, activeSection);
                        }

                        return sections;
                    },

                    commitActiveSection() {
                        if (! this.activeSection) {
                            return;
                        }

                        this.ensureSectionShape(this.activeSection);

                        if (this.isCreatingSection) {
                            this.rememberHistory(false);
                            this.sections.push(this.clone(this.activeSection));
                            this.activeEditorIndex = this.sections.length - 1;
                            this.isCreatingSection = false;
                        } else if (this.activeEditorIndex !== null) {
                            const nextSection = this.clone(this.activeSection);

                            if (JSON.stringify(this.sections[this.activeEditorIndex] || null) !== JSON.stringify(nextSection)) {
                                this.rememberHistory(false);
                                this.sections.splice(this.activeEditorIndex, 1, nextSection);
                            }
                        }
                    },

                    requestRemove(index) {
                        this.pendingRemoveIndex = index;
                        this.$dispatch('open-modal', { id: 'theme-remove-section-modal' });
                    },

                    confirmRemove() {
                        if (this.pendingRemoveIndex === null) {
                            return;
                        }

                        const removedIndex = this.pendingRemoveIndex;
                        const removingActiveSection = this.activeEditorIndex === removedIndex;

                        this.rememberHistory();
                        this.sections.splice(removedIndex, 1);
                        this.pendingRemoveIndex = null;

                        if (removingActiveSection) {
                            this.activeEditorIndex = null;
                            this.activeSection = null;
                            this.isCreatingSection = false;
                            this.selectedSectionId = null;
                            this.editorTab = 'sections';
                        } else if (this.activeEditorIndex !== null && this.activeEditorIndex > removedIndex) {
                            this.activeEditorIndex -= 1;
                        }

                        this.queuePreviewUpdate();
                        this.$dispatch('close-modal', { id: 'theme-remove-section-modal' });
                    },

                    startSectionDrag(index, event) {
                        if (! this.canMoveSection(this.sections[index]) || this.isSubmitting) {
                            return;
                        }

                        this.commitActiveSection();
                        this.draggedSectionIndex = index;
                        this.dragOverSectionIndex = index;

                        if (event.dataTransfer) {
                            event.dataTransfer.effectAllowed = 'move';
                            event.dataTransfer.setData('text/plain', String(index));
                        }
                    },

                    dragOverSection(index, event) {
                        if (this.draggedSectionIndex === null || this.draggedSectionIndex === index || ! this.canMoveSection(this.sections[index])) {
                            return;
                        }

                        event.preventDefault();
                        this.dragOverSectionIndex = index;

                        if (event.dataTransfer) {
                            event.dataTransfer.dropEffect = 'move';
                        }
                    },

                    dropSection(index, event) {
                        event.preventDefault();

                        const fromIndex = this.draggedSectionIndex ?? Number(event.dataTransfer?.getData('text/plain'));

                        if (! Number.isInteger(fromIndex) || fromIndex === index || ! this.canMoveSection(this.sections[fromIndex]) || ! this.canMoveSection(this.sections[index])) {
                            this.finishSectionDrag();
                            return;
                        }

                        this.rememberHistory();
                        const section = this.sections.splice(fromIndex, 1)[0];
                        this.sections.splice(index, 0, section);
                        this.selectedSectionId = this.sectionIdentity(section, this.sections.findIndex((item) => item.id === section.id));
                        this.previewSelectionVersion += 1;
                        this.queuePreviewUpdate();
                        this.finishSectionDrag();
                    },

                    finishSectionDrag() {
                        this.draggedSectionIndex = null;
                        this.dragOverSectionIndex = null;
                    },

                    submitDraft() {
                        this.isSubmitting = true;
                        this.submitAction = 'draft';
                        this.$refs.themeForm.action = this.routes.saveDraft;
                        this.$refs.themeForm.submit();
                    },

                    requestPublish() {
                        this.$dispatch('open-modal', { id: 'theme-publish-modal' });
                    },

                    submitPublish() {
                        this.isSubmitting = true;
                        this.submitAction = 'publish';
                        this.$dispatch('close-modal', { id: 'theme-publish-modal' });
                        this.$refs.themeForm.action = this.routes.publish;
                        this.$refs.themeForm.submit();
                    },

                    addRepeaterItem(field, template) {
                        if (! this.activeSection) {
                            return;
                        }

                        if (! Array.isArray(this.activeSection.settings[field])) {
                            this.activeSection.settings[field] = [];
                        }

                        this.rememberHistory();
                        this.activeSection.settings[field].push(this.clone(template));
                        this.queuePreviewUpdate();
                    },

                    removeRepeaterItem(field, index) {
                        if (! this.activeSection || ! Array.isArray(this.activeSection.settings[field])) {
                            return;
                        }

                        this.rememberHistory();
                        this.activeSection.settings[field].splice(index, 1);
                        this.queuePreviewUpdate();
                    },

                    isActiveSectionEnabled() {
                        return (this.activeSection?.settings || {}).enabled !== false;
                    },

                    toggleActiveSectionEnabled() {
                        if (! this.activeSection || this.isSubmitting) {
                            return;
                        }

                        this.rememberHistory();
                        this.activeSection.settings.enabled = ! this.isActiveSectionEnabled();
                        this.queuePreviewUpdate();
                    },

                    requestActiveSectionRemove() {
                        if (! this.activeSection || this.isSubmitting) {
                            return;
                        }

                        if (this.isCreatingSection) {
                            this.clearActiveSection();
                            this.editorTab = 'sections';

                            return;
                        }

                        if (this.activeEditorIndex === null) {
                            return;
                        }

                        this.pendingRemoveIndex = this.activeEditorIndex;
                        this.$dispatch('open-modal', { id: 'theme-remove-section-modal' });
                    },

                    imageUploadKey(field, itemIndex = null, target = 'section') {
                        return itemIndex === null ? `${target}.${field}` : `${target}.${field}.${itemIndex}`;
                    },

                    currentImageValue(field, itemIndex = null, target = 'section') {
                        if (target === 'global') {
                            return this.globalSettings[field] || '';
                        }

                        if (! this.activeSection) {
                            return '';
                        }

                        if (itemIndex !== null) {
                            return this.editorImageUrl(this.activeSection.settings.items?.[itemIndex]?.[field] || '');
                        }

                        return this.editorImageUrl(this.activeSection.settings[field] || '');
                    },

                    editorImageUrl(value) {
                        return this.themeAssetUrls[value] || value || '';
                    },

                    clearSectionImage(field, itemIndex = null) {
                        this.clearThemeImage(field, itemIndex, 'section');
                    },

                    clearThemeImage(field, itemIndex = null, target = 'section') {
                        if (target === 'global') {
                            this.rememberHistory();
                            this.globalSettings[field] = '';
                            this.queuePreviewUpdate();

                            return;
                        }

                        if (! this.activeSection) {
                            return;
                        }

                        this.rememberHistory();
                        if (itemIndex !== null) {
                            this.activeSection.settings.items[itemIndex][field] = '';
                        } else {
                            this.activeSection.settings[field] = '';
                        }

                        this.queuePreviewUpdate();
                    },

                    async uploadSectionImage(field, event, itemIndex = null) {
                        await this.uploadThemeImage(field, event, itemIndex, 'section');
                    },

                    async uploadThemeImage(field, event, itemIndex = null, target = 'section') {
                        const input = event.target;
                        const file = input.files?.[0];

                        if (! file) {
                            return;
                        }

                        const uploadKey = this.imageUploadKey(field, itemIndex, target);
                        this.imageUploadErrors[uploadKey] = '';
                        this.uploadingImageKey = uploadKey;

                        const formData = new FormData();
                        formData.append('image', file);

                        try {
                            const response = await fetch(this.routes.uploadMedia, {
                                method: 'POST',
                                headers: {
                                    'Accept': 'application/json',
                                    'X-CSRF-TOKEN': this.csrfToken(),
                                },
                                body: formData,
                            });
                            const payload = await response.json().catch(() => ({}));

                            if (! response.ok || ! payload.url) {
                                const firstError = Object.values(payload.errors || {}).flat()[0];
                                const message = payload.message
                                    || firstError
                                    || this.t('imageUploadFailed', 'Image upload failed. Please try again.');

                                throw new Error(message);
                            }

                            this.rememberHistory();
                            if (target === 'global') {
                                this.globalSettings[field] = payload.url;
                            } else if (itemIndex !== null) {
                                this.activeSection.settings.items[itemIndex][field] = payload.url;
                            } else {
                                this.activeSection.settings[field] = payload.url;
                            }

                            this.queuePreviewUpdate();
                        } catch (error) {
                            this.imageUploadErrors[uploadKey] = error?.message || this.t('imageUploadFailed', 'Image upload failed. Please try again.');
                        } finally {
                            this.uploadingImageKey = null;
                            input.value = '';
                        }
                    },

                    csrfToken() {
                        return this.$refs.themeForm?.querySelector('input[name="_token"]')?.value || '';
                    },

                    queuePreviewUpdate() {
                        this.refreshDirtyState();
                        window.clearTimeout(this.previewUpdateTimer);
                        this.previewUpdateTimer = window.setTimeout(() => this.sendPreviewUpdate(), 100);
                    },

                    resolvePreviewFrame() {
                        return this.$refs.previewFrame
                            || this.$el.querySelector('[data-theme-preview-frame]')
                            || document.querySelector('[data-theme-editor-fullscreen] [data-theme-preview-frame]');
                    },

                    attachPreviewFrameLoadHandler() {
                        if (this.previewFrameLoadHandlerAttached) {
                            return;
                        }

                        const frame = this.resolvePreviewFrame();

                        if (! frame) {
                            return;
                        }

                        frame.addEventListener('load', () => this.sendPreviewUpdate());
                        this.previewFrameLoadHandlerAttached = true;
                    },

                    sendPreviewUpdate() {
                        this.attachPreviewFrameLoadHandler();

                        const frame = this.resolvePreviewFrame();

                        if (! frame || ! frame.contentWindow) {
                            return;
                        }

                        frame.contentWindow.postMessage({
                            type: 'shopindy:theme-preview:update',
                            payload: {
                                homepageSections: this.previewSectionsPayload(),
                                theme: {
                                    global: this.previewGlobalPayload(),
                                },
                                editor: {
                                    mode: this.editorMode,
                                    selectedSectionId: this.selectedSectionId,
                                    selectionVersion: this.previewSelectionVersion,
                                },
                            },
                        }, window.location.origin);
                    },

                    previewSectionsPayload() {
                        return this.currentSections()
                            .filter((section) => (section.settings || {}).enabled !== false)
                            .map((section) => {
                                const normalized = this.clone(section);

                        if (Array.isArray(normalized.settings?.items)) {
                            normalized.items = normalized.settings.items;
                        }

                        if (normalized.type === 'collections_grid' && Array.isArray(normalized.settings?.items) && ! normalized.collections) {
                            normalized.collections = normalized.settings.items.map((item) => ({
                                name: item.name || '',
                                description: item.description || '',
                                imageUrl: item.image_url || '',
                                url: item.url || '/collections',
                            })).filter((item) => item.name);
                        }

                        if (normalized.type === 'featured_products' && Array.isArray(normalized.settings?.items) && ! normalized.products) {
                            normalized.products = normalized.settings.items.map((item) => ({
                                title: item.title || '',
                                priceAmount: item.price_amount ? Number(item.price_amount) : null,
                                imageUrl: item.image_url || '',
                                url: item.url || '/collections',
                            })).filter((item) => item.title);
                        }

                        return normalized;
                    });
                    },

                    previewGlobalPayload() {
                        return {
                            logoUrl: this.globalSettings.logo_url || '',
                            primaryColor: this.globalSettings.primary_color || '#F59E0B',
                            accentColor: this.globalSettings.accent_color || '#1F2937',
                            backgroundColor: this.globalSettings.background_color || '#F8FAFC',
                            fontPreset: this.globalSettings.font_preset || 'modern',
                            buttonStyle: this.globalSettings.button_style || 'pill',
                            pageWidth: this.globalSettings.page_width || 'standard',
                            whatsappNumber: this.globalSettings.whatsapp_number || '',
                        };
                    },

                    repeaterTemplateFor(type) {
                        if (type === 'testimonials') {
                            return { quote: '', author: '' };
                        }

                        if (type === 'faq') {
                            return { question: '', answer: '' };
                        }

                        if (type === 'gallery_ugc') {
                            return { image_url: '', caption: '' };
                        }

                        if (type === 'collections_grid') {
                            return { name: '', description: '', image_url: '', url: '/collections' };
                        }

                        if (type === 'featured_products') {
                            return { title: '', price_amount: '', image_url: '', url: '/collections' };
                        }

                        return { icon: '', text: '', subtext: '' };
                    },

                    ensureSectionShape(section) {
                        const defaults = ((this.sectionTemplates[section.type] || {}).settings) || {};
                        section.settings = Object.assign({}, this.clone(defaults), section.settings || {});

                        if (['collections_grid'].includes(section.type) && ! Array.isArray(section.settings.collection_ids)) {
                            section.settings.collection_ids = [];
                        }

                        if (['featured_products'].includes(section.type) && ! Array.isArray(section.settings.product_ids)) {
                            section.settings.product_ids = [];
                        }

                        if (['collections_grid', 'featured_products', 'benefits_icons', 'testimonials', 'faq', 'gallery_ugc'].includes(section.type) && ! Array.isArray(section.settings.items)) {
                            section.settings.items = [];
                        }
                    },

                    previewShellClass() {
                        return this.previewMode === 'mobile'
                            ? 'bg-gray-100 p-4 dark:bg-gray-950'
                            : 'bg-white p-0 dark:bg-gray-950';
                    },

                    previewCanvasClass() {
                        return this.previewMode === 'mobile'
                            ? 'mx-auto h-full w-full max-w-[390px] overflow-hidden rounded-[2rem] border border-gray-300 bg-white shadow-2xl dark:border-white/10'
                            : 'h-full w-full';
                    },

                    sectionSummary(section) {
                        const settings = section.settings || {};

                        if (settings.enabled === false) {
                            return this.t('disabled', 'Disabled');
                        }

                        switch (section.type) {
                            case 'announcement_bar':
                                return settings.text || this.t('announcementFallback', 'Announcement bar content');
                            case 'hero':
                                return settings.heading || this.t('heroFallback', 'Hero content');
                            case 'collections_grid':
                                return ((settings.collection_ids || []).length) + ' ' + this.t('collectionsSelected', 'collections selected');
                            case 'featured_products':
                                if (settings.source_collection_id) {
                                    const collection = this.availableCollections.find((item) => String(item.id) === String(settings.source_collection_id));

                                    return collection ? this.t('sourcePrefix', 'Source:') + ' ' + collection.name : this.t('sourceCollectionSelected', 'Source collection selected');
                                }

                                return ((settings.product_ids || []).length) + ' ' + this.t('productsSelected', 'products selected');
                            case 'benefits_icons':
                                return ((settings.items || []).length) + ' ' + this.t('benefitItems', 'benefit items');
                            case 'promo_banner':
                                return settings.title || this.t('promoFallback', 'Promo banner content');
                            case 'testimonials':
                                return ((settings.items || []).length) + ' ' + this.t('testimonials', 'testimonials');
                            case 'story_block':
                                return settings.heading || this.t('storyFallback', 'Story block content');
                            case 'faq':
                                return ((settings.items || []).length) + ' ' + this.t('faqItems', 'FAQ items');
                            case 'gallery_ugc':
                                return ((settings.items || []).length) + ' ' + this.t('galleryItems', 'gallery items');
                            case 'footer_cta':
                                return settings.heading || this.t('footerFallback', 'Footer CTA content');
                            default:
                                return this.t('sectionReady', 'Section settings ready');
                        }
                    },
                };
            };
        </script>
    @endpush
@endonce

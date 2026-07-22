<x-filament-panels::page>
    <div class="space-y-6">
        <x-filament::section heading="Preset controls">
            <div class="grid gap-4 md:grid-cols-3">
                <div class="rounded-xl border border-gray-200 bg-white p-4 dark:border-white/10 dark:bg-white/5">
                    <p class="text-sm font-semibold text-gray-950 dark:text-white">Upload thumbnail</p>
                    <p class="mt-1 text-sm text-gray-600 dark:text-gray-300">Upload one lightweight JPG, PNG, or WEBP thumbnail per preset.</p>
                </div>
                <div class="rounded-xl border border-gray-200 bg-white p-4 dark:border-white/10 dark:bg-white/5">
                    <p class="text-sm font-semibold text-gray-950 dark:text-white">Publish state</p>
                    <p class="mt-1 text-sm text-gray-600 dark:text-gray-300">Published presets appear in merchant theme selection. Unpublished presets stay editable for stores already using them.</p>
                </div>
                <div class="rounded-xl border border-gray-200 bg-white p-4 dark:border-white/10 dark:bg-white/5">
                    <p class="text-sm font-semibold text-gray-950 dark:text-white">Theme code safety</p>
                    <p class="mt-1 text-sm text-gray-600 dark:text-gray-300">This page manages metadata only. Theme packages are still code-owned and reviewed before release.</p>
                </div>
            </div>
        </x-filament::section>

        <x-filament::section heading="Theme preset library">
            <div class="space-y-4">
                @foreach ($presets as $presetKey => $preset)
                    <div class="rounded-2xl border border-gray-200 bg-white p-4 shadow-sm dark:border-white/10 dark:bg-white/5">
                        <div class="grid gap-4 lg:grid-cols-[18rem_minmax(0,1fr)]">
                            <div class="overflow-hidden rounded-xl border border-gray-200 bg-gray-50 dark:border-white/10 dark:bg-white/5">
                                @if ($preset['thumbnail_url'])
                                    <img
                                        src="{{ $preset['thumbnail_url'] }}"
                                        alt="{{ $preset['name'] }} thumbnail"
                                        class="aspect-[4/3] w-full object-cover"
                                    >
                                @else
                                    <div class="flex aspect-[4/3] items-center justify-center bg-gradient-to-br {{ $preset['preview_accent'] }}">
                                        <div class="rounded-full bg-white/80 px-3 py-1 text-xs font-semibold text-gray-600 shadow-sm dark:bg-gray-950/70 dark:text-gray-200">
                                            No thumbnail
                                        </div>
                                    </div>
                                @endif
                            </div>

                            <div class="space-y-4">
                                <div class="flex flex-wrap items-start justify-between gap-3">
                                    <div class="space-y-2">
                                        <div class="flex flex-wrap items-center gap-2">
                                            <h3 class="text-lg font-semibold text-gray-950 dark:text-white">{{ $preset['name'] }}</h3>
                                            <x-filament::badge :color="$preset['is_published'] ? 'success' : 'warning'">
                                                {{ $preset['is_published'] ? 'Published' : 'Unpublished' }}
                                            </x-filament::badge>
                                            <x-filament::badge color="gray">{{ $presetKey }}</x-filament::badge>
                                        </div>
                                        <p class="max-w-3xl text-sm text-gray-600 dark:text-gray-300">{{ $preset['description'] }}</p>
                                        <p class="text-xs font-medium uppercase tracking-[0.18em] text-gray-500 dark:text-gray-400">{{ $preset['use_case'] }}</p>
                                    </div>

                                    <div class="flex flex-wrap gap-2">
                                        @if ($preset['is_published'])
                                            <x-filament::button size="sm" color="gray" outlined wire:click="unpublishPreset('{{ $presetKey }}')">
                                                Unpublish
                                            </x-filament::button>
                                        @else
                                            <x-filament::button size="sm" wire:click="publishPreset('{{ $presetKey }}')">
                                                Publish
                                            </x-filament::button>
                                        @endif

                                        @if ($preset['thumbnail_path'])
                                            <x-filament::button size="sm" color="danger" outlined wire:click="deleteThumbnail('{{ $presetKey }}')">
                                                Delete thumbnail
                                            </x-filament::button>
                                        @endif
                                    </div>
                                </div>

                                <form wire:submit.prevent="saveThumbnail('{{ $presetKey }}')" class="grid gap-3 md:grid-cols-[minmax(0,1fr)_auto] md:items-end">
                                    <label class="space-y-2">
                                        <span class="text-sm font-medium text-gray-700 dark:text-gray-200">Upload thumbnail</span>
                                        <x-filament::input.wrapper>
                                            <input
                                                type="file"
                                                accept="image/jpeg,image/png,image/webp"
                                                wire:model="thumbnailUploads.{{ $presetKey }}"
                                                class="block w-full text-sm text-gray-700 file:me-4 file:rounded-lg file:border-0 file:bg-primary-50 file:px-3 file:py-2 file:text-sm file:font-semibold file:text-primary-700 hover:file:bg-primary-100 dark:text-gray-200 dark:file:bg-primary-500/10 dark:file:text-primary-300"
                                            >
                                        </x-filament::input.wrapper>
                                        <p class="text-xs text-gray-500 dark:text-gray-400">Maximum {{ number_format($imageMaxKb) }} KB. Replacing a thumbnail deletes the previous managed file.</p>
                                        @error("thumbnailUploads.{$presetKey}")
                                            <p class="text-sm text-danger-600 dark:text-danger-400">{{ $message }}</p>
                                        @enderror
                                    </label>

                                    <x-filament::button type="submit" size="sm">
                                        Save thumbnail
                                    </x-filament::button>
                                </form>
                            </div>
                        </div>
                    </div>
                @endforeach
            </div>
        </x-filament::section>
    </div>
</x-filament-panels::page>

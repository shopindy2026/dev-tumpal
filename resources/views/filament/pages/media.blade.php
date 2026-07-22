<x-filament-panels::page>
    <div class="media-list-page space-y-6" data-theme-media-library>
        <div class="mx-auto w-full max-w-6xl space-y-6">
            @if (session('status'))
                <div class="rounded-2xl border border-success-200 bg-success-50 px-4 py-3 text-sm font-medium text-success-800 dark:border-success-500/30 dark:bg-success-500/10 dark:text-success-200">
                    {{ session('status') }}
                </div>
            @endif

            @error('path')
                <div class="rounded-2xl border border-danger-200 bg-danger-50 px-4 py-3 text-sm font-medium text-danger-800 dark:border-danger-500/30 dark:bg-danger-500/10 dark:text-danger-200">
                    {{ $message }}
                </div>
            @enderror

            @error('image')
                <div class="rounded-2xl border border-danger-200 bg-danger-50 px-4 py-3 text-sm font-medium text-danger-800 dark:border-danger-500/30 dark:bg-danger-500/10 dark:text-danger-200">
                    {{ $message }}
                </div>
            @enderror

            <div class="flex justify-end">
                <form
                    method="POST"
                    action="{{ route('admin.media.store') }}"
                    enctype="multipart/form-data"
                    x-data
                    data-theme-media-upload-form
                >
                    @csrf

                    <input
                        x-ref="mediaInput"
                        id="image"
                        name="image"
                        type="file"
                        accept="image/jpeg,image/png,image/webp"
                        class="sr-only"
                        x-on:change="$event.target.files.length && $root.submit()"
                        data-theme-media-file-input
                    >

                    <x-filament::button type="button" icon="heroicon-m-arrow-up-tray" x-on:click="$refs.mediaInput.click()" data-theme-media-upload-button>
                        {{ __('Upload image') }}
                    </x-filament::button>
                </form>
            </div>

            <div data-theme-media-table>
                {{ $this->table }}
            </div>
        </div>
    </div>
</x-filament-panels::page>

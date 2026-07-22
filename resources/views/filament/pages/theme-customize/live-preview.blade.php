@php
    /** @var string|null $draftPreviewUrl */
@endphp

<div class="h-full min-h-0 w-full transition-all duration-300" x-bind:class="previewCanvasClass()" data-theme-preview-iframe>
    @if ($draftPreviewUrl)
        <iframe
            x-ref="previewFrame"
            src="{{ $draftPreviewUrl }}"
            title="{{ __('Storefront preview') }}"
            class="h-full w-full border-0 bg-white"
            data-theme-preview-frame
            loading="eager"
            referrerpolicy="same-origin"
        ></iframe>
    @else
        <div class="grid h-full place-items-center bg-gray-100 p-8 text-center dark:bg-gray-950">
            <div class="max-w-sm rounded-2xl border border-dashed border-gray-300 bg-white p-8 dark:border-white/10 dark:bg-gray-900">
                <p class="text-sm font-semibold text-gray-950 dark:text-white">{{ __('Preview unavailable') }}</p>
                <p class="mt-2 text-xs leading-5 text-gray-500 dark:text-gray-400">
                    {{ __('Save your store domain setup before using the real storefront preview.') }}
                </p>
            </div>
        </div>
    @endif
</div>

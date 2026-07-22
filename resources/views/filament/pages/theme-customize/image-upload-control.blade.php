@php
    $field = $field ?? 'image_url';
    $itemIndex = $itemIndex ?? null;
    $target = $target ?? 'section';
    $label = $label ?? __('Image');
    $helper = $helper ?? __('Recommended: 1600 x 1000 px. JPG, PNG, or WEBP up to 5 MB.');
    $previewAspect = $previewAspect ?? 'wide';
    $previewAspectClass = match ($previewAspect) {
        'logo' => 'aspect-[3/1]',
        'square' => 'aspect-square',
        default => 'aspect-[16/10]',
    };
    $itemArgument = $itemIndex === null ? 'null' : (string) $itemIndex;
    $imageValueExpression = "currentImageValue('{$field}', {$itemArgument}, '{$target}')";
    $uploadKeyExpression = "imageUploadKey('{$field}', {$itemArgument}, '{$target}')";
    $uploadAction = "uploadThemeImage('{$field}', \$event, {$itemArgument}, '{$target}')";
    $clearAction = "clearThemeImage('{$field}', {$itemArgument}, '{$target}')";
@endphp

<div class="grid gap-1.5" data-theme-image-upload @if ($target === 'global') data-theme-global-logo-upload @endif>
    <label class="text-sm font-medium text-gray-950 dark:text-white">{{ $label }}</label>

    <div class="rounded-2xl border border-gray-200 bg-gray-50 p-3 dark:border-white/10 dark:bg-white/5">
        <div class="mb-2 flex items-center justify-between gap-3">
            <p class="text-xs font-semibold uppercase tracking-[0.14em] text-gray-400 dark:text-gray-500">{{ __('Image preview') }}</p>
            <span class="text-xs font-medium text-gray-500 dark:text-gray-400" x-show="{!! $imageValueExpression !!}">{{ __('Current image') }}</span>
        </div>

        <div class="overflow-hidden rounded-xl border border-gray-200 bg-white dark:border-white/10 dark:bg-gray-900" data-theme-image-preview>
            <template x-if="{!! $imageValueExpression !!}">
                <img
                    x-bind:src="{!! $imageValueExpression !!}"
                    alt=""
                    @class([$previewAspectClass, 'w-full object-cover'])
                    loading="lazy"
                >
            </template>

            <template x-if="! {!! $imageValueExpression !!}">
                <div @class([$previewAspectClass, 'grid place-items-center px-4 text-center'])>
                    <p class="text-xs font-medium text-gray-500 dark:text-gray-400" x-text="copy.noImageSelected"></p>
                </div>
            </template>
        </div>

        <div class="mt-3 flex flex-wrap gap-2">
            <input
                type="file"
                accept="image/jpeg,image/png,image/webp"
                class="sr-only"
                x-on:change="{!! $uploadAction !!}"
                data-theme-image-input
            >

            <x-filament::button
                type="button"
                color="gray"
                outlined
                size="sm"
                x-bind:disabled="uploadingImageKey === {!! $uploadKeyExpression !!}"
                x-on:click="$el.closest('[data-theme-image-upload]').querySelector('[data-theme-image-input]').click()"
            >
                <span x-show="uploadingImageKey !== {!! $uploadKeyExpression !!}" x-text="{!! $imageValueExpression !!} ? (copy.replaceImage || copy.changeImage) : copy.uploadImage"></span>
                <span x-show="uploadingImageKey === {!! $uploadKeyExpression !!}" x-text="copy.uploadingImage"></span>
            </x-filament::button>

            <x-filament::button
                type="button"
                color="danger"
                outlined
                size="sm"
                x-show="{!! $imageValueExpression !!}"
                x-on:click="{!! $clearAction !!}"
            >
                {{ __('Remove image') }}
            </x-filament::button>
        </div>

        <p
            class="mt-2 text-sm text-danger-600 dark:text-danger-400"
            x-show="imageUploadErrors[{!! $uploadKeyExpression !!}]"
            x-text="imageUploadErrors[{!! $uploadKeyExpression !!}]"
        ></p>
    </div>

    <p class="text-xs text-gray-500 dark:text-gray-400" data-theme-image-helper>{{ $helper }}</p>
</div>

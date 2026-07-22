@php
    /** @var array{logo_url: string, primary_color: string, accent_color: string, background_color: string, font_preset: string, button_style: string, page_width: string, main_menu_id: mixed, footer_menu_id: mixed, instagram_url: string, facebook_url: string, tiktok_url: string, youtube_url: string, whatsapp_number: string} $globalSettings */
    /** @var array<int, array{id: int, key: string, name: string}> $availableMenus */
@endphp

<div class="space-y-6">
    <div class="space-y-4">
        <div class="space-y-1.5">
            <input type="hidden" name="logo_url" x-bind:value="globalSettings.logo_url || ''">
            @include('filament.pages.theme-customize.image-upload-control', [
                'field' => 'logo_url',
                'target' => 'global',
                'label' => 'Logo',
                'helper' => __('Recommended: 600 x 200 px. JPG, PNG, or WEBP up to 5 MB.'),
                'previewAspect' => 'logo',
            ])
            @error('logo_url')
                <p class="text-sm text-danger-600 dark:text-danger-400">{{ $message }}</p>
            @enderror
        </div>

        <div class="grid gap-4 md:grid-cols-2">
            <div class="space-y-2">
                <label for="primary_color" class="text-sm font-medium text-gray-950 dark:text-white">{{ __('Primary color') }}</label>
                <div class="h-10 rounded-xl border border-gray-200 shadow-sm dark:border-white/10" x-bind:style="{ background: globalSettings.primary_color || '#F59E0B' }"></div>
                <x-filament::input.wrapper :valid="! $errors->has('primary_color')">
                    <x-filament::input id="primary_color" name="primary_color" type="text" value="{{ $globalSettings['primary_color'] }}" x-model="globalSettings.primary_color" />
                </x-filament::input.wrapper>
                @error('primary_color')
                    <p class="text-sm text-danger-600 dark:text-danger-400">{{ $message }}</p>
                @enderror
            </div>

            <div class="space-y-2">
                <label for="accent_color" class="text-sm font-medium text-gray-950 dark:text-white">{{ __('Secondary / accent color') }}</label>
                <div class="h-10 rounded-xl border border-gray-200 shadow-sm dark:border-white/10" x-bind:style="{ background: globalSettings.accent_color || '#1F2937' }"></div>
                <x-filament::input.wrapper :valid="! $errors->has('accent_color')">
                    <x-filament::input id="accent_color" name="accent_color" type="text" value="{{ $globalSettings['accent_color'] }}" x-model="globalSettings.accent_color" />
                </x-filament::input.wrapper>
                @error('accent_color')
                    <p class="text-sm text-danger-600 dark:text-danger-400">{{ $message }}</p>
                @enderror
            </div>
        </div>

        <div class="space-y-2">
            <label for="background_color" class="text-sm font-medium text-gray-950 dark:text-white">{{ __('Background color') }}</label>
            <div class="h-10 rounded-xl border border-gray-200 shadow-sm dark:border-white/10" x-bind:style="{ background: globalSettings.background_color || '#F8FAFC' }"></div>
            <x-filament::input.wrapper :valid="! $errors->has('background_color')">
                <x-filament::input id="background_color" name="background_color" type="text" value="{{ $globalSettings['background_color'] }}" x-model="globalSettings.background_color" />
            </x-filament::input.wrapper>
            <p class="text-xs text-gray-500 dark:text-gray-400">{{ __('Controls the base color used by the preview and storefront theme surfaces.') }}</p>
            @error('background_color')
                <p class="text-sm text-danger-600 dark:text-danger-400">{{ $message }}</p>
            @enderror
        </div>
    </div>

    <div class="grid gap-4">
        <div class="space-y-1.5">
            <label for="font_preset" class="text-sm font-medium text-gray-950 dark:text-white">{{ __('Font style') }}</label>
            <x-filament::input.wrapper :valid="! $errors->has('font_preset')">
                <x-filament::input.select id="font_preset" name="font_preset" x-model="globalSettings.font_preset">
                    <option value="modern" @selected($globalSettings['font_preset'] === 'modern')>{{ __('Modern') }}</option>
                    <option value="elegant" @selected($globalSettings['font_preset'] === 'elegant')>{{ __('Elegant') }}</option>
                    <option value="editorial" @selected($globalSettings['font_preset'] === 'editorial')>{{ __('Editorial') }}</option>
                    <option value="minimal" @selected($globalSettings['font_preset'] === 'minimal')>{{ __('Minimal') }}</option>
                </x-filament::input.select>
            </x-filament::input.wrapper>
            @error('font_preset')
                <p class="text-sm text-danger-600 dark:text-danger-400">{{ $message }}</p>
            @enderror
        </div>

        <div class="grid gap-4 md:grid-cols-2">
            <div class="space-y-1.5">
                <label for="button_style" class="text-sm font-medium text-gray-950 dark:text-white">{{ __('Button style') }}</label>
                <x-filament::input.wrapper :valid="! $errors->has('button_style')">
                    <x-filament::input.select id="button_style" name="button_style" x-model="globalSettings.button_style">
                        <option value="pill" @selected($globalSettings['button_style'] === 'pill')>{{ __('Pill') }}</option>
                        <option value="rounded" @selected($globalSettings['button_style'] === 'rounded')>{{ __('Rounded') }}</option>
                        <option value="sharp" @selected($globalSettings['button_style'] === 'sharp')>{{ __('Sharp') }}</option>
                    </x-filament::input.select>
                </x-filament::input.wrapper>
                @error('button_style')
                    <p class="text-sm text-danger-600 dark:text-danger-400">{{ $message }}</p>
                @enderror
            </div>

            <div class="space-y-1.5">
                <label for="page_width" class="text-sm font-medium text-gray-950 dark:text-white">{{ __('Page width') }}</label>
                <x-filament::input.wrapper :valid="! $errors->has('page_width')">
                    <x-filament::input.select id="page_width" name="page_width" x-model="globalSettings.page_width">
                        <option value="compact" @selected($globalSettings['page_width'] === 'compact')>{{ __('Compact') }}</option>
                        <option value="standard" @selected($globalSettings['page_width'] === 'standard')>{{ __('Standard') }}</option>
                        <option value="wide" @selected($globalSettings['page_width'] === 'wide')>{{ __('Wide') }}</option>
                    </x-filament::input.select>
                </x-filament::input.wrapper>
                @error('page_width')
                    <p class="text-sm text-danger-600 dark:text-danger-400">{{ $message }}</p>
                @enderror
            </div>
        </div>
    </div>

    <div class="space-y-4">
        <div class="space-y-1.5">
            <label for="main_menu_id" class="text-sm font-medium text-gray-950 dark:text-white">{{ __('Main menu') }}</label>
            <x-filament::input.wrapper :valid="! $errors->has('main_menu_id')">
                <x-filament::input.select id="main_menu_id" name="main_menu_id" x-model="globalSettings.main_menu_id">
                    <option value="">{{ __('Choose a menu') }}</option>
                    @foreach ($availableMenus as $menu)
                        <option value="{{ $menu['id'] }}" @selected((string) $globalSettings['main_menu_id'] === (string) $menu['id'])>{{ $menu['name'] }}</option>
                    @endforeach
                </x-filament::input.select>
            </x-filament::input.wrapper>
            @error('main_menu_id')
                <p class="text-sm text-danger-600 dark:text-danger-400">{{ $message }}</p>
            @enderror
        </div>

        <div class="space-y-1.5">
            <label for="footer_menu_id" class="text-sm font-medium text-gray-950 dark:text-white">{{ __('Footer menu') }}</label>
            <x-filament::input.wrapper :valid="! $errors->has('footer_menu_id')">
                <x-filament::input.select id="footer_menu_id" name="footer_menu_id" x-model="globalSettings.footer_menu_id">
                    <option value="">{{ __('Choose a menu') }}</option>
                    @foreach ($availableMenus as $menu)
                        <option value="{{ $menu['id'] }}" @selected((string) $globalSettings['footer_menu_id'] === (string) $menu['id'])>{{ $menu['name'] }}</option>
                    @endforeach
                </x-filament::input.select>
            </x-filament::input.wrapper>
            @error('footer_menu_id')
                <p class="text-sm text-danger-600 dark:text-danger-400">{{ $message }}</p>
            @enderror
        </div>
    </div>

    <div class="grid gap-4">
        <div class="space-y-1.5">
            <label for="instagram_url" class="text-sm font-medium text-gray-950 dark:text-white">Instagram</label>
            <x-filament::input.wrapper :valid="! $errors->has('instagram_url')">
                <x-filament::input id="instagram_url" name="instagram_url" type="text" value="{{ $globalSettings['instagram_url'] }}" x-model="globalSettings.instagram_url" />
            </x-filament::input.wrapper>
            @error('instagram_url')
                <p class="text-sm text-danger-600 dark:text-danger-400">{{ $message }}</p>
            @enderror
        </div>

        <div class="space-y-1.5">
            <label for="facebook_url" class="text-sm font-medium text-gray-950 dark:text-white">Facebook</label>
            <x-filament::input.wrapper :valid="! $errors->has('facebook_url')">
                <x-filament::input id="facebook_url" name="facebook_url" type="text" value="{{ $globalSettings['facebook_url'] }}" x-model="globalSettings.facebook_url" />
            </x-filament::input.wrapper>
            @error('facebook_url')
                <p class="text-sm text-danger-600 dark:text-danger-400">{{ $message }}</p>
            @enderror
        </div>

        <div class="space-y-1.5">
            <label for="tiktok_url" class="text-sm font-medium text-gray-950 dark:text-white">TikTok</label>
            <x-filament::input.wrapper :valid="! $errors->has('tiktok_url')">
                <x-filament::input id="tiktok_url" name="tiktok_url" type="text" value="{{ $globalSettings['tiktok_url'] }}" x-model="globalSettings.tiktok_url" />
            </x-filament::input.wrapper>
            @error('tiktok_url')
                <p class="text-sm text-danger-600 dark:text-danger-400">{{ $message }}</p>
            @enderror
        </div>

        <div class="space-y-1.5">
            <label for="youtube_url" class="text-sm font-medium text-gray-950 dark:text-white">YouTube</label>
            <x-filament::input.wrapper :valid="! $errors->has('youtube_url')">
                <x-filament::input id="youtube_url" name="youtube_url" type="text" value="{{ $globalSettings['youtube_url'] }}" x-model="globalSettings.youtube_url" />
            </x-filament::input.wrapper>
            @error('youtube_url')
                <p class="text-sm text-danger-600 dark:text-danger-400">{{ $message }}</p>
            @enderror
        </div>

        <div class="space-y-1.5">
            <label for="whatsapp_number" class="text-sm font-medium text-gray-950 dark:text-white">{{ __('WhatsApp number') }}</label>
            <x-filament::input.wrapper :valid="! $errors->has('whatsapp_number')">
                <x-filament::input id="whatsapp_number" name="whatsapp_number" type="text" value="{{ $globalSettings['whatsapp_number'] }}" x-model="globalSettings.whatsapp_number" />
            </x-filament::input.wrapper>
            <p class="text-xs text-gray-500 dark:text-gray-400">{{ __('Used for storefront contact and click-to-chat.') }}</p>
            @error('whatsapp_number')
                <p class="text-sm text-danger-600 dark:text-danger-400">{{ $message }}</p>
            @enderror
        </div>
    </div>

    <p class="text-xs text-gray-500 dark:text-gray-400">{{ __('Save draft stores homepage sections and global settings together.') }}</p>
</div>

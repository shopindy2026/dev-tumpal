<x-filament-widgets::widget class="merchant-dashboard-announcements h-full">
    <x-filament::section class="h-full">
        <x-slot name="heading">
            {{ __('merchant.dashboard.announcements.heading') }}
        </x-slot>

        <x-slot name="icon">
            <x-filament::icon icon="heroicon-o-megaphone" class="h-5 w-5 text-primary-600 dark:text-primary-400" />
        </x-slot>

        <div class="flex min-h-72 flex-col items-center justify-center gap-3 px-6 py-12 text-center">
            <div class="flex h-11 w-11 items-center justify-center rounded-full bg-gray-100 text-gray-500 dark:bg-white/5 dark:text-gray-400">
                <x-filament::icon icon="heroicon-o-megaphone" class="h-5 w-5" />
            </div>

            <div class="max-w-xs space-y-1">
                <p class="text-sm font-semibold text-gray-950 dark:text-white">
                    {{ __('merchant.dashboard.announcements.empty_heading') }}
                </p>
                <p class="text-sm leading-6 text-gray-500 dark:text-gray-400">
                    {{ __('merchant.dashboard.announcements.empty_description') }}
                </p>
            </div>
        </div>
    </x-filament::section>
</x-filament-widgets::widget>

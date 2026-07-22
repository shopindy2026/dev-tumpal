<x-filament-panels::page>
    <div class="mx-auto max-w-5xl space-y-6">
        <x-filament::section
            icon="heroicon-o-building-storefront"
            :heading="__('Store summary')"
            :description="__('Keep the core store identity visible while you work through the initial setup steps.')"
        >
            <div class="space-y-6">
                @if (session('store_created'))
                    <div class="rounded-xl border border-success-600/20 bg-success-50 px-4 py-3 text-sm font-medium text-success-700 dark:border-success-500/30 dark:bg-success-500/10 dark:text-success-300">
                        {{ __('Your store has been created') }}
                    </div>
                @endif

                <dl class="grid gap-4 md:grid-cols-2">
                    <div class="rounded-2xl border border-gray-200 bg-gray-50/80 p-5 shadow-sm dark:border-white/10 dark:bg-white/5">
                        <dt class="text-xs font-medium uppercase tracking-[0.14em] text-gray-500 dark:text-gray-400">{{ __('Store name') }}</dt>
                        <dd class="mt-2 text-sm font-semibold text-gray-950 dark:text-white">{{ $storeName }}</dd>
                    </div>
                    <div class="rounded-2xl border border-gray-200 bg-gray-50/80 p-5 shadow-sm dark:border-white/10 dark:bg-white/5">
                        <dt class="text-xs font-medium uppercase tracking-[0.14em] text-gray-500 dark:text-gray-400">{{ __('Identity domain') }}</dt>
                        <dd class="mt-2 break-all text-sm font-semibold text-gray-950 dark:text-white">{{ session('identity_domain', $identityDomain) }}</dd>
                    </div>
                </dl>

                <div class="flex items-center">
                    <x-filament::button
                        tag="a"
                        href="https://{{ session('identity_domain', $identityDomain) }}"
                        target="_blank"
                        icon="heroicon-m-arrow-top-right-on-square"
                        color="gray"
                        size="sm"
                    >
                        {{ __('Open storefront') }}
                    </x-filament::button>
                </div>
            </div>
        </x-filament::section>

        <x-filament::section
            icon="heroicon-o-clipboard-document-list"
            :heading="__('Next steps')"
            :description="__('Work through the core setup jobs in the order merchants typically need them.')"
        >
            <div class="grid gap-4">
                @foreach ($steps as $step)
                    <article class="grid gap-4 rounded-2xl border border-gray-200 bg-gray-50/80 p-5 shadow-sm md:grid-cols-[minmax(0,1fr)_auto] md:items-start dark:border-white/10 dark:bg-white/5">
                        <div>
                            <h3 class="text-sm font-semibold text-gray-950 dark:text-white">{{ $step['title'] }}</h3>
                            <p class="mt-1.5 text-sm leading-6 text-gray-600 dark:text-gray-300">{{ $step['description'] }}</p>
                        </div>

                        <div class="flex flex-col gap-2 md:items-end">
                            <x-filament::badge :color="$step['status_color']" size="sm">
                                {{ $step['status_label'] }}
                            </x-filament::badge>

                            @if ($step['action_route'] ?? null)
                                <form method="POST" action="{{ $step['action_route'] }}">
                                    @csrf
                                    <x-filament::button type="submit" size="sm">
                                        {{ $step['action_label'] }}
                                    </x-filament::button>
                                </form>
                            @elseif ($step['action_url'])
                                <x-filament::button tag="a" href="{{ $step['action_url'] }}" size="sm" color="gray" outlined>
                                    {{ $step['action_label'] }}
                                </x-filament::button>
                            @else
                                <x-filament::button type="button" size="sm" color="gray" outlined disabled>
                                    {{ $step['action_label'] }}
                                </x-filament::button>
                            @endif
                        </div>
                    </article>
                @endforeach
            </div>
        </x-filament::section>
    </div>
</x-filament-panels::page>

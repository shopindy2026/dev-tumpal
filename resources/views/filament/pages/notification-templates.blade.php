<x-filament-panels::page>
    @php
        $statCards = [
            [
                'label' => 'Templates',
                'value' => $summaryStats['templates'] ?? 0,
                'icon' => 'heroicon-o-chat-bubble-left-ellipsis',
            ],
            [
                'label' => 'Channels',
                'value' => $summaryStats['channels'] ?? 0,
                'icon' => 'heroicon-o-envelope',
            ],
            [
                'label' => 'Languages',
                'value' => $summaryStats['languages'] ?? 0,
                'icon' => 'heroicon-o-globe-alt',
            ],
        ];

        $selectedCategoryLabel = match ($selectedEvent['category'] ?? 'other') {
            'order' => 'Order',
            'customer' => 'Customer',
            'product' => 'Product',
            default => 'Other',
        };

        $channelIcon = static fn (string $channel): string => $channel === \App\Models\NotificationTemplate::CHANNEL_EMAIL
            ? 'heroicon-o-envelope'
            : 'heroicon-o-chat-bubble-left-right';
        $eventUrl = static function (array $event) use ($filters): string {
            $query = array_filter([
                'search' => (string) ($filters['search'] ?? '') !== '' ? (string) $filters['search'] : null,
                'category' => (string) ($filters['category'] ?? 'all'),
                'event' => (string) $event['key'],
            ]);

            return \App\Filament\Pages\NotificationTemplates::getUrl().'?'.http_build_query($query);
        };
    @endphp

    <div class="mx-auto w-full max-w-[96rem] space-y-6">
        <div class="flex flex-col gap-4 lg:flex-row lg:justify-end">
            <div class="grid gap-3 sm:grid-cols-3 lg:w-[34rem]">
                @foreach ($statCards as $card)
                    <div class="flex items-center gap-4 rounded-2xl border border-gray-200 bg-white px-5 py-4 shadow-sm dark:border-white/10 dark:bg-gray-900">
                        <span class="flex h-11 w-11 shrink-0 items-center justify-center rounded-xl border border-gray-200 bg-gray-50 text-gray-500 dark:border-white/10 dark:bg-white/5 dark:text-gray-400">
                            <x-filament::icon :icon="$card['icon']" class="h-6 w-6" />
                        </span>
                        <div class="min-w-0">
                            <p class="text-2xl font-semibold tracking-tight text-gray-950 dark:text-white">{{ $card['value'] }}</p>
                            <p class="text-sm text-gray-500 dark:text-gray-400">{{ $card['label'] }}</p>
                        </div>
                    </div>
                @endforeach
            </div>
        </div>

        <div class="grid gap-5 xl:grid-cols-[22rem_minmax(0,1fr)]">
            <aside class="overflow-hidden rounded-2xl border border-gray-200 bg-white shadow-sm dark:border-white/10 dark:bg-gray-900">
                <div class="space-y-4 border-b border-gray-200 p-5 dark:border-white/10">
                    <form method="GET" action="{{ \App\Filament\Pages\NotificationTemplates::getUrl() }}">
                        <input type="hidden" name="category" value="{{ $filters['category'] ?? 'all' }}">
                        <label class="relative block">
                            <span class="pointer-events-none absolute inset-y-0 left-0 flex items-center pl-3 text-gray-400">
                                <x-filament::icon icon="heroicon-o-magnifying-glass" class="h-5 w-5" />
                            </span>
                            <x-filament::input
                                type="search"
                                name="search"
                                placeholder="Search events"
                                value="{{ $filters['search'] ?? '' }}"
                                class="pl-10"
                            />
                        </label>
                    </form>

                    <div class="flex flex-wrap gap-2">
                        @foreach ($filterChips as $chip)
                            <a
                                href="{{ $chip['url'] }}"
                                class="rounded-lg px-2.5 py-1.5 text-xs font-semibold transition {{ $chip['active'] ? 'bg-gray-800 text-white shadow-sm dark:bg-white dark:text-gray-950' : 'text-gray-500 hover:bg-gray-50 hover:text-gray-950 dark:text-gray-400 dark:hover:bg-white/5 dark:hover:text-white' }}"
                            >
                                {{ $chip['label'] }}
                            </a>
                        @endforeach
                    </div>
                </div>

                @if ($eventRows === [])
                    <div class="flex min-h-72 flex-col items-center justify-center px-6 py-12 text-center">
                        <span class="flex h-12 w-12 items-center justify-center rounded-full bg-gray-50 text-gray-500 ring-1 ring-gray-200 dark:bg-white/5 dark:text-gray-400 dark:ring-white/10">
                            <x-filament::icon icon="heroicon-o-bell-alert" class="h-6 w-6" />
                        </span>
                        <h2 class="mt-4 text-sm font-semibold text-gray-950 dark:text-white">No events found</h2>
                        <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">Try another search or category.</p>
                    </div>
                @else
                    <nav class="divide-y divide-gray-100 dark:divide-white/10" aria-label="Notification events">
                        @foreach ($eventRows as $event)
                            @php
                                $isSelected = ($selectedEvent['key'] ?? '') === $event['key'];
                            @endphp

                            <a
                                href="{{ $eventUrl($event) }}"
                                class="group relative flex items-center gap-4 px-5 py-4 transition {{ $isSelected ? 'bg-warning-50/60 dark:bg-warning-500/10' : 'hover:bg-gray-50 dark:hover:bg-white/5' }}"
                            >
                                @if ($isSelected)
                                    <span class="absolute inset-y-0 left-0 w-1 bg-warning-400 dark:bg-warning-300"></span>
                                @endif

                                <span class="flex h-11 w-11 shrink-0 items-center justify-center rounded-xl border border-gray-200 bg-gray-50 text-gray-700 dark:border-white/10 dark:bg-white/5 dark:text-gray-300">
                                    <x-filament::icon :icon="$event['icon']" class="h-5 w-5" />
                                </span>

                                <span class="min-w-0 grow">
                                    <span class="block truncate text-sm font-semibold text-gray-950 dark:text-white">{{ $event['title'] }}</span>
                                    <span class="mt-1 block text-sm text-gray-500 dark:text-gray-400">
                                        {{ $event['count'] }} {{ $event['count'] === 1 ? 'template' : 'templates' }}
                                    </span>
                                </span>

                                <x-filament::icon icon="heroicon-m-chevron-right" class="h-5 w-5 shrink-0 text-gray-400 transition group-hover:text-gray-700 dark:text-gray-500 dark:group-hover:text-gray-200" />
                            </a>
                        @endforeach
                    </nav>
                @endif
            </aside>

            <section class="overflow-hidden rounded-2xl border border-gray-200 bg-white shadow-sm dark:border-white/10 dark:bg-gray-900">
                <div class="flex flex-col gap-5 border-b border-gray-200 p-6 sm:flex-row sm:items-center sm:justify-between dark:border-white/10">
                    <div class="flex min-w-0 items-center gap-5">
                        <span class="flex h-16 w-16 shrink-0 items-center justify-center rounded-full bg-gray-50 text-gray-700 ring-1 ring-gray-200 dark:bg-white/5 dark:text-gray-300 dark:ring-white/10">
                            <x-filament::icon :icon="$selectedEvent['icon'] ?? 'heroicon-o-bell'" class="h-8 w-8" />
                        </span>

                        <div class="min-w-0">
                            <div class="flex flex-wrap items-center gap-2">
                                <h2 class="text-xl font-semibold tracking-tight text-gray-950 dark:text-white">{{ $selectedEvent['title'] ?? 'Order created' }}</h2>
                                <span class="inline-flex items-center rounded-full bg-gray-100 px-3 py-1 text-xs font-semibold text-gray-700 dark:bg-white/10 dark:text-gray-200">
                                    {{ $selectedCategoryLabel }}
                                </span>
                            </div>
                            <p class="mt-2 text-sm text-gray-500 dark:text-gray-400">{{ $selectedEvent['description'] ?? 'Sent when a new order is created.' }}</p>
                        </div>
                    </div>

                    <button
                        type="button"
                        class="inline-flex items-center justify-center gap-2 rounded-xl border border-gray-200 bg-white px-4 py-2.5 text-sm font-semibold text-gray-700 shadow-sm transition hover:bg-gray-50 dark:border-white/10 dark:bg-gray-900 dark:text-gray-200 dark:hover:bg-white/5"
                    >
                        Manage event
                        <x-filament::icon icon="heroicon-m-chevron-down" class="h-4 w-4" />
                    </button>
                </div>

                @if ($selectedRows === [])
                    <div class="flex min-h-96 flex-col items-center justify-center px-6 py-16 text-center">
                        <span class="flex h-14 w-14 items-center justify-center rounded-full bg-gray-50 text-gray-500 ring-1 ring-gray-200 dark:bg-white/5 dark:text-gray-400 dark:ring-white/10">
                            <x-filament::icon icon="heroicon-o-document-text" class="h-7 w-7" />
                        </span>
                        <h3 class="mt-4 text-sm font-semibold text-gray-950 dark:text-white">No templates found</h3>
                        <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">Templates for this event will appear here once available.</p>
                    </div>
                @else
                    <div class="overflow-x-auto">
                        <table class="w-full min-w-[62rem] table-fixed text-sm">
                            <colgroup>
                                <col class="w-40">
                                <col class="w-28">
                                <col class="w-32">
                                <col class="w-36">
                                <col class="w-28">
                                <col class="w-44">
                                <col class="w-40">
                            </colgroup>
                            <thead class="bg-gray-50 text-left dark:bg-white/5">
                                <tr class="border-b border-gray-200 dark:border-white/10">
                                    <th class="px-4 py-4 font-semibold text-gray-600 dark:text-gray-300">Channel</th>
                                    <th class="px-4 py-4 font-semibold text-gray-600 dark:text-gray-300">Audience</th>
                                    <th class="px-4 py-4 font-semibold text-gray-600 dark:text-gray-300">Language</th>
                                    <th class="px-4 py-4 font-semibold text-gray-600 dark:text-gray-300">Source</th>
                                    <th class="px-4 py-4 font-semibold text-gray-600 dark:text-gray-300">Status</th>
                                    <th class="px-4 py-4 font-semibold text-gray-600 dark:text-gray-300">Last updated</th>
                                    <th class="px-4 py-4 font-semibold text-gray-600 dark:text-gray-300">Actions</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-gray-100 dark:divide-white/10">
                                @foreach ($selectedRows as $row)
                                    <tr class="bg-white transition hover:bg-gray-50/70 dark:bg-gray-900 dark:hover:bg-white/5">
                                        <td class="px-4 py-4 text-gray-950 dark:text-white">
                                            <div class="flex items-center gap-3">
                                                <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-full bg-gray-50 text-gray-700 ring-1 ring-gray-200 dark:bg-white/5 dark:text-gray-300 dark:ring-white/10">
                                                    <x-filament::icon :icon="$channelIcon($row['channel'])" class="h-5 w-5" />
                                                </span>
                                                <span class="whitespace-nowrap font-medium">{{ $row['channel_label'] }}</span>
                                            </div>
                                        </td>
                                        <td class="px-4 py-4 text-gray-600 dark:text-gray-300">{{ $row['audience_label'] }}</td>
                                        <td class="px-4 py-4 text-gray-600 dark:text-gray-300">{{ $row['language_label'] }}</td>
                                        <td class="px-4 py-4">
                                            <span class="inline-flex whitespace-nowrap rounded-lg bg-gray-100 px-3 py-1 text-xs font-medium text-gray-600 dark:bg-white/10 dark:text-gray-300">
                                                {{ $row['source'] }}
                                            </span>
                                        </td>
                                        <td class="px-4 py-4">
                                            <span class="inline-flex whitespace-nowrap rounded-lg px-3 py-1 text-xs font-semibold {{ $row['is_active'] ? 'bg-success-50 text-success-700 ring-1 ring-success-100 dark:bg-success-500/10 dark:text-success-300 dark:ring-success-500/20' : 'bg-gray-100 text-gray-600 ring-1 ring-gray-200 dark:bg-white/10 dark:text-gray-300 dark:ring-white/10' }}">
                                                {{ $row['status'] }}
                                            </span>
                                        </td>
                                        <td class="whitespace-nowrap px-4 py-4 text-gray-600 dark:text-gray-300">
                                            {{ optional($row['updated_at'])->format('d M Y H:i') ?? 'Not available' }}
                                        </td>
                                        <td class="px-4 py-4">
                                            <div class="flex items-center gap-2 whitespace-nowrap">
                                                <a
                                                    href="{{ \App\Filament\Pages\EditNotificationTemplate::getUrl(['template' => $row['route_key']]) }}"
                                                    class="inline-flex h-8 items-center justify-center rounded-lg border border-gray-200 bg-white px-3 text-xs font-semibold text-gray-700 shadow-sm transition hover:bg-gray-50 dark:border-white/10 dark:bg-gray-900 dark:text-gray-200 dark:hover:bg-white/5"
                                                >
                                                    Edit
                                                </a>
                                                <a
                                                    href="{{ \App\Filament\Pages\EditNotificationTemplate::getUrl(['template' => $row['route_key']]).'#live-preview' }}"
                                                    class="inline-flex h-8 items-center justify-center rounded-lg border border-gray-200 bg-white px-3 text-xs font-semibold text-gray-700 shadow-sm transition hover:bg-gray-50 dark:border-white/10 dark:bg-gray-900 dark:text-gray-200 dark:hover:bg-white/5"
                                                >
                                                    Preview
                                                </a>
                                            </div>
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </section>
        </div>
    </div>
</x-filament-panels::page>

<?php

namespace App\Filament\Pages;

use App\Filament\Pages\Concerns\InteractsWithAdminStore;
use App\Models\NotificationOutbox;
use App\Models\Store;
use App\Services\ResolveNotificationTemplateService;
use Filament\Actions\Action;
use Filament\Pages\Page;
use Filament\Support\Enums\Size;
use Filament\Support\Enums\Width;
use Livewire\Attributes\Locked;

class NotificationTemplates extends Page
{
    use InteractsWithAdminStore;

    protected static bool $shouldRegisterNavigation = false;

    protected static ?string $slug = 'settings/notifications/templates';

    protected string $view = 'filament.pages.notification-templates';

    #[Locked]
    public ?Store $store = null;

    public function mount(): void
    {
        $this->store = $this->resolveAdminStore();

        if (! $this->store instanceof Store) {
            $this->redirectRoute('admin.create-store', navigate: true);

            return;
        }

        $this->dispatchSessionNotifications();
    }

    public function getTitle(): string
    {
        return 'Notification templates';
    }

    public function getSubheading(): ?string
    {
        return 'Manage and customize the messages your store sends to customers.';
    }

    public function getMaxContentWidth(): Width
    {
        return Width::Full;
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('backToNotifications')
                ->label('Back to Notifications')
                ->icon('heroicon-o-arrow-left')
                ->color('gray')
                ->outlined()
                ->size(Size::Small)
                ->url(Notifications::getUrl()),
        ];
    }

    protected function getViewData(): array
    {
        $store = $this->currentStoreOrFail();
        $filters = [
            'search' => request()->query('search', ''),
            'category' => request()->query('category', 'all'),
            'event' => request()->query('event', NotificationOutbox::EVENT_ORDER_CREATED),
        ];
        $rows = app(ResolveNotificationTemplateService::class)->matrix($store);
        $events = $this->eventBrowserRows($rows);
        $visibleEvents = $this->visibleEventBrowserRows($events, $filters);
        $selectedEvent = $this->selectedEvent($events, $visibleEvents, $filters);
        $selectedRows = array_values(array_filter(
            $rows,
            fn (array $row): bool => $row['event_key'] === $selectedEvent['key'],
        ));

        return [
            'store' => $store,
            'filters' => $filters,
            'eventRows' => $visibleEvents,
            'filterChips' => $this->filterChips($filters),
            'selectedEvent' => $selectedEvent,
            'selectedRows' => $selectedRows,
            'summaryStats' => $this->summaryStats($selectedRows),
        ];
    }

    private function currentStoreOrFail(): Store
    {
        $this->store = $this->currentMountedStoreOrFail($this->store);

        return $this->store;
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @return list<array<string, mixed>>
     */
    private function eventBrowserRows(array $rows): array
    {
        $events = [];

        foreach ($rows as $row) {
            $eventKey = (string) $row['event_key'];

            if (! isset($events[$eventKey])) {
                $events[$eventKey] = [
                    'key' => $eventKey,
                    'title' => (string) $row['event_label'],
                    'category' => $this->eventCategory($eventKey),
                    'icon' => $this->eventIcon($eventKey),
                    'description' => $this->eventDescription($eventKey, (string) $row['event_label']),
                    'count' => 0,
                ];
            }

            $events[$eventKey]['count']++;
        }

        usort($events, function (array $left, array $right): int {
            $order = $this->eventOrder();

            return [
                $order[$left['key']] ?? 999,
                $left['title'],
            ] <=> [
                $order[$right['key']] ?? 999,
                $right['title'],
            ];
        });

        return array_values($events);
    }

    /**
     * @param  list<array<string, mixed>>  $events
     * @param  array{search:mixed,category:mixed,event:mixed}  $filters
     * @return list<array<string, mixed>>
     */
    private function visibleEventBrowserRows(array $events, array $filters): array
    {
        $search = strtolower(trim((string) $filters['search']));
        $category = (string) $filters['category'];

        return array_values(array_filter($events, function (array $event) use ($category, $search): bool {
            if ($category !== 'all' && $event['category'] !== $category) {
                return false;
            }

            if ($search === '') {
                return true;
            }

            return str_contains(strtolower($event['title'].' '.$event['key']), $search);
        }));
    }

    /**
     * @param  list<array<string, mixed>>  $events
     * @param  list<array<string, mixed>>  $visibleEvents
     * @param  array{search:mixed,category:mixed,event:mixed}  $filters
     * @return array<string, mixed>
     */
    private function selectedEvent(array $events, array $visibleEvents, array $filters): array
    {
        $requestedEvent = (string) $filters['event'];
        $eventsByKey = [];

        foreach ($events as $event) {
            $eventsByKey[$event['key']] = $event;
        }

        $selectedEvent = $eventsByKey[$requestedEvent]
            ?? $eventsByKey[NotificationOutbox::EVENT_ORDER_CREATED]
            ?? $events[0]
            ?? [
                'key' => '',
                'title' => 'Order created',
                'category' => 'order',
                'icon' => 'heroicon-o-shopping-cart',
                'description' => 'Sent when a new order is created.',
                'count' => 0,
            ];

        if ($visibleEvents !== [] && ! in_array($selectedEvent['key'], array_column($visibleEvents, 'key'), true)) {
            $selectedEvent = $visibleEvents[0];
        }

        return $selectedEvent;
    }

    /**
     * @param  array{search:mixed,category:mixed,event:mixed}  $filters
     * @return list<array{label:string,category:string,url:string,active:bool}>
     */
    private function filterChips(array $filters): array
    {
        return array_map(function (array $chip) use ($filters): array {
            $query = array_filter([
                'search' => (string) $filters['search'] !== '' ? (string) $filters['search'] : null,
                'category' => $chip['category'],
            ]);

            return [
                ...$chip,
                'url' => $this->templatesUrl($query),
                'active' => (string) $filters['category'] === $chip['category'],
            ];
        }, [
            ['label' => 'All events', 'category' => 'all'],
            ['label' => 'Order', 'category' => 'order'],
            ['label' => 'Customer', 'category' => 'customer'],
            ['label' => 'Product', 'category' => 'product'],
            ['label' => 'Other', 'category' => 'other'],
        ]);
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @return array{templates:int,channels:int,languages:int}
     */
    private function summaryStats(array $rows): array
    {
        return [
            'templates' => count($rows),
            'channels' => count(array_unique(array_column($rows, 'channel'))),
            'languages' => count(array_unique(array_column($rows, 'language'))),
        ];
    }

    /**
     * @return array<string, int>
     */
    private function eventOrder(): array
    {
        return [
            NotificationOutbox::EVENT_ORDER_CREATED => 1,
            NotificationOutbox::EVENT_ORDER_PAID => 2,
            NotificationOutbox::EVENT_ORDER_SHIPPED => 3,
            NotificationOutbox::EVENT_ORDER_EXPIRED => 4,
            NotificationOutbox::EVENT_MERCHANT_ORDER_CREATED => 5,
            NotificationOutbox::EVENT_MERCHANT_ORDER_PAID => 6,
            NotificationOutbox::EVENT_BILLING_INVOICE_CREATED => 7,
            NotificationOutbox::EVENT_BILLING_INVOICE_REMINDER => 8,
        ];
    }

    private function eventCategory(string $eventKey): string
    {
        if (str_starts_with($eventKey, 'order_') || str_starts_with($eventKey, 'merchant_order_')) {
            return 'order';
        }

        if (str_starts_with($eventKey, 'customer_') || str_contains($eventKey, 'password')) {
            return 'customer';
        }

        if (str_starts_with($eventKey, 'product_')) {
            return 'product';
        }

        return 'other';
    }

    private function eventIcon(string $eventKey): string
    {
        return match ($eventKey) {
            NotificationOutbox::EVENT_ORDER_CREATED => 'heroicon-o-shopping-cart',
            NotificationOutbox::EVENT_ORDER_PAID => 'heroicon-o-credit-card',
            NotificationOutbox::EVENT_ORDER_SHIPPED => 'heroicon-o-truck',
            NotificationOutbox::EVENT_ORDER_EXPIRED => 'heroicon-o-clock',
            NotificationOutbox::EVENT_MERCHANT_ORDER_CREATED => 'heroicon-o-user-plus',
            NotificationOutbox::EVENT_MERCHANT_ORDER_PAID => 'heroicon-o-building-storefront',
            NotificationOutbox::EVENT_BILLING_INVOICE_CREATED,
            NotificationOutbox::EVENT_BILLING_INVOICE_REMINDER => 'heroicon-o-document-text',
            default => 'heroicon-o-bell',
        };
    }

    private function eventDescription(string $eventKey, string $eventLabel): string
    {
        return match ($eventKey) {
            NotificationOutbox::EVENT_ORDER_CREATED => 'Sent when a new order is created.',
            NotificationOutbox::EVENT_ORDER_PAID => 'Sent when an order is paid.',
            NotificationOutbox::EVENT_ORDER_SHIPPED => 'Sent when an order is shipped.',
            NotificationOutbox::EVENT_ORDER_EXPIRED => 'Sent when an order payment expires.',
            NotificationOutbox::EVENT_MERCHANT_ORDER_CREATED => 'Sent to the store team for new orders.',
            NotificationOutbox::EVENT_MERCHANT_ORDER_PAID => 'Sent to the store team for paid orders.',
            NotificationOutbox::EVENT_BILLING_INVOICE_CREATED => 'Sent when a billing invoice is created.',
            NotificationOutbox::EVENT_BILLING_INVOICE_REMINDER => 'Sent as a billing reminder.',
            default => 'Manage templates for '.strtolower($eventLabel).'.',
        };
    }

    /**
     * @param  array<string, string>  $query
     */
    private function templatesUrl(array $query = []): string
    {
        $query = array_filter($query, fn (?string $value): bool => filled($value));

        return static::getUrl().($query === [] ? '' : '?'.http_build_query($query));
    }
}

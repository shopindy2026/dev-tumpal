<?php

namespace App\Services;

use App\Models\NotificationTemplate;
use App\Models\Store;
use App\Models\StoreNotificationSetting;

class EnsureStoreNotificationDefaultsService
{
    public function __construct(
        private readonly NotificationEventCatalog $notificationEventCatalog,
        private readonly SystemSettingsService $systemSettingsService,
    ) {}

    public function ensureForStore(Store $store): StoreNotificationSetting
    {
        $this->ensurePlatformDefaults();
        $notificationDefaults = $this->systemSettingsService->notificationDefaults();
        $autoApply = (bool) ($notificationDefaults['auto_apply_to_new_stores'] ?? true);

        return StoreNotificationSetting::query()->firstOrCreate(
            ['store_id' => $store->id],
            [
                'customer_whatsapp_enabled' => $autoApply
                    ? (bool) ($notificationDefaults['customer_whatsapp_enabled'] ?? true)
                    : true,
                'customer_email_enabled' => $autoApply
                    ? (bool) ($notificationDefaults['customer_email_enabled'] ?? true)
                    : true,
                'merchant_whatsapp_enabled' => $autoApply
                    ? (bool) ($notificationDefaults['merchant_whatsapp_enabled'] ?? true)
                    : true,
                'merchant_email_enabled' => $autoApply
                    ? (bool) ($notificationDefaults['merchant_email_enabled'] ?? true)
                    : true,
                'default_language' => $autoApply
                    ? (string) ($notificationDefaults['default_language'] ?? 'id')
                    : 'id',
            ],
        );
    }

    public function ensurePlatformDefaults(): void
    {
        foreach ($this->notificationEventCatalog->events() as $eventKey => $definition) {
            if (! $this->shouldMaterializePlatformTemplate($definition)) {
                continue;
            }

            foreach ($this->notificationEventCatalog->channels() as $channel) {
                foreach ($this->notificationEventCatalog->languages() as $language) {
                    $templateKey = $this->platformTemplateKey($eventKey, $channel, $language);
                    $defaults = $this->notificationEventCatalog->defaultTemplate($eventKey, $channel, $language);

                    NotificationTemplate::query()->firstOrCreate(
                        ['template_key' => $templateKey],
                        [
                            'store_id' => null,
                            'scope' => NotificationTemplate::SCOPE_PLATFORM_DEFAULT,
                            'event_key' => $eventKey,
                            'audience' => (string) $definition['audience'],
                            'channel' => $channel,
                            'language' => $language,
                            'subject' => $defaults['subject'],
                            'body' => $defaults['body'],
                            'is_active' => true,
                            'published_at' => now(),
                            'draft_subject' => $defaults['subject'],
                            'draft_body' => $defaults['body'],
                            'draft_is_active' => true,
                            'draft_saved_at' => now(),
                        ],
                    );
                }
            }
        }
    }

    public function platformTemplateKey(string $eventKey, string $channel, string $language): string
    {
        return implode(':', ['platform', $eventKey, $channel, $language]);
    }

    public function storeTemplateKey(Store $store, string $eventKey, string $channel, string $language): string
    {
        return implode(':', ['store', $store->id, $eventKey, $channel, $language]);
    }

    /**
     * @param  array<string, mixed>  $definition
     */
    private function shouldMaterializePlatformTemplate(array $definition): bool
    {
        return (bool) ($definition['materialize_platform_template'] ?? true);
    }
}

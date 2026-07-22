<?php

namespace App\Services;

use App\Models\NotificationTemplate;
use App\Models\Store;
use Illuminate\Support\Arr;

class ManageNotificationTemplatesService
{
    public function __construct(
        private readonly EnsureStoreNotificationDefaultsService $ensureStoreNotificationDefaultsService,
        private readonly NotificationEventCatalog $notificationEventCatalog,
        private readonly ValidateNotificationTemplateService $validateNotificationTemplateService,
    ) {
    }

    /**
     * @param  array<string, mixed>  $input
     */
    public function saveDraft(Store $store, string $routeKey, array $input): NotificationTemplate
    {
        $template = $this->findOrNewOverride($store, $routeKey);

        $template->forceFill([
            'draft_subject' => $this->normalizeNullable($input['subject'] ?? null),
            'draft_body' => $this->normalizeNullable($input['body'] ?? null),
            'draft_is_active' => Arr::has($input, 'is_active') ? (bool) $input['is_active'] : true,
            'draft_saved_at' => now(),
        ])->save();

        return $template->fresh();
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array{template:NotificationTemplate, errors:array<string, string>}
     */
    public function saveAndApply(Store $store, string $routeKey, array $input): array
    {
        $parsed = $this->notificationEventCatalog->parseRouteKey($routeKey);
        $errors = $this->validateNotificationTemplateService->validateForApply($parsed['event_key'], $parsed['channel'], $input);

        if ($errors !== []) {
            return [
                'template' => $this->findOrNewOverride($store, $routeKey),
                'errors' => $errors,
            ];
        }

        $template = $this->findOrNewOverride($store, $routeKey);
        $subject = $parsed['channel'] === NotificationTemplate::CHANNEL_EMAIL
            ? $this->normalizeNullable($input['subject'] ?? null)
            : null;

        $template->forceFill([
            'subject' => $subject,
            'body' => $this->normalizeNullable($input['body'] ?? null),
            'is_active' => Arr::has($input, 'is_active') ? (bool) $input['is_active'] : true,
            'published_at' => now(),
            'draft_subject' => $subject,
            'draft_body' => $this->normalizeNullable($input['body'] ?? null),
            'draft_is_active' => Arr::has($input, 'is_active') ? (bool) $input['is_active'] : true,
            'draft_saved_at' => now(),
        ])->save();

        return [
            'template' => $template->fresh(),
            'errors' => [],
        ];
    }

    public function resetToDefault(Store $store, string $routeKey): void
    {
        $parsed = $this->notificationEventCatalog->parseRouteKey($routeKey);

        NotificationTemplate::query()
            ->where('template_key', $this->ensureStoreNotificationDefaultsService->storeTemplateKey($store, $parsed['event_key'], $parsed['channel'], $parsed['language']))
            ->delete();
    }

    private function findOrNewOverride(Store $store, string $routeKey): NotificationTemplate
    {
        $this->ensureStoreNotificationDefaultsService->ensureForStore($store);
        $parsed = $this->notificationEventCatalog->parseRouteKey($routeKey);

        $template = NotificationTemplate::query()
            ->where('template_key', $this->ensureStoreNotificationDefaultsService->storeTemplateKey($store, $parsed['event_key'], $parsed['channel'], $parsed['language']))
            ->first();

        if ($template instanceof NotificationTemplate) {
            return $template;
        }

        return new NotificationTemplate([
            'store_id' => $store->id,
            'scope' => NotificationTemplate::SCOPE_STORE_OVERRIDE,
            'template_key' => $this->ensureStoreNotificationDefaultsService->storeTemplateKey($store, $parsed['event_key'], $parsed['channel'], $parsed['language']),
            'event_key' => $parsed['event_key'],
            'audience' => $this->notificationEventCatalog->audienceFor($parsed['event_key']),
            'channel' => $parsed['channel'],
            'language' => $parsed['language'],
        ]);
    }

    private function normalizeNullable(mixed $value): ?string
    {
        $value = is_string($value) ? trim($value) : null;

        return $value === '' ? null : $value;
    }
}

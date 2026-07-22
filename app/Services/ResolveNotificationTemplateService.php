<?php

namespace App\Services;

use App\Models\NotificationTemplate;
use App\Models\Store;

class ResolveNotificationTemplateService
{
    public function __construct(
        private readonly EnsureStoreNotificationDefaultsService $ensureStoreNotificationDefaultsService,
        private readonly NotificationEventCatalog $notificationEventCatalog,
        private readonly ValidateNotificationTemplateService $validateNotificationTemplateService,
        private readonly RenderNotificationTemplateService $renderNotificationTemplateService,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function effectiveTemplate(Store $store, string $eventKey, string $channel, string $language = NotificationTemplate::LANGUAGE_ID): array
    {
        $this->ensureStoreNotificationDefaultsService->ensureForStore($store);

        $default = NotificationTemplate::query()
            ->where('template_key', $this->ensureStoreNotificationDefaultsService->platformTemplateKey($eventKey, $channel, $language))
            ->firstOrFail();

        $override = NotificationTemplate::query()
            ->where('template_key', $this->ensureStoreNotificationDefaultsService->storeTemplateKey($store, $eventKey, $channel, $language))
            ->first();

        $effective = $override instanceof NotificationTemplate && $override->isPublishedOverride()
            ? $override
            : $default;

        return [
            'event_key' => $eventKey,
            'event_label' => $this->notificationEventCatalog->labelFor($eventKey),
            'audience' => $this->notificationEventCatalog->audienceFor($eventKey),
            'audience_label' => $this->notificationEventCatalog->audienceLabel($this->notificationEventCatalog->audienceFor($eventKey)),
            'channel' => $channel,
            'channel_label' => $this->notificationEventCatalog->channelLabel($channel),
            'language' => $language,
            'language_label' => $this->notificationEventCatalog->languageLabel($language),
            'source' => $effective->scope === NotificationTemplate::SCOPE_STORE_OVERRIDE ? 'Store override' : 'Platform default',
            'source_key' => $effective->scope === NotificationTemplate::SCOPE_STORE_OVERRIDE ? 'override' : 'default',
            'status' => (bool) $effective->is_active ? 'Active' : 'Inactive',
            'is_active' => (bool) $effective->is_active,
            'subject' => $effective->subject,
            'body' => $effective->body,
            'effective_template' => $effective,
            'default_template' => $default,
            'override_template' => $override,
            'has_override' => $override instanceof NotificationTemplate && $override->isPublishedOverride(),
            'updated_at' => $override instanceof NotificationTemplate && $override->isPublishedOverride() ? $override->updated_at : $default->updated_at,
            'route_key' => $this->notificationEventCatalog->routeKey($eventKey, $channel, $language),
        ];
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return list<array<string, mixed>>
     */
    public function matrix(Store $store, array $filters = []): array
    {
        $rows = [];
        $search = strtolower(trim((string) ($filters['search'] ?? '')));

        foreach ($this->notificationEventCatalog->events() as $eventKey => $definition) {
            if (! (bool) ($definition['materialize_platform_template'] ?? true)) {
                continue;
            }

            foreach (($definition['channels'] ?? $this->notificationEventCatalog->channels()) as $channel) {
                foreach ($this->notificationEventCatalog->languages() as $language) {
                    $row = $this->effectiveTemplate($store, $eventKey, $channel, $language);

                    if (($filters['audience'] ?? 'all') !== 'all' && $row['audience'] !== $filters['audience']) {
                        continue;
                    }

                    if (($filters['channel'] ?? 'all') !== 'all' && $row['channel'] !== $filters['channel']) {
                        continue;
                    }

                    if (($filters['language'] ?? 'all') !== 'all' && $row['language'] !== $filters['language']) {
                        continue;
                    }

                    if (($filters['status'] ?? 'all') !== 'all') {
                        $statusFilter = (string) $filters['status'];

                        if ($statusFilter === 'active' && ! $row['is_active']) {
                            continue;
                        }

                        if ($statusFilter === 'inactive' && $row['is_active']) {
                            continue;
                        }

                        if ($statusFilter === 'overridden' && ! $row['has_override']) {
                            continue;
                        }

                        if ($statusFilter === 'default' && $row['has_override']) {
                            continue;
                        }
                    }

                    if ($search !== '' && ! str_contains(strtolower($row['event_key'].' '.$row['event_label']), $search)) {
                        continue;
                    }

                    $rows[] = $row;
                }
            }
        }

        usort($rows, function (array $left, array $right): int {
            return [$left['event_label'], $left['channel'], $left['language']] <=> [$right['event_label'], $right['channel'], $right['language']];
        });

        return $rows;
    }

    /**
     * @return array<string, mixed>
     */
    public function editor(Store $store, string $routeKey, array $state = []): array
    {
        $parsed = $this->notificationEventCatalog->parseRouteKey($routeKey);
        $effective = $this->effectiveTemplate($store, $parsed['event_key'], $parsed['channel'], $parsed['language']);
        $override = $effective['override_template'];
        $default = $effective['default_template'];

        $subject = array_key_exists('subject', $state)
            ? $state['subject']
            : ($override?->draft_subject ?? $override?->subject ?? $default->subject);
        $body = array_key_exists('body', $state)
            ? $state['body']
            : ($override?->draft_body ?? $override?->body ?? $default->body);
        $active = array_key_exists('is_active', $state)
            ? (bool) $state['is_active']
            : ($override?->draft_is_active ?? $override?->is_active ?? $default->is_active ?? true);

        $validation = $this->validateNotificationTemplateService->validationStatus(
            $parsed['event_key'],
            $parsed['channel'],
            [
                'subject' => $subject,
                'body' => $body,
            ],
        );

        return [
            ...$effective,
            'form' => [
                'subject' => $subject,
                'body' => $body,
                'is_active' => $active,
            ],
            'required_variables' => $this->notificationEventCatalog->requiredVariablesFor($parsed['event_key']),
            'variable_groups' => $this->notificationEventCatalog->variableGroups(),
            'validation' => $validation,
            'preview_subject' => $this->renderNotificationTemplateService->render((string) $subject, $this->renderNotificationTemplateService->previewSampleVariables()),
            'preview_body' => $this->renderNotificationTemplateService->render((string) $body, $this->renderNotificationTemplateService->previewSampleVariables()),
            'is_email' => $parsed['channel'] === NotificationTemplate::CHANNEL_EMAIL,
            'using_default' => ! $effective['has_override'],
            'has_unapplied_draft' => $override instanceof NotificationTemplate
                && $override->draft_saved_at !== null
                && (! $override->isPublishedOverride() || $override->draft_saved_at->gt($override->updated_at ?? $override->draft_saved_at)),
        ];
    }
}

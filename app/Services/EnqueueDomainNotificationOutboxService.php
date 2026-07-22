<?php

namespace App\Services;

use App\Jobs\ProcessNotificationOutboxJob;
use App\Models\ManagedDomain;
use App\Models\ManagedDomainOrder;
use App\Models\NotificationOutbox;
use App\Models\NotificationTemplate;
use App\Models\Store;

class EnqueueDomainNotificationOutboxService
{
    public function __construct(
        private readonly EnsureStoreNotificationDefaultsService $ensureStoreNotificationDefaultsService,
        private readonly NotificationEventCatalog $notificationEventCatalog,
        private readonly RenderNotificationTemplateService $renderNotificationTemplateService,
        private readonly ValidateNotificationTemplateService $validateNotificationTemplateService,
        private readonly SystemSettingsService $systemSettingsService,
    ) {}

    public function pendingReview(ManagedDomain $managedDomain, string $reviewStatus): int
    {
        return $this->enqueueForManagedDomain(
            managedDomain: $managedDomain,
            eventKey: NotificationOutbox::EVENT_DOMAIN_PENDING_REVIEW,
            variables: [
                'domain_name' => $managedDomain->domain_name,
                'review_status' => $reviewStatus,
            ],
            variant: 'review:'.$reviewStatus,
            toggle: 'lifecycle',
        );
    }

    public function expiringSoon(ManagedDomain $managedDomain, string $expiryDate): int
    {
        return $this->enqueueForManagedDomain(
            managedDomain: $managedDomain,
            eventKey: NotificationOutbox::EVENT_DOMAIN_EXPIRING_SOON,
            variables: [
                'domain_name' => $managedDomain->domain_name,
                'expiry_date' => $expiryDate,
            ],
            variant: 'expiry:'.$expiryDate,
            toggle: 'lifecycle',
        );
    }

    public function renewalFailed(ManagedDomainOrder $order, string $nextStep): int
    {
        $managedDomain = $order->managedDomain;

        if (! $managedDomain instanceof ManagedDomain) {
            return 0;
        }

        return $this->enqueueForManagedDomain(
            managedDomain: $managedDomain,
            eventKey: NotificationOutbox::EVENT_DOMAIN_RENEWAL_FAILED,
            variables: [
                'domain_name' => $managedDomain->domain_name,
                'next_step' => $nextStep,
            ],
            variant: 'order:'.$order->id,
            toggle: 'lifecycle',
            targetType: ManagedDomainOrder::class,
            targetId: $order->id,
        );
    }

    public function dnsDriftDetected(ManagedDomain $managedDomain, string $driftSummary): int
    {
        return $this->enqueueForManagedDomain(
            managedDomain: $managedDomain,
            eventKey: NotificationOutbox::EVENT_DOMAIN_DNS_DRIFT_DETECTED,
            variables: [
                'domain_name' => $managedDomain->domain_name,
                'drift_summary' => $driftSummary,
            ],
            variant: 'drift:'.sha1($driftSummary),
            toggle: 'dns',
        );
    }

    public function identityFallbackRestored(ManagedDomain $managedDomain, string $identityDomain): int
    {
        return $this->enqueueForManagedDomain(
            managedDomain: $managedDomain,
            eventKey: NotificationOutbox::EVENT_DOMAIN_IDENTITY_FALLBACK_RESTORED,
            variables: [
                'domain_name' => $managedDomain->domain_name,
                'identity_domain' => $identityDomain,
            ],
            variant: 'incident:'.now()->format('YmdHi'),
            toggle: 'dns',
        );
    }

    /**
     * @param  array<string, string>  $variables
     */
    private function enqueueForManagedDomain(
        ManagedDomain $managedDomain,
        string $eventKey,
        array $variables,
        string $toggle,
        ?string $variant = null,
        string $targetType = ManagedDomain::class,
        ?int $targetId = null,
    ): int {
        $managedDomain->loadMissing('store.notificationSettings');

        $store = $managedDomain->store;

        if (! $store instanceof Store) {
            return 0;
        }

        $settings = $store->notificationSettings ?: $this->ensureStoreNotificationDefaultsService->ensureForStore($store);

        if (! $this->toggleEnabled($settings, $toggle)) {
            return 0;
        }

        $language = (string) ($settings->default_language ?? $this->systemSettingsService->defaultNotificationLanguage());
        $recipient = (string) ($store->contact_email ?? '');

        if ($recipient === '') {
            return 0;
        }

        $defaultTemplate = $this->notificationEventCatalog->defaultTemplate($eventKey, NotificationTemplate::CHANNEL_EMAIL, $language);
        $template = $this->effectiveTemplate($store, $eventKey, $language, $defaultTemplate);

        if (! (bool) ($template['is_active'] ?? false)) {
            return 0;
        }

        $validationErrors = $this->validateNotificationTemplateService->validateForApply($eventKey, NotificationTemplate::CHANNEL_EMAIL, [
            'subject' => (string) ($template['subject'] ?? ''),
            'body' => (string) ($template['body'] ?? ''),
        ]);

        if ($validationErrors !== []) {
            return 0;
        }

        $variables = [
            'store_name' => (string) $store->name,
            ...$variables,
        ];

        $subject = $this->renderNotificationTemplateService->render((string) ($template['subject'] ?? ''), $variables);
        $body = $this->renderNotificationTemplateService->render((string) ($template['body'] ?? ''), $variables);
        $targetId ??= $managedDomain->id;

        $record = NotificationOutbox::query()->firstOrCreate(
            [
                'dedupe_key' => $this->dedupeKey(
                    storeId: (int) $store->id,
                    eventKey: $eventKey,
                    audience: NotificationOutbox::AUDIENCE_MERCHANT,
                    channel: NotificationOutbox::CHANNEL_EMAIL,
                    targetType: $targetType,
                    targetId: $targetId,
                    recipient: $recipient,
                    variant: $variant,
                ),
            ],
            [
                'store_id' => $store->id,
                'event_key' => $eventKey,
                'audience' => NotificationOutbox::AUDIENCE_MERCHANT,
                'channel' => NotificationOutbox::CHANNEL_EMAIL,
                'language' => $language,
                'recipient' => $recipient,
                'subject' => $subject,
                'body' => $body,
                'target_type' => $targetType,
                'target_id' => $targetId,
                'payload_json' => [
                    'variables' => $variables,
                    'variant' => $variant,
                ],
                'status' => NotificationOutbox::STATUS_PENDING,
                'queued_at' => now(),
                'attempt_count' => 0,
            ],
        );

        if ($record->wasRecentlyCreated) {
            ProcessNotificationOutboxJob::dispatch($record->id)->afterCommit();

            return 1;
        }

        return 0;
    }

    /**
     * @param  array<string, mixed>  $defaultTemplate
     * @return array{subject:?string, body:?string, is_active:bool}
     */
    private function effectiveTemplate(Store $store, string $eventKey, string $language, array $defaultTemplate): array
    {
        $override = NotificationTemplate::query()
            ->where('store_id', $store->id)
            ->where('template_key', $this->ensureStoreNotificationDefaultsService->storeTemplateKey($store, $eventKey, NotificationTemplate::CHANNEL_EMAIL, $language))
            ->first();

        if ($override instanceof NotificationTemplate && $override->isPublishedOverride()) {
            return [
                'subject' => $override->subject,
                'body' => $override->body,
                'is_active' => (bool) $override->is_active,
            ];
        }

        return [
            'subject' => $defaultTemplate['subject'],
            'body' => $defaultTemplate['body'],
            'is_active' => (bool) $defaultTemplate['is_active'],
        ];
    }

    private function toggleEnabled(object $settings, string $toggle): bool
    {
        return match ($toggle) {
            'dns' => (bool) ($settings->merchant_domain_dns_email_enabled ?? false),
            default => (bool) ($settings->merchant_domain_lifecycle_email_enabled ?? false),
        };
    }

    private function dedupeKey(
        int $storeId,
        string $eventKey,
        string $audience,
        string $channel,
        string $targetType,
        int $targetId,
        string $recipient,
        ?string $variant = null,
    ): string {
        return implode(':', array_filter([
            'notification',
            $storeId,
            $eventKey,
            $audience,
            $channel,
            class_basename($targetType),
            $targetId,
            md5($recipient),
            $variant,
        ], fn (?string $value): bool => filled($value)));
    }
}

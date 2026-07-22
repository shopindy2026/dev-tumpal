<?php

namespace App\Services;

use App\Models\NotificationOutbox;
use App\Models\Store;
use RuntimeException;

class EmailIdentityService
{
    public function __construct(
        private readonly SystemSettingsService $systemSettingsService,
    ) {}

    /**
     * @return array{scope:string,name:string,email:string,reply_to_email:string,from:string}
     */
    public function platformSupport(): array
    {
        $settings = $this->systemSettingsService->emailSettings();

        return $this->identity(
            'platform_support',
            $settings['platform_support_from_name'],
            $settings['platform_support_from_email'],
            $settings['platform_support_reply_to_email'],
        );
    }

    /**
     * @return array{scope:string,name:string,email:string,reply_to_email:string,from:string}
     */
    public function platformBilling(): array
    {
        $settings = $this->systemSettingsService->emailSettings();

        return $this->identity(
            'platform_billing',
            $settings['platform_billing_from_name'],
            $settings['platform_billing_from_email'],
            $settings['platform_billing_reply_to_email'],
        );
    }

    /**
     * @return array{scope:string,name:string,email:string,reply_to_email:string,from:string}
     */
    public function platformDomains(): array
    {
        $settings = $this->systemSettingsService->emailSettings();

        return $this->identity(
            'platform_domains',
            $settings['platform_domains_from_name'],
            $settings['platform_domains_from_email'],
            $settings['platform_domains_reply_to_email'],
        );
    }

    /**
     * @return array{scope:string,name:string,email:string,reply_to_email:string,from:string}
     */
    public function storeCustomer(Store $store): array
    {
        $settings = $this->systemSettingsService->emailSettings();
        $notificationSettings = $store->notificationSettings;
        $senderName = filled($notificationSettings?->sender_display_name)
            ? (string) $notificationSettings->sender_display_name
            : $this->renderStoreSenderName($settings['store_notifications_from_name_template'], $store);
        $replyTo = filled($notificationSettings?->reply_to_email)
            ? (string) $notificationSettings->reply_to_email
            : ((string) $store->contact_email ?: $settings['platform_support_reply_to_email']);

        return $this->identity(
            'store_customer',
            $senderName,
            $settings['store_notifications_from_email'],
            $replyTo,
        );
    }

    /**
     * @return array{scope:string,name:string,email:string,reply_to_email:string,from:string}
     */
    public function storeOperations(Store $store): array
    {
        $settings = $this->systemSettingsService->emailSettings();

        return $this->identity(
            'store_operations',
            $settings['store_ops_from_name'],
            $settings['store_notifications_from_email'],
            $settings['platform_support_reply_to_email'],
        );
    }

    /**
     * @return array{scope:string,name:string,email:string,reply_to_email:string,from:string}
     */
    public function forOutbox(NotificationOutbox $outbox): array
    {
        $eventKey = (string) $outbox->event_key;

        if ((string) $outbox->audience === NotificationOutbox::AUDIENCE_CUSTOMER) {
            return $this->storeCustomer($this->requireStore($outbox));
        }

        if (str_starts_with($eventKey, 'domain_')) {
            return $this->platformDomains();
        }

        if ((string) $outbox->audience === NotificationOutbox::AUDIENCE_BILLING) {
            return $this->platformBilling();
        }

        return $this->storeOperations($this->requireStore($outbox));
    }

    public function canSendPlatformEmail(): bool
    {
        $settings = $this->systemSettingsService->emailSettings();

        return $settings['email_sending_enabled'] && $settings['platform_email_enabled'];
    }

    public function canSendStoreTransactionalEmail(): bool
    {
        $settings = $this->systemSettingsService->emailSettings();

        return $settings['email_sending_enabled'] && $settings['store_transactional_email_enabled'];
    }

    /**
     * @return array{from:string,reply_to_email:string}
     */
    public function storeCustomerPreview(Store $store): array
    {
        $identity = $this->storeCustomer($store);

        return [
            'from' => $identity['from'],
            'reply_to_email' => $identity['reply_to_email'],
        ];
    }

    private function renderStoreSenderName(string $template, Store $store): string
    {
        return strtr($template, [
            '{{store_name}}' => (string) $store->name,
            '{store_name}' => (string) $store->name,
        ]);
    }

    /**
     * @return array{scope:string,name:string,email:string,reply_to_email:string,from:string}
     */
    private function identity(string $scope, string $name, string $email, string $replyToEmail): array
    {
        $name = $this->cleanHeaderValue($name);
        $email = $this->cleanHeaderValue($email);
        $replyToEmail = $this->cleanHeaderValue($replyToEmail);

        return [
            'scope' => $scope,
            'name' => $name,
            'email' => $email,
            'reply_to_email' => $replyToEmail,
            'from' => sprintf('%s <%s>', $name, $email),
        ];
    }

    private function cleanHeaderValue(string $value): string
    {
        $value = preg_replace('/[\x00-\x1F\x7F<>"]+/', ' ', $value) ?? '';
        $value = preg_replace('/\s+/', ' ', $value) ?? '';

        return trim($value);
    }

    private function requireStore(NotificationOutbox $outbox): Store
    {
        $outbox->loadMissing('store.notificationSettings');

        if (! $outbox->store instanceof Store) {
            throw new RuntimeException('Notification outbox email requires a store.');
        }

        return $outbox->store;
    }
}

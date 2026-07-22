<?php

namespace App\Services;

use App\Models\NotificationOutbox;
use RuntimeException;

class SendNotificationEmailService
{
    public function __construct(
        private readonly EmailIdentityService $emailIdentityService,
        private readonly ResendEmailClient $resendEmailClient,
    ) {}

    /**
     * @return array{provider_message_id:string|null,transport:string,provider:string}
     */
    public function send(NotificationOutbox $outbox): array
    {
        $outbox->loadMissing('store.notificationSettings');
        $identity = $this->emailIdentityService->forOutbox($outbox);

        if ((string) $outbox->audience === NotificationOutbox::AUDIENCE_CUSTOMER) {
            if (! $this->emailIdentityService->canSendStoreTransactionalEmail()) {
                throw new RuntimeException('Store transactional email sending is disabled.');
            }
        } elseif (! $this->emailIdentityService->canSendPlatformEmail()) {
            throw new RuntimeException('Platform email sending is disabled.');
        }

        $result = $this->resendEmailClient->send([
            'from' => $identity['from'],
            'to' => [(string) $outbox->recipient],
            'subject' => (string) $outbox->subject,
            'html' => view('emails.notifications.generic', [
                'subject' => $outbox->subject,
                'body' => (string) $outbox->body,
            ])->render(),
            'text' => (string) $outbox->body,
            'reply_to' => $identity['reply_to_email'],
            'tags' => [
                ['name' => 'lane', 'value' => (string) $outbox->audience],
                ['name' => 'event', 'value' => (string) $outbox->event_key],
            ],
        ], filled($outbox->dedupe_key) ? (string) $outbox->dedupe_key : null);

        $outbox->forceFill([
            'sender_scope' => $identity['scope'],
            'sender_name' => $identity['name'],
            'sender_email' => $identity['email'],
            'reply_to_email' => $identity['reply_to_email'],
            'provider' => $result['provider'],
        ])->save();

        return $result;
    }
}

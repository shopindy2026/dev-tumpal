<?php

namespace App\Services;

use App\Models\NotificationOutbox;
use Illuminate\Support\Facades\DB;

class HandleResendWebhookService
{
    /**
     * @param  array<string, mixed>  $payload
     * @return array{matched: bool, provider_message_id?: string, status?: string, reason?: string}
     */
    public function handle(array $payload, ?string $webhookId = null): array
    {
        $providerMessageId = $this->providerMessageId($payload);

        if ($providerMessageId === '') {
            return [
                'matched' => false,
                'reason' => 'missing_provider_message_id',
            ];
        }

        return DB::transaction(function () use ($payload, $providerMessageId, $webhookId): array {
            $outbox = NotificationOutbox::query()
                ->where('provider_message_id', $providerMessageId)
                ->where('channel', NotificationOutbox::CHANNEL_EMAIL)
                ->where('provider', 'resend')
                ->lockForUpdate()
                ->first();

            if (! $outbox instanceof NotificationOutbox) {
                return [
                    'matched' => false,
                    'provider_message_id' => $providerMessageId,
                    'reason' => 'outbox_not_found',
                ];
            }

            $type = (string) data_get($payload, 'type', '');
            $payloadJson = $outbox->payload_json ?? [];
            $events = data_get($payloadJson, 'resend.events', []);
            $events = is_array($events) ? $events : [];

            if (! $this->hasRecordedWebhook($events, $webhookId)) {
                $events[] = $this->storedEvent($payload, $providerMessageId, $webhookId);
            }

            data_set($payloadJson, 'resend.delivery_status', $this->deliveryStatus($type));
            data_set($payloadJson, 'resend.last_event_type', $type);
            data_set($payloadJson, 'resend.last_webhook_id', $webhookId);
            data_set($payloadJson, 'resend.last_received_at', now()->toISOString());
            data_set($payloadJson, 'resend.events', array_slice($events, -20));

            $updates = [
                'payload_json' => $payloadJson,
            ];

            if ($this->isFailureEvent($type)) {
                $updates = array_merge($updates, [
                    'status' => NotificationOutbox::STATUS_FAILED,
                    'failed_at' => now(),
                    'processing_started_at' => null,
                    'last_error' => $this->failureMessage($payload),
                ]);
            } elseif ($this->isAcceptedEvent($type) && $outbox->status !== NotificationOutbox::STATUS_FAILED) {
                $updates = array_merge($updates, [
                    'status' => NotificationOutbox::STATUS_SENT,
                    'sent_at' => $outbox->sent_at ?? now(),
                    'failed_at' => null,
                    'processing_started_at' => null,
                    'last_error' => null,
                ]);
            }

            $outbox->forceFill($updates)->save();

            return [
                'matched' => true,
                'provider_message_id' => $providerMessageId,
                'status' => (string) $outbox->fresh()->status,
            ];
        });
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function providerMessageId(array $payload): string
    {
        foreach (['data.email_id', 'data.id', 'data.emailId'] as $key) {
            $value = data_get($payload, $key);

            if (is_string($value) && $value !== '') {
                return $value;
            }
        }

        return '';
    }

    private function deliveryStatus(string $type): string
    {
        return str_replace('email.', '', $type);
    }

    private function isAcceptedEvent(string $type): bool
    {
        return in_array($type, [
            'email.sent',
            'email.delivered',
            'email.opened',
            'email.clicked',
            'email.delivery_delayed',
        ], true);
    }

    private function isFailureEvent(string $type): bool
    {
        return in_array($type, [
            'email.bounced',
            'email.complained',
            'email.failed',
            'email.suppressed',
        ], true);
    }

    /**
     * @param  array<int, mixed>  $events
     */
    private function hasRecordedWebhook(array $events, ?string $webhookId): bool
    {
        if ($webhookId === null || $webhookId === '') {
            return false;
        }

        foreach ($events as $event) {
            if (is_array($event) && ($event['webhook_id'] ?? null) === $webhookId) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    private function storedEvent(array $payload, string $providerMessageId, ?string $webhookId): array
    {
        return [
            'type' => (string) data_get($payload, 'type', ''),
            'created_at' => data_get($payload, 'created_at'),
            'received_at' => now()->toISOString(),
            'webhook_id' => $webhookId,
            'provider_message_id' => $providerMessageId,
            'to' => data_get($payload, 'data.to'),
            'subject' => data_get($payload, 'data.subject'),
            'reason' => $this->eventReason($payload),
        ];
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function failureMessage(array $payload): string
    {
        $type = (string) data_get($payload, 'type', 'email.failed');
        $reason = $this->eventReason($payload);

        return $reason !== ''
            ? "Resend reported {$type}: {$reason}"
            : "Resend reported {$type}.";
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function eventReason(array $payload): string
    {
        foreach ([
            'data.bounce.message',
            'data.complaint.message',
            'data.failed.message',
            'data.error.message',
            'data.reason',
        ] as $key) {
            $value = data_get($payload, $key);

            if (is_string($value) && $value !== '') {
                return $value;
            }
        }

        return '';
    }
}

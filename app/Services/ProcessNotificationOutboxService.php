<?php

namespace App\Services;

use App\Models\NotificationOutbox;
use Illuminate\Support\Facades\DB;

class ProcessNotificationOutboxService
{
    public function __construct(
        private readonly SendNotificationEmailService $sendNotificationEmailService,
        private readonly SendNotificationWhatsAppService $sendNotificationWhatsAppService,
    ) {
    }

    public function process(NotificationOutbox $notificationOutbox): NotificationOutbox
    {
        return DB::transaction(function () use ($notificationOutbox): NotificationOutbox {
            $locked = NotificationOutbox::query()
                ->whereKey($notificationOutbox->id)
                ->lockForUpdate()
                ->firstOrFail();

            if (! in_array((string) $locked->status, [NotificationOutbox::STATUS_PENDING, NotificationOutbox::STATUS_PROCESSING], true)) {
                return $locked;
            }

            if ((string) $locked->status === NotificationOutbox::STATUS_PROCESSING && $locked->processing_started_at !== null && $locked->processing_started_at->gt(now()->subMinutes(5))) {
                return $locked;
            }

            $locked->forceFill([
                'status' => NotificationOutbox::STATUS_PROCESSING,
                'processing_started_at' => now(),
                'last_error' => null,
                'attempt_count' => (int) $locked->attempt_count + 1,
            ])->save();

            try {
                $result = match ((string) $locked->channel) {
                    NotificationOutbox::CHANNEL_EMAIL => $this->sendNotificationEmailService->send($locked),
                    NotificationOutbox::CHANNEL_WHATSAPP => $this->sendNotificationWhatsAppService->send($locked),
                    default => throw new \RuntimeException('Unsupported notification channel.'),
                };

                $locked->forceFill([
                    'status' => NotificationOutbox::STATUS_SENT,
                    'provider_message_id' => $result['provider_message_id'] ?: null,
                    'sent_at' => now(),
                    'failed_at' => null,
                    'processing_started_at' => null,
                    'last_error' => null,
                    'payload_json' => array_merge($locked->payload_json ?? [], [
                        'delivery_result' => $result,
                    ]),
                ])->save();
            } catch (\Throwable $throwable) {
                $locked->forceFill([
                    'status' => NotificationOutbox::STATUS_FAILED,
                    'failed_at' => now(),
                    'processing_started_at' => null,
                    'last_error' => $throwable->getMessage(),
                ])->save();
            }

            return $locked->fresh();
        });
    }

    public function dispatchPending(int $limit = 100): int
    {
        $queued = NotificationOutbox::query()
            ->where('status', NotificationOutbox::STATUS_PENDING)
            ->orderBy('id')
            ->limit($limit)
            ->pluck('id');

        foreach ($queued as $id) {
            \App\Jobs\ProcessNotificationOutboxJob::dispatch((int) $id);
        }

        return $queued->count();
    }
}

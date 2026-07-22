<?php

namespace App\Jobs;

use App\Models\WebhookEvent;
use App\Services\ProcessWebhookEventService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class ProcessPaymentWebhookEventJob implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public readonly int $webhookEventId,
    ) {
    }

    public function handle(ProcessWebhookEventService $processWebhookEventService): void
    {
        $event = WebhookEvent::query()->find($this->webhookEventId);

        if ($event === null) {
            return;
        }

        $processWebhookEventService->process($event);
    }
}

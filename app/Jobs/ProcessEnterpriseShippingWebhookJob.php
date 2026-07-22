<?php

namespace App\Jobs;

use App\Models\WebhookEvent;
use App\Services\ProcessEnterpriseShippingWebhookService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class ProcessEnterpriseShippingWebhookJob implements ShouldQueue
{
    use Queueable;

    public function __construct(public readonly int $webhookEventId) {}

    public function handle(ProcessEnterpriseShippingWebhookService $service): void
    {
        $event = WebhookEvent::query()->find($this->webhookEventId);
        if ($event !== null) {
            $service->process($event);
        }
    }
}

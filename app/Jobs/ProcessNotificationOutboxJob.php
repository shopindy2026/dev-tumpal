<?php

namespace App\Jobs;

use App\Models\NotificationOutbox;
use App\Services\ProcessNotificationOutboxService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class ProcessNotificationOutboxJob implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public function __construct(
        public readonly int $notificationOutboxId,
    ) {
    }

    public function handle(ProcessNotificationOutboxService $processNotificationOutboxService): void
    {
        $outbox = NotificationOutbox::query()->find($this->notificationOutboxId);

        if (! $outbox instanceof NotificationOutbox) {
            return;
        }

        $processNotificationOutboxService->process($outbox);
    }
}

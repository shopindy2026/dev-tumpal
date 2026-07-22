<?php

namespace App\Services;

use App\Models\NotificationOutbox;
use App\Support\PhoneNormalizer;

class SendNotificationWhatsAppService
{
    public function __construct(
        private readonly FonnteApiClient $fonnteApiClient,
    ) {
    }

    /**
     * @return array{provider_message_id:string|null, transport:string, local_fake:bool}
     */
    public function send(NotificationOutbox $outbox): array
    {
        $recipient = PhoneNormalizer::normalize((string) $outbox->recipient);

        if ($recipient === '') {
            throw new \RuntimeException('WhatsApp recipient number is invalid.');
        }

        if ($this->isLocalFakeMode() && ! $this->fonnteApiClient->isConfigured()) {
            return [
                'provider_message_id' => 'local-fake-wa-'.$outbox->id,
                'transport' => 'local_fake',
                'local_fake' => true,
            ];
        }

        $data = $this->fonnteApiClient->sendMessage($recipient, (string) $outbox->body);

        return [
            'provider_message_id' => (string) ($data['id'][0] ?? $data['requestid'] ?? ''),
            'transport' => 'fonnte',
            'local_fake' => false,
        ];
    }

    private function isLocalFakeMode(): bool
    {
        return app()->environment(['local', 'testing', 'development'])
            && (bool) config('services.fonnte.local_fake', false);
    }
}

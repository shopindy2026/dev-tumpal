<?php

namespace App\Services;

use App\Models\NotificationTemplate;

class ValidateNotificationTemplateService
{
    public function __construct(
        private readonly NotificationEventCatalog $notificationEventCatalog,
    ) {
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array<string, string>
     */
    public function validateForApply(string $eventKey, string $channel, array $input): array
    {
        $errors = [];
        $subject = trim((string) ($input['subject'] ?? ''));
        $body = trim((string) ($input['body'] ?? ''));

        if ($channel === NotificationTemplate::CHANNEL_EMAIL && $subject === '') {
            $errors['subject'] = 'Email subject is required before you can apply this template.';
        }

        if ($body === '') {
            $errors['body'] = 'Body is required before you can apply this template.';
        }

        $requiredVariables = $this->notificationEventCatalog->requiredVariablesFor($eventKey);
        $combined = trim($subject.' '.$body);
        $missing = [];

        foreach ($requiredVariables as $variable) {
            if (! str_contains($combined, '{{'.$variable.'}}') && ! str_contains($combined, '{{ '.$variable.' }}')) {
                $missing[] = '{{'.$variable.'}}';
            }
        }

        if ($missing !== []) {
            $errors['required_variables'] = 'Missing required variables: '.implode(', ', $missing);
        }

        return $errors;
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array{state:string,message:string}
     */
    public function validationStatus(string $eventKey, string $channel, array $input): array
    {
        $errors = $this->validateForApply($eventKey, $channel, $input);

        if (isset($errors['subject'])) {
            return ['state' => 'warning', 'message' => 'Missing email subject'];
        }

        if (isset($errors['body'])) {
            return ['state' => 'warning', 'message' => 'Body is empty'];
        }

        if (isset($errors['required_variables'])) {
            return ['state' => 'danger', 'message' => 'Missing required variables'];
        }

        return ['state' => 'success', 'message' => 'Ready to apply'];
    }
}

<?php

namespace App\Pipeline\Handlers;

use App\Pipeline\Handler;
use App\Pipeline\HandlerResult;
use App\Pipeline\WebhookContext;
use Illuminate\Support\Facades\Log;

/**
 * Validate the payload structure based on the source type.
 * Invalid payloads return QUIT with a logged reason.
 */
class ValidationHandler extends Handler
{
    public function handle(WebhookContext $context): HandlerResult
    {
        $payload = $context->payload;

        // Must have event_type
        if (empty($payload['event_type'])) {
            $context->quitReason = 'Missing event_type in payload';
            Log::warning('ValidationHandler: Missing event_type', [
                'project_id' => $context->projectId,
            ]);
            return HandlerResult::QUIT;
        }

        // Must have source
        if (empty($payload['source'])) {
            $context->quitReason = 'Missing source in payload';
            Log::warning('ValidationHandler: Missing source', [
                'project_id' => $context->projectId,
            ]);
            return HandlerResult::QUIT;
        }

        // Must have payload data
        if (empty($payload['payload']) || !is_array($payload['payload'])) {
            $context->quitReason = 'Missing or invalid payload data';
            Log::warning('ValidationHandler: Missing payload data', [
                'project_id' => $context->projectId,
            ]);
            return HandlerResult::QUIT;
        }

        // Source-specific validation
        $source = $payload['source'];
        $valid = match ($source) {
            'github' => $this->validateGithubPayload($payload),
            'stripe' => $this->validateStripePayload($payload),
            'monitoring' => $this->validateMonitoringPayload($payload),
            default => true, // Custom sources pass basic validation
        };

        if (!$valid) {
            $context->quitReason = "Invalid payload structure for source: {$source}";
            Log::warning('ValidationHandler: Invalid payload structure', [
                'project_id' => $context->projectId,
                'source' => $source,
            ]);
            return HandlerResult::QUIT;
        }

        return HandlerResult::CONTINUE;
    }

    protected function validateGithubPayload(array $payload): bool
    {
        return isset($payload['payload']['repository']) || isset($payload['payload']['sender']);
    }

    protected function validateStripePayload(array $payload): bool
    {
        return isset($payload['payload']['id']);
    }

    protected function validateMonitoringPayload(array $payload): bool
    {
        return isset($payload['payload']['alert_id']) || isset($payload['payload']['service']);
    }
}

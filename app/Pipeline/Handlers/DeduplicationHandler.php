<?php

namespace App\Pipeline\Handlers;

use App\Pipeline\Handler;
use App\Pipeline\HandlerResult;
use App\Pipeline\WebhookContext;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

/**
 * Cache-based duplicate check using an event hash.
 * If the event is a duplicate within a 5-minute window, return QUIT.
 */
class DeduplicationHandler extends Handler
{
    public function handle(WebhookContext $context): HandlerResult
    {
        $hash = $this->generateEventHash($context);
        $cacheKey = "webhook-dedup::{$hash}";

        if (Cache::has($cacheKey)) {
            $context->quitReason = 'Duplicate event detected (hash: ' . $hash . ')';
            Log::info('DeduplicationHandler: Duplicate event', [
                'project_id' => $context->projectId,
                'hash' => $hash,
            ]);
            return HandlerResult::QUIT;
        }

        // Store the hash for 5 minutes
        Cache::put($cacheKey, true, now()->addMinutes(5));

        return HandlerResult::CONTINUE;
    }

    /**
     * Generate a unique hash for the event payload.
     */
    protected function generateEventHash(WebhookContext $context): string
    {
        $hashData = [
            'project_id' => $context->projectId,
            'source_id' => $context->webhookSourceId,
            'event_type' => $context->payload['event_type'] ?? '',
            'payload' => json_encode($context->payload['payload'] ?? []),
        ];

        return md5(implode('|', $hashData));
    }
}

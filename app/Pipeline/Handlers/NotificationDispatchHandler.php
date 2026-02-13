<?php

namespace App\Pipeline\Handlers;

use App\Jobs\SendNotification;
use App\Models\Notification;
use App\Pipeline\Handler;
use App\Pipeline\HandlerResult;
use App\Pipeline\WebhookContext;
use Illuminate\Support\Facades\Log;

/**
 * Create a Notification record for each matched rule and dispatch
 * a SendNotification job for async delivery.
 */
class NotificationDispatchHandler extends Handler
{
    public function handle(WebhookContext $context): HandlerResult
    {
        if (!$context->subscriber || !$context->matchedRules || $context->matchedRules->isEmpty()) {
            $context->quitReason = 'Missing subscriber or matched rules for notification dispatch';
            return HandlerResult::QUIT;
        }

        foreach ($context->matchedRules as $rule) {
            $subject = sprintf(
                '[%s] %s: %s',
                strtoupper($rule->priority),
                $rule->name,
                $context->payload['event_type'] ?? 'Unknown Event'
            );

            $notification = Notification::create([
                'project_id' => $context->projectId,
                'subscriber_id' => $context->subscriber->id,
                'alert_rule_id' => $rule->id,
                'channel' => 'email',
                'subject' => $subject,
                'body' => json_encode($context->payload['payload'] ?? []),
                'payload' => [
                    'source' => $context->payload['source'] ?? 'unknown',
                    'event_type' => $context->payload['event_type'] ?? 'unknown',
                    'priority' => $rule->priority,
                    'action' => $rule->action,
                ],
                'status' => 'pending',
            ]);

            // Dispatch async send job
            SendNotification::dispatch($notification);

            Log::info('NotificationDispatchHandler: Notification created and dispatched', [
                'notification_id' => $notification->id,
                'subscriber_id' => $context->subscriber->id,
                'rule_id' => $rule->id,
                'rule_name' => $rule->name,
            ]);
        }

        return HandlerResult::CONTINUE;
    }
}

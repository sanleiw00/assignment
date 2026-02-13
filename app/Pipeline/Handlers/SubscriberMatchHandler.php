<?php

namespace App\Pipeline\Handlers;

use AlertMetrics\SubscriberResolver;
use App\Pipeline\Handler;
use App\Pipeline\HandlerResult;
use App\Pipeline\WebhookContext;
use Illuminate\Support\Facades\Log;

/**
 * Find or create a subscriber from the event payload.
 * Delegates to the legacy SubscriberResolver from the AlertMetrics package.
 */
class SubscriberMatchHandler extends Handler
{
    public function __construct(
        protected SubscriberResolver $resolver
    ) {}

    public function handle(WebhookContext $context): HandlerResult
    {
        $subscriber = $this->resolver->resolve(
            $context->projectId,
            $context->payload
        );

        if (!$subscriber) {
            $context->quitReason = 'Could not resolve subscriber from payload';
            Log::warning('SubscriberMatchHandler: Subscriber resolution failed', [
                'project_id' => $context->projectId,
            ]);
            return HandlerResult::QUIT;
        }

        $context->subscriber = $subscriber;

        Log::info('SubscriberMatchHandler: Subscriber resolved', [
            'project_id' => $context->projectId,
            'subscriber_id' => $subscriber->id,
            'email' => $subscriber->email,
        ]);

        return HandlerResult::CONTINUE;
    }
}

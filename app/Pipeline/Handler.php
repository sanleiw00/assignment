<?php

namespace App\Pipeline;

/**
 * Abstract base handler for the alert processing pipeline.
 *
 * Each handler processes the webhook context and returns one of:
 * - CONTINUE: pass to the next handler
 * - QUIT: stop processing entirely
 * - SKIP_TO_DISPATCH: skip remaining handlers, go to notification dispatch
 */
abstract class Handler
{
    /**
     * Process the webhook context.
     *
     * @param  WebhookContext  $context
     * @return HandlerResult
     */
    abstract public function handle(WebhookContext $context): HandlerResult;

    /**
     * Get the handler name for logging purposes.
     */
    public function name(): string
    {
        return class_basename(static::class);
    }
}

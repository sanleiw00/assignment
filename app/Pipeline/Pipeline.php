<?php

namespace App\Pipeline;

use Illuminate\Support\Facades\Log;

/**
 * Pipeline runner that manages the Chain of Responsibility.
 *
 * Runs handlers in sequence. Each handler can:
 * - CONTINUE to the next handler
 * - QUIT to stop processing
 * - SKIP_TO_DISPATCH to jump to the notification dispatch handler
 */
class Pipeline
{
    /** @var Handler[] */
    protected array $handlers = [];

    protected ?Handler $dispatchHandler = null;

    /**
     * Add a handler to the pipeline.
     */
    public function addHandler(Handler $handler): self
    {
        $this->handlers[] = $handler;
        return $this;
    }

    /**
     * Set the dispatch handler (target for SKIP_TO_DISPATCH).
     */
    public function setDispatchHandler(Handler $handler): self
    {
        $this->dispatchHandler = $handler;
        return $this;
    }

    /**
     * Execute the pipeline with the given context.
     */
    public function process(WebhookContext $context): WebhookContext
    {
        Log::info('Pipeline: Starting processing', [
            'project_id' => $context->projectId,
            'event_type' => $context->payload['event_type'] ?? 'unknown',
        ]);

        foreach ($this->handlers as $handler) {
            $handlerName = $handler->name();

            Log::debug("Pipeline: Running handler {$handlerName}");

            $result = $handler->handle($context);

            Log::debug("Pipeline: Handler {$handlerName} returned {$result->value}");

            switch ($result) {
                case HandlerResult::QUIT:
                    Log::info("Pipeline: Stopped at {$handlerName}", [
                        'reason' => $context->quitReason,
                    ]);
                    return $context;

                case HandlerResult::SKIP_TO_DISPATCH:
                    if ($this->dispatchHandler) {
                        Log::info("Pipeline: Skipping to dispatch from {$handlerName}");
                        $this->dispatchHandler->handle($context);
                    }
                    return $context;

                case HandlerResult::CONTINUE:
                    // Continue to next handler
                    break;
            }
        }

        Log::info('Pipeline: All handlers completed successfully');

        return $context;
    }
}

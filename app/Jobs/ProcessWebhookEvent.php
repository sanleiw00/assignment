<?php

namespace App\Jobs;

use AlertMetrics\SubscriberResolver;
use App\Models\Project;
use App\Models\WebhookSource;
use App\Pipeline\Handlers\DeduplicationHandler;
use App\Pipeline\Handlers\NotificationDispatchHandler;
use App\Pipeline\Handlers\RuleEvaluationHandler;
use App\Pipeline\Handlers\SubscriberMatchHandler;
use App\Pipeline\Handlers\ValidationHandler;
use App\Pipeline\Pipeline;
use App\Pipeline\WebhookContext;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

class ProcessWebhookEvent implements ShouldQueue, ShouldBeUnique
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    /**
     * The number of seconds after which the job's unique lock will be released.
     */
    public int $uniqueFor = 300;

    /**
     * The number of times the job may be attempted.
     */
    public int $tries = 3;

    /**
     * The number of seconds to wait before retrying.
     */
    public array $backoff = [10, 30, 60];

    public function __construct(
        protected int $projectId,
        protected int $webhookSourceId,
        protected array $payload,
    ) {}

    /**
     * The unique ID of the job.
     */
    public function uniqueId(): string
    {
        $hash = md5(json_encode([
            $this->projectId,
            $this->webhookSourceId,
            $this->payload,
        ]));

        return "webhook:{$this->projectId}:{$hash}";
    }

    /**
     * Execute the job.
     */
    public function handle(): void
    {
        // Load context data
        $project = Project::find($this->projectId);
        $webhookSource = WebhookSource::find($this->webhookSourceId);

        if (!$project || !$webhookSource) {
            Log::error('ProcessWebhookEvent: Project or WebhookSource not found', [
                'project_id' => $this->projectId,
                'webhook_source_id' => $this->webhookSourceId,
            ]);
            return;
        }

        // Build the context
        $context = new WebhookContext(
            projectId: $this->projectId,
            webhookSourceId: $this->webhookSourceId,
            payload: $this->payload,
        );

        $context->project = $project;
        $context->webhookSource = $webhookSource;

        // Build the notification dispatch handler
        $dispatchHandler = new NotificationDispatchHandler();

        // Build and run the pipeline
        $pipeline = new Pipeline();
        $pipeline
            ->addHandler(new DeduplicationHandler())
            ->addHandler(new ValidationHandler())
            ->addHandler(new SubscriberMatchHandler(app(SubscriberResolver::class)))
            ->addHandler(new RuleEvaluationHandler())
            ->addHandler($dispatchHandler)
            ->setDispatchHandler($dispatchHandler);

        $pipeline->process($context);
    }

    /**
     * Handle a job failure.
     */
    public function failed(\Throwable $exception): void
    {
        Log::error('ProcessWebhookEvent: Job failed', [
            'project_id' => $this->projectId,
            'webhook_source_id' => $this->webhookSourceId,
            'event_type' => $this->payload['event_type'] ?? 'unknown',
            'error' => $exception->getMessage(),
        ]);
    }
}

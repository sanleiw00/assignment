<?php

namespace App\Pipeline;

use App\Models\AlertRule;
use App\Models\Project;
use App\Models\Subscriber;
use App\Models\WebhookSource;
use Illuminate\Support\Collection;

/**
 * Carries data through the pipeline handlers.
 */
class WebhookContext
{
    public ?Project $project = null;
    public ?WebhookSource $webhookSource = null;
    public ?Subscriber $subscriber = null;
    public ?Collection $matchedRules = null;
    public ?string $quitReason = null;

    public function __construct(
        public int $projectId,
        public int $webhookSourceId,
        public array $payload,
    ) {}
}

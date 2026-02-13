<?php

namespace App\Listeners;

use AlertMetrics\MetricsAggregator;
use App\Events\NotificationCreated;

class RecordAlertMetrics
{
    public function __construct(
        protected MetricsAggregator $aggregator
    ) {}

    /**
     * Record the alert in the metrics aggregator.
     */
    public function handle(NotificationCreated $event): void
    {
        $this->aggregator->recordAlert($event->notification->id);
    }
}

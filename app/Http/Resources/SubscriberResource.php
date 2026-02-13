<?php

namespace App\Http\Resources;

use AlertMetrics\EngagementScorer;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class SubscriberResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $scorer = app(EngagementScorer::class);
        $score = $scorer->calculateScore($this->id, 'realtime');

        return [
            'id' => $this->id,
            'project_id' => $this->project_id,
            'email' => $this->email,
            'external_id' => $this->external_id,
            'name' => $this->name,
            'notification_count' => $this->notification_count,
            'last_notified_at' => $this->last_notified_at?->toIso8601String(),
            'metadata' => $this->metadata,
            'engagement_score' => $score,
            'engagement_tier' => $scorer->getTier($score),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}

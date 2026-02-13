<?php

namespace App\Listeners;

use App\Events\NotificationCreated;
use App\Models\Notification;
use Illuminate\Support\Facades\Log;

class CheckEscalation
{
    /**
     * The max notifications per subscriber in the time window before escalation.
     */
    protected int $threshold = 10;

    /**
     * The time window in minutes.
     */
    protected int $windowMinutes = 60;

    /**
     * Check if the subscriber has exceeded the escalation threshold.
     * This MUST run after UpdateSubscriberStats to read the correct count.
     */
    public function handle(NotificationCreated $event): void
    {
        $notification = $event->notification;
        $subscriber = $notification->subscriber->fresh();

        if (!$subscriber) {
            return;
        }

        // Count recent notifications in the time window
        $recentCount = Notification::where('subscriber_id', $subscriber->id)
            ->where('created_at', '>=', now()->subMinutes($this->windowMinutes))
            ->count();

        if ($recentCount > $this->threshold) {
            $notification->update(['status' => 'escalated']);

            Log::warning('CheckEscalation: Notification escalated', [
                'notification_id' => $notification->id,
                'subscriber_id' => $subscriber->id,
                'recent_count' => $recentCount,
                'threshold' => $this->threshold,
                'window_minutes' => $this->windowMinutes,
            ]);
        }
    }
}

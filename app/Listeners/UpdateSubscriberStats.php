<?php

namespace App\Listeners;

use App\Events\NotificationCreated;
use Illuminate\Support\Facades\Log;

class UpdateSubscriberStats
{
    /**
     * Update the subscriber's notification count and last notified timestamp.
     * This must run BEFORE CheckEscalation because escalation reads the updated count.
     */
    public function handle(NotificationCreated $event): void
    {
        $notification = $event->notification;
        $subscriber = $notification->subscriber;

        if (!$subscriber) {
            Log::warning('UpdateSubscriberStats: Subscriber not found', [
                'notification_id' => $notification->id,
            ]);
            return;
        }

        $subscriber->increment('notification_count', 1, ['last_notified_at' => now()]);

        Log::info('UpdateSubscriberStats: Stats updated', [
            'subscriber_id' => $subscriber->id,
            'notification_count' => $subscriber->fresh()->notification_count,
        ]);
    }
}

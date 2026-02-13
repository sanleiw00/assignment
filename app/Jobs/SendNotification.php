<?php

namespace App\Jobs;

use App\Models\Notification;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

class SendNotification implements ShouldQueue, ShouldBeUnique
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    /**
     * The number of seconds after which the job's unique lock will be released.
     */
    public int $uniqueFor = 60;

    /**
     * The number of times the job may be attempted.
     */
    public int $tries = 3;

    /**
     * The number of seconds to wait before retrying.
     */
    public array $backoff = [10, 30, 60];

    public function __construct(
        protected Notification $notification
    ) {}

    /**
     * The unique ID of the job.
     */
    public function uniqueId(): string
    {
        return 'notification:' . $this->notification->id;
    }

    /**
     * Execute the job.
     */
    public function handle(): void
    {
        $notification = $this->notification->fresh();

        if (!$notification || $notification->status === 'sent') {
            return;
        }

        $subscriber = $notification->subscriber;

        if (!$subscriber) {
            Log::warning('SendNotification: Subscriber not found', [
                'notification_id' => $notification->id,
            ]);
            $notification->update(['status' => 'failed']);
            return;
        }

        try {
            if ($notification->channel === 'email') {
                $this->sendEmail($notification, $subscriber);
            } else {
                $this->sendWebhook($notification, $subscriber);
            }

            // Only update to sent if not already escalated
            if ($notification->fresh()->status !== 'escalated') {
                $notification->update([
                    'status' => 'sent',
                    'sent_at' => now(),
                ]);
            } else {
                // Still set sent_at even if escalated
                $notification->update(['sent_at' => now()]);
            }

            Log::info('SendNotification: Notification delivered', [
                'notification_id' => $notification->id,
                'channel' => $notification->channel,
                'subscriber_email' => $subscriber->email,
            ]);
        } catch (\Throwable $e) {
            Log::error('SendNotification: Delivery failed', [
                'notification_id' => $notification->id,
                'error' => $e->getMessage(),
            ]);

            throw $e; // Re-throw to trigger retry
        }
    }

    /**
     * Send notification via email.
     */
    protected function sendEmail(Notification $notification, $subscriber): void
    {
        // In production, use a proper Mailable class.
        // For this assignment, we simulate the email send.
        Log::info('SendNotification: Sending email', [
            'to' => $subscriber->email,
            'subject' => $notification->subject,
        ]);

        // Simulate email delivery (would use Mail::send() in production)
        // Mail::raw($notification->body, function ($message) use ($notification, $subscriber) {
        //     $message->to($subscriber->email)->subject($notification->subject);
        // });
    }

    /**
     * Send notification via webhook.
     */
    protected function sendWebhook(Notification $notification, $subscriber): void
    {
        Log::info('SendNotification: Sending webhook', [
            'subscriber_id' => $subscriber->id,
            'subject' => $notification->subject,
        ]);

        // In production, would make an HTTP POST to subscriber's webhook URL
    }

    /**
     * Handle a job failure.
     */
    public function failed(\Throwable $exception): void
    {
        Log::error('SendNotification: Job failed permanently', [
            'notification_id' => $this->notification->id,
            'error' => $exception->getMessage(),
        ]);

        $this->notification->update(['status' => 'failed']);
    }
}

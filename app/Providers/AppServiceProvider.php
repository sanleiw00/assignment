<?php

namespace App\Providers;

use App\Events\NotificationCreated;
use App\Listeners\CheckEscalation;
use App\Listeners\RecordAlertMetrics;
use App\Listeners\UpdateSubscriberStats;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Use the booted callback to ensure we run AFTER all service
        // providers (including auto-discovery) have finished.
        // This guarantees we can clear auto-discovered listeners and
        // re-register in the correct order.
        // Ordering matters: stats update MUST run before escalation check
        // because the escalation logic reads the updated notification count.
        $this->app->booted(function () {
            Event::forget(NotificationCreated::class);
            Event::listen(NotificationCreated::class, UpdateSubscriberStats::class);
            Event::listen(NotificationCreated::class, CheckEscalation::class);
            Event::listen(NotificationCreated::class, RecordAlertMetrics::class);
        });
    }
}

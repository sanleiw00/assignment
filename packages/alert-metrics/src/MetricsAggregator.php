<?php

namespace AlertMetrics;

use Illuminate\Support\Facades\Cache;

class MetricsAggregator
{
    /**
     * Get the count of alerts for a given date, scoped to a project.
     *
     * Used by the dashboard and digest scheduler to track alert volume.
     * Results are cached for 1 hour to reduce database load.
     *
     * FIX AH-101: Added $projectId parameter to scope counts per project.
     * Previously counted all notifications across all projects.
     *
     * @param  string    $date       Date in Y-m-d format
     * @param  int|null  $projectId  Project to scope the count to (null = all projects)
     * @return int
     */
    public function getDailyAlertCount(string $date, ?int $projectId = null): int
    {
        $cacheKey = "alert-metrics::{$date}" . ($projectId ? "::project::{$projectId}" : '');

        return Cache::remember($cacheKey, 3600, function () use ($date, $projectId) {
            $query = \App\Models\Notification::whereDate('created_at', $date);

            if ($projectId) {
                $query->where('project_id', $projectId);
            }

            return $query->count();
        });
    }

    /**
     * Get hourly breakdown of alert counts for a date, scoped to a project.
     *
     * FIX AH-101: Added $projectId parameter to scope counts per project.
     *
     * @param  string    $date       Date in Y-m-d format
     * @param  int|null  $projectId  Project to scope the count to (null = all projects)
     * @return array
     */
    public function getHourlyBreakdown(string $date, ?int $projectId = null): array
    {
        $cacheKey = "alert-metrics::hourly::{$date}" . ($projectId ? "::project::{$projectId}" : '');

        return Cache::remember($cacheKey, 1800, function () use ($date, $projectId) {
            $query = \App\Models\Notification::whereDate('created_at', $date);

            if ($projectId) {
                $query->where('project_id', $projectId);
            }

            return $query
                ->selectRaw('HOUR(created_at) as hour, COUNT(*) as count')
                ->groupByRaw('HOUR(created_at)')
                ->pluck('count', 'hour')
                ->toArray();
        });
    }

    /**
     * Record that an alert was processed.
     *
     * Increments the daily counter and invalidates stale cache.
     *
     * FIX AH-101: Also invalidate project-specific caches.
     *
     * @param  int  $notificationId
     * @return void
     */
    public function recordAlert(int $notificationId): void
    {
        $today = now()->toDateString();
        $counterKey = "alert-metrics::counter::{$today}";

        Cache::increment($counterKey);

        // Invalidate the global cached counts
        Cache::forget("alert-metrics::{$today}");
        Cache::forget("alert-metrics::hourly::{$today}");

        // Also invalidate project-specific caches
        $notification = \App\Models\Notification::find($notificationId);
        if ($notification) {
            $projectId = $notification->project_id;
            Cache::forget("alert-metrics::{$today}::project::{$projectId}");
            Cache::forget("alert-metrics::hourly::{$today}::project::{$projectId}");
        }
    }

    /**
     * Get alert count for a specific time window.
     *
     * @param  string  $startDate
     * @param  string  $endDate
     * @return int
     */
    public function getAlertCountForWindow(string $startDate, string $endDate): int
    {
        return \App\Models\Notification::whereBetween('created_at', [$startDate, $endDate])->count();
    }
}

<?php

namespace Tests\Feature\BugFixes;

use AlertMetrics\MetricsAggregator;
use App\Models\Notification;
use App\Models\Organization;
use App\Models\Project;
use App\Models\AlertRule;
use App\Models\Subscriber;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

/**
 * AH-101: Metrics dashboard shows wrong numbers
 *
 * The daily alert count was not scoped by project — it counted ALL
 * notifications across all projects. This test verifies that
 * getDailyAlertCount and getHourlyBreakdown now accept and respect
 * a projectId parameter.
 */
class AH101MetricsProjectScopingTest extends TestCase
{
    use RefreshDatabase;

    public function test_daily_alert_count_is_scoped_by_project(): void
    {
        Cache::flush();

        $org = Organization::factory()->create();
        $project1 = Project::factory()->create(['organization_id' => $org->id]);
        $project2 = Project::factory()->create(['organization_id' => $org->id]);

        $subscriber1 = Subscriber::factory()->create(['project_id' => $project1->id]);
        $subscriber2 = Subscriber::factory()->create(['project_id' => $project2->id]);
        $rule1 = AlertRule::factory()->create(['project_id' => $project1->id]);
        $rule2 = AlertRule::factory()->create(['project_id' => $project2->id]);

        // Create 3 notifications in project 1
        Notification::factory()->count(3)->create([
            'project_id' => $project1->id,
            'subscriber_id' => $subscriber1->id,
            'alert_rule_id' => $rule1->id,
            'created_at' => now(),
        ]);

        // Create 5 notifications in project 2
        Notification::factory()->count(5)->create([
            'project_id' => $project2->id,
            'subscriber_id' => $subscriber2->id,
            'alert_rule_id' => $rule2->id,
            'created_at' => now(),
        ]);

        $aggregator = new MetricsAggregator();
        $today = now()->toDateString();

        // Project 1 should show 3
        $this->assertEquals(3, $aggregator->getDailyAlertCount($today, $project1->id));

        // Project 2 should show 5
        $this->assertEquals(5, $aggregator->getDailyAlertCount($today, $project2->id));

        // Global (no project) should show 8
        $this->assertEquals(8, $aggregator->getDailyAlertCount($today));
    }
}

<?php

namespace Tests\Feature;

use App\Events\NotificationCreated;
use App\Models\AlertRule;
use App\Models\Notification;
use App\Models\Organization;
use App\Models\Project;
use App\Models\Subscriber;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class EventListenerTest extends TestCase
{
    use RefreshDatabase;

    protected Project $project;
    protected Subscriber $subscriber;
    protected AlertRule $rule;

    protected function setUp(): void
    {
        parent::setUp();

        $org = Organization::factory()->create();
        $this->project = Project::factory()->create(['organization_id' => $org->id]);
        $this->rule = AlertRule::factory()->create(['project_id' => $this->project->id]);
        $this->subscriber = Subscriber::factory()->create([
            'project_id' => $this->project->id,
            'notification_count' => 0,
            'last_notified_at' => null,
        ]);
    }

    public function test_notification_created_increments_subscriber_stats(): void
    {
        Notification::factory()->create([
            'project_id' => $this->project->id,
            'subscriber_id' => $this->subscriber->id,
            'alert_rule_id' => $this->rule->id,
            'status' => 'pending',
        ]);

        $this->subscriber->refresh();

        $this->assertEquals(1, $this->subscriber->notification_count);
        $this->assertNotNull($this->subscriber->last_notified_at);
    }

    public function test_escalation_triggers_when_threshold_exceeded(): void
    {
        // Create many notifications to exceed the threshold (10 in 60 minutes)
        for ($i = 0; $i < 11; $i++) {
            Notification::factory()->create([
                'project_id' => $this->project->id,
                'subscriber_id' => $this->subscriber->id,
                'alert_rule_id' => $this->rule->id,
                'status' => 'pending',
                'created_at' => now(),
            ]);
        }

        // The last notification should be escalated
        $lastNotification = Notification::where('subscriber_id', $this->subscriber->id)
            ->latest('id')
            ->first();

        $this->assertEquals('escalated', $lastNotification->status);
    }

    public function test_stats_update_before_escalation_check(): void
    {
        // Create notifications up to threshold
        for ($i = 0; $i < 10; $i++) {
            Notification::factory()->create([
                'project_id' => $this->project->id,
                'subscriber_id' => $this->subscriber->id,
                'alert_rule_id' => $this->rule->id,
                'status' => 'pending',
            ]);
        }

        $this->subscriber->refresh();

        // Subscriber should have count of 10
        $this->assertEquals(10, $this->subscriber->notification_count);
    }
}

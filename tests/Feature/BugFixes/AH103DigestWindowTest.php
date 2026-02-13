<?php

namespace Tests\Feature\BugFixes;

use AlertMetrics\Events\DigestScheduled;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Tests\TestCase;

/**
 * AH-103: Alert digests are never scheduled with a delivery window
 *
 * The event listeners in MetricsServiceProvider were in wrong order.
 * CalculateDigestWindow ran before GenerateDigestId, so the referenceId
 * was always null, causing the window calculation to be skipped.
 */
class AH103DigestWindowTest extends TestCase
{
    use RefreshDatabase;

    public function test_digest_scheduled_event_gets_all_properties_set(): void
    {
        $event = new DigestScheduled(
            subscriberId: 1,
            projectId: 1,
            date: now()->toDateString(),
            alertIds: [1, 2, 3, 4, 5, 6], // 6 alerts → should be within_1h
            digestType: 'daily',
        );

        // Fire the event - listeners should set all properties
        event($event);

        // referenceId should be set by GenerateDigestId
        $this->assertNotNull($event->referenceId, 'referenceId should be set by GenerateDigestId');
        $this->assertStringStartsWith('DIG-', $event->referenceId);

        // scheduledWindow should be set by CalculateDigestWindow
        $this->assertNotNull($event->scheduledWindow, 'scheduledWindow should be set by CalculateDigestWindow');
        $this->assertEquals('within_1h', $event->scheduledWindow);

        // priority should be set by AssignDigestPriority
        $this->assertNotNull($event->priority, 'priority should be set by AssignDigestPriority');
        $this->assertEquals('medium', $event->priority); // 6 alerts > 3 = medium
    }

    public function test_high_volume_digest_gets_immediate_window(): void
    {
        $event = new DigestScheduled(
            subscriberId: 1,
            projectId: 1,
            date: now()->toDateString(),
            alertIds: range(1, 25), // 25 alerts → should be immediate
            digestType: 'daily',
        );

        event($event);

        $this->assertEquals('immediate', $event->scheduledWindow);
        $this->assertEquals('critical', $event->priority); // immediate window = critical
    }

    public function test_low_volume_digest_gets_next_batch_window(): void
    {
        $event = new DigestScheduled(
            subscriberId: 1,
            projectId: 1,
            date: now()->toDateString(),
            alertIds: [1, 2], // 2 alerts → should be next_batch
            digestType: 'daily',
        );

        event($event);

        $this->assertEquals('next_batch', $event->scheduledWindow);
        $this->assertEquals('low', $event->priority); // 2 alerts <= 3 = low
    }
}

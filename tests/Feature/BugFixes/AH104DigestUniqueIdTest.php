<?php

namespace Tests\Feature\BugFixes;

use AlertMetrics\ProcessAlertDigest;
use Tests\TestCase;

/**
 * AH-104: During incidents, only the first alert digest is processed per subscriber
 *
 * The ProcessAlertDigest job uniqueId was subscriber:date, causing all
 * digest jobs for the same subscriber on the same day to be treated as
 * duplicates within the 10-second uniqueFor window.
 */
class AH104DigestUniqueIdTest extends TestCase
{
    public function test_different_alert_ids_produce_different_unique_ids(): void
    {
        $job1 = new ProcessAlertDigest(
            subscriberId: 1,
            date: '2024-01-15',
            alertIds: [1, 2, 3],
            digestType: 'daily',
        );

        $job2 = new ProcessAlertDigest(
            subscriberId: 1,
            date: '2024-01-15',
            alertIds: [4, 5, 6],
            digestType: 'daily',
        );

        $job3 = new ProcessAlertDigest(
            subscriberId: 1,
            date: '2024-01-15',
            alertIds: [7, 8, 9],
            digestType: 'daily',
        );

        // All three should have DIFFERENT unique IDs
        $this->assertNotEquals($job1->uniqueId(), $job2->uniqueId());
        $this->assertNotEquals($job2->uniqueId(), $job3->uniqueId());
        $this->assertNotEquals($job1->uniqueId(), $job3->uniqueId());
    }

    public function test_same_alert_ids_produce_same_unique_id(): void
    {
        $job1 = new ProcessAlertDigest(
            subscriberId: 1,
            date: '2024-01-15',
            alertIds: [1, 2, 3],
        );

        $job2 = new ProcessAlertDigest(
            subscriberId: 1,
            date: '2024-01-15',
            alertIds: [1, 2, 3],
        );

        // Identical alert IDs should produce the same unique ID (true deduplication)
        $this->assertEquals($job1->uniqueId(), $job2->uniqueId());
    }
}

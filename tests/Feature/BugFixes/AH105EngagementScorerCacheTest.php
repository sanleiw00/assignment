<?php

namespace Tests\Feature\BugFixes;

use AlertMetrics\EngagementScorer;
use App\Models\Notification;
use App\Models\Organization;
use App\Models\Project;
use App\Models\AlertRule;
use App\Models\Subscriber;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

/**
 * AH-105: Subscriber engagement scores are inconsistent between API and digest
 *
 * The cache key used by EngagementScorer didn't include the context,
 * so "realtime" and "digest" scores shared the same cache entry.
 * Whichever ran last would overwrite the other's cached value.
 */
class AH105EngagementScorerCacheTest extends TestCase
{
    use RefreshDatabase;

    public function test_realtime_and_digest_scores_are_cached_separately(): void
    {
        Cache::flush();

        $org = Organization::factory()->create();
        $project = Project::factory()->create(['organization_id' => $org->id]);
        $rule = AlertRule::factory()->create(['project_id' => $project->id]);

        $subscriber = Subscriber::factory()->create([
            'project_id' => $project->id,
            'notification_count' => 20,
            'last_notified_at' => now(),
        ]);

        // Create some notifications for the subscriber
        Notification::factory()->count(10)->create([
            'project_id' => $project->id,
            'subscriber_id' => $subscriber->id,
            'alert_rule_id' => $rule->id,
            'created_at' => now()->subDays(1),
        ]);

        $scorer = new EngagementScorer();

        // Calculate realtime score
        $realtimeScore = $scorer->calculateScore($subscriber->id, 'realtime');

        // Calculate digest score
        $digestScore = $scorer->calculateScore($subscriber->id, 'digest');

        // They should be cached independently
        $cachedRealtime = Cache::get("engagement::{$subscriber->id}::realtime");
        $cachedDigest = Cache::get("engagement::{$subscriber->id}::digest");

        $this->assertNotNull($cachedRealtime, 'Realtime score should be cached');
        $this->assertNotNull($cachedDigest, 'Digest score should be cached');
        $this->assertEquals($realtimeScore, (float) $cachedRealtime);
        $this->assertEquals($digestScore, (float) $cachedDigest);

        // Now re-fetch - the realtime score should NOT have been overwritten by digest
        $realtimeAgain = $scorer->calculateScore($subscriber->id, 'realtime');
        $this->assertEquals($realtimeScore, $realtimeAgain, 'Realtime score should not be overwritten by digest');
    }

    public function test_old_cache_key_without_context_is_not_used(): void
    {
        Cache::flush();

        $org = Organization::factory()->create();
        $project = Project::factory()->create(['organization_id' => $org->id]);
        $subscriber = Subscriber::factory()->create([
            'project_id' => $project->id,
            'notification_count' => 5,
        ]);

        $scorer = new EngagementScorer();
        $scorer->calculateScore($subscriber->id, 'realtime');

        // The old (buggy) cache key should NOT exist
        $this->assertNull(Cache::get("engagement::{$subscriber->id}"));

        // The new context-aware cache key SHOULD exist
        $this->assertNotNull(Cache::get("engagement::{$subscriber->id}::realtime"));
    }
}

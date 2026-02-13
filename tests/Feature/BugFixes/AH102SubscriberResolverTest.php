<?php

namespace Tests\Feature\BugFixes;

use AlertMetrics\SubscriberResolver;
use App\Models\Organization;
use App\Models\Project;
use App\Models\Subscriber;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

/**
 * AH-102: Webhooks from monitoring tools create duplicate subscribers or fail silently
 *
 * The SubscriberResolver only matched on email, ignoring external_id.
 * Monitoring webhooks without email addresses either created duplicates
 * or failed due to a shared lock key.
 */
class AH102SubscriberResolverTest extends TestCase
{
    use RefreshDatabase;

    protected Project $project;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();

        $org = Organization::factory()->create();
        $this->project = Project::factory()->create([
            'organization_id' => $org->id,
        ]);
    }

    public function test_resolves_subscriber_by_external_id_when_no_email(): void
    {
        // Existing subscriber with external_id only
        $existing = Subscriber::factory()->create([
            'project_id' => $this->project->id,
            'email' => null,
            'external_id' => 'ops-team',
            'name' => 'Ops Team',
        ]);

        $resolver = new SubscriberResolver();
        $payload = [
            'event_type' => 'alert.triggered',
            'source' => 'monitoring',
            'payload' => [
                'contact' => [
                    'external_id' => 'ops-team',
                ],
            ],
        ];

        $result = $resolver->resolve($this->project->id, $payload);

        $this->assertNotNull($result);
        $this->assertEquals($existing->id, $result->id);
    }

    public function test_creates_subscriber_with_external_id_only(): void
    {
        $resolver = new SubscriberResolver();
        $payload = [
            'event_type' => 'alert.triggered',
            'source' => 'monitoring',
            'payload' => [
                'contact' => [
                    'external_id' => 'new-team',
                ],
            ],
        ];

        $result = $resolver->resolve($this->project->id, $payload);

        $this->assertNotNull($result);
        $this->assertEquals('new-team', $result->external_id);
        $this->assertNull($result->email);
    }

    public function test_does_not_create_duplicate_subscriber_for_same_external_id(): void
    {
        $resolver = new SubscriberResolver();
        $payload = [
            'event_type' => 'alert.triggered',
            'source' => 'monitoring',
            'payload' => [
                'contact' => [
                    'external_id' => 'dedup-team',
                ],
            ],
        ];

        $sub1 = $resolver->resolve($this->project->id, $payload);
        Cache::flush(); // Flush cache to ensure lock is released
        $sub2 = $resolver->resolve($this->project->id, $payload);

        $this->assertEquals($sub1->id, $sub2->id);
        $this->assertEquals(1, Subscriber::where('external_id', 'dedup-team')->count());
    }

    public function test_resolves_subscriber_by_email(): void
    {
        $existing = Subscriber::factory()->create([
            'project_id' => $this->project->id,
            'email' => 'jane@example.com',
        ]);

        $resolver = new SubscriberResolver();
        $payload = [
            'event_type' => 'push',
            'source' => 'github',
            'payload' => [
                'sender' => [
                    'email' => 'jane@example.com',
                    'login' => 'janedev',
                ],
            ],
        ];

        $result = $resolver->resolve($this->project->id, $payload);

        $this->assertNotNull($result);
        $this->assertEquals($existing->id, $result->id);
    }

    public function test_returns_null_with_no_identifiers(): void
    {
        $resolver = new SubscriberResolver();
        $payload = [
            'event_type' => 'push',
            'source' => 'github',
            'payload' => [
                'data' => 'no contact info',
            ],
        ];

        $result = $resolver->resolve($this->project->id, $payload);

        $this->assertNull($result);
    }
}

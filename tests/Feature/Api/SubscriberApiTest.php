<?php

namespace Tests\Feature\Api;

use App\Models\Organization;
use App\Models\Project;
use App\Models\Subscriber;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SubscriberApiTest extends TestCase
{
    use RefreshDatabase;

    protected Organization $org;
    protected Project $project;
    protected string $token;

    protected function setUp(): void
    {
        parent::setUp();

        $this->org = Organization::factory()->create([
            'api_token' => 'test-token-sub',
        ]);
        $this->token = 'test-token-sub';
        $this->project = Project::factory()->create([
            'organization_id' => $this->org->id,
        ]);
    }

    public function test_list_subscribers_paginated(): void
    {
        Subscriber::factory()->count(20)->create([
            'project_id' => $this->project->id,
        ]);

        $response = $this->getJson("/api/projects/{$this->project->id}/subscribers?per_page=10", [
            'Authorization' => "Bearer {$this->token}",
        ]);

        $response->assertStatus(200);
        $response->assertJsonCount(10, 'data');
        $response->assertJsonStructure([
            'data',
            'links',
            'meta',
        ]);
    }

    public function test_create_subscriber(): void
    {
        $response = $this->postJson("/api/projects/{$this->project->id}/subscribers", [
            'email' => 'test@example.com',
            'name' => 'Test Subscriber',
        ], [
            'Authorization' => "Bearer {$this->token}",
        ]);

        $response->assertStatus(201);
        $response->assertJsonPath('data.email', 'test@example.com');
    }

    public function test_create_subscriber_requires_email_or_external_id(): void
    {
        $response = $this->postJson("/api/projects/{$this->project->id}/subscribers", [
            'name' => 'Test',
        ], [
            'Authorization' => "Bearer {$this->token}",
        ]);

        $response->assertStatus(422);
    }

    public function test_cannot_list_subscribers_from_other_org(): void
    {
        $otherOrg = Organization::factory()->create();
        $otherProject = Project::factory()->create([
            'organization_id' => $otherOrg->id,
        ]);

        $response = $this->getJson("/api/projects/{$otherProject->id}/subscribers", [
            'Authorization' => "Bearer {$this->token}",
        ]);

        $response->assertStatus(404);
    }
}

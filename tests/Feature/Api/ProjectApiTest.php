<?php

namespace Tests\Feature\Api;

use App\Models\AlertRule;
use App\Models\Organization;
use App\Models\Project;
use App\Models\Subscriber;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProjectApiTest extends TestCase
{
    use RefreshDatabase;

    protected Organization $org;
    protected string $token;

    protected function setUp(): void
    {
        parent::setUp();

        $this->org = Organization::factory()->create([
            'api_token' => 'test-api-token-123',
        ]);
        $this->token = 'test-api-token-123';
    }

    public function test_list_projects_requires_auth(): void
    {
        $response = $this->getJson('/api/projects');
        $response->assertStatus(401);
    }

    public function test_list_projects_with_valid_token(): void
    {
        Project::factory()->count(3)->create([
            'organization_id' => $this->org->id,
        ]);

        // Also create projects for another org (should not appear)
        $otherOrg = Organization::factory()->create();
        Project::factory()->count(2)->create([
            'organization_id' => $otherOrg->id,
        ]);

        $response = $this->getJson('/api/projects', [
            'Authorization' => "Bearer {$this->token}",
        ]);

        $response->assertStatus(200);
        $response->assertJsonCount(3, 'data');
    }

    public function test_create_project(): void
    {
        $response = $this->postJson('/api/projects', [
            'name' => 'My New Project',
            'description' => 'A test project',
        ], [
            'Authorization' => "Bearer {$this->token}",
        ]);

        $response->assertStatus(201);
        $response->assertJsonPath('data.name', 'My New Project');
        $this->assertDatabaseHas('projects', [
            'organization_id' => $this->org->id,
            'name' => 'My New Project',
        ]);
    }

    public function test_create_project_validation(): void
    {
        $response = $this->postJson('/api/projects', [], [
            'Authorization' => "Bearer {$this->token}",
        ]);

        $response->assertStatus(422);
        $response->assertJsonValidationErrors(['name']);
    }

    public function test_show_project_with_includes(): void
    {
        $project = Project::factory()->create([
            'organization_id' => $this->org->id,
        ]);
        Subscriber::factory()->count(3)->create(['project_id' => $project->id]);
        AlertRule::factory()->count(2)->create(['project_id' => $project->id]);

        $response = $this->getJson("/api/projects/{$project->id}?includes=subscribers,alert_rules", [
            'Authorization' => "Bearer {$this->token}",
        ]);

        $response->assertStatus(200);
        $response->assertJsonCount(3, 'data.subscribers');
        $response->assertJsonCount(2, 'data.alert_rules');
    }

    public function test_show_project_without_includes(): void
    {
        $project = Project::factory()->create([
            'organization_id' => $this->org->id,
        ]);

        $response = $this->getJson("/api/projects/{$project->id}", [
            'Authorization' => "Bearer {$this->token}",
        ]);

        $response->assertStatus(200);
        $response->assertJsonMissing(['subscribers']);
    }

    public function test_cannot_access_other_orgs_project(): void
    {
        $otherOrg = Organization::factory()->create();
        $otherProject = Project::factory()->create([
            'organization_id' => $otherOrg->id,
        ]);

        $response = $this->getJson("/api/projects/{$otherProject->id}", [
            'Authorization' => "Bearer {$this->token}",
        ]);

        $response->assertStatus(404);
    }

    public function test_update_project(): void
    {
        $project = Project::factory()->create([
            'organization_id' => $this->org->id,
            'name' => 'Old Name',
        ]);

        $response = $this->putJson("/api/projects/{$project->id}", [
            'name' => 'New Name',
        ], [
            'Authorization' => "Bearer {$this->token}",
        ]);

        $response->assertStatus(200);
        $response->assertJsonPath('data.name', 'New Name');
    }

    public function test_invalid_token_returns_401(): void
    {
        $response = $this->getJson('/api/projects', [
            'Authorization' => 'Bearer invalid-token',
        ]);

        $response->assertStatus(401);
    }
}

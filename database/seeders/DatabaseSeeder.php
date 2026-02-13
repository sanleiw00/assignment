<?php

namespace Database\Seeders;

use App\Models\AlertRule;
use App\Models\Notification;
use App\Models\Organization;
use App\Models\Project;
use App\Models\Subscriber;
use App\Models\WebhookSource;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        // Organization 1: Acme Corp (Pro plan)
        $acme = Organization::firstOrCreate(
            ['api_token' => 'acme-api-token-' . str_repeat('x', 50)],
            [
                'uuid' => (string) \Illuminate\Support\Str::uuid(),
                'name' => 'Acme Corp',
                'plan' => 'pro',
                'timezone' => 'America/New_York',
            ]
        );

        // Organization 2: Globex Inc (Enterprise plan)
        $globex = Organization::firstOrCreate(
            ['api_token' => 'globex-api-token-' . str_repeat('y', 48)],
            [
                'uuid' => (string) \Illuminate\Support\Str::uuid(),
                'name' => 'Globex Inc',
                'plan' => 'enterprise',
                'timezone' => 'Europe/London',
            ]
        );

        // Skip seeding child data if orgs already had projects (re-run safe)
        if ($acme->projects()->exists()) {
            return;
        }

        // Acme Projects
        $acmePayments = Project::factory()->create([
            'organization_id' => $acme->id,
            'name' => 'Acme Payments',
            'description' => 'Payment processing service monitoring',
        ]);

        $acmeWeb = Project::factory()->create([
            'organization_id' => $acme->id,
            'name' => 'Acme Web App',
            'description' => 'Main web application alerts',
        ]);

        // Globex Projects
        $globexApi = Project::factory()->create([
            'organization_id' => $globex->id,
            'name' => 'Globex API',
            'description' => 'Public API monitoring',
        ]);

        $globexInfra = Project::factory()->create([
            'organization_id' => $globex->id,
            'name' => 'Globex Infrastructure',
            'description' => 'Infrastructure and DevOps alerts',
        ]);

        // Webhook Sources for each project (no signing_secret for easy demo testing)
        foreach ([$acmePayments, $acmeWeb, $globexApi, $globexInfra] as $project) {
            WebhookSource::factory()->create([
                'project_id' => $project->id,
                'source_key' => 'github-' . strtolower(str_replace(' ', '-', $project->name)),
                'source_type' => 'github',
                'name' => 'GitHub - ' . $project->name,
                'signing_secret' => null,
            ]);

            WebhookSource::factory()->create([
                'project_id' => $project->id,
                'source_key' => 'monitoring-' . strtolower(str_replace(' ', '-', $project->name)),
                'source_type' => 'monitoring',
                'name' => 'Monitoring - ' . $project->name,
                'signing_secret' => null,
            ]);
        }

        // Stripe webhook source for payment projects
        WebhookSource::factory()->create([
            'project_id' => $acmePayments->id,
            'source_key' => 'stripe-payments',
            'source_type' => 'stripe',
            'name' => 'Stripe Payments',
            'signing_secret' => null,
        ]);

        // Subscribers
        $allProjects = [$acmePayments, $acmeWeb, $globexApi, $globexInfra];
        foreach ($allProjects as $project) {
            Subscriber::factory()->count(5)->create([
                'project_id' => $project->id,
            ]);
        }

        // Alert Rules
        foreach ($allProjects as $project) {
            AlertRule::factory()->create([
                'project_id' => $project->id,
                'name' => 'Critical Push Alert',
                'source_type' => 'github',
                'event_type' => 'push',
                'conditions' => ['ref' => 'refs/heads/main'],
                'action' => 'notify',
                'priority' => 'high',
            ]);

            AlertRule::factory()->create([
                'project_id' => $project->id,
                'name' => 'Monitoring Alert',
                'source_type' => 'monitoring',
                'event_type' => 'alert.triggered',
                'conditions' => ['severity' => 'critical'],
                'action' => 'escalate',
                'priority' => 'critical',
            ]);
        }

        AlertRule::factory()->create([
            'project_id' => $acmePayments->id,
            'name' => 'Payment Failed Alert',
            'source_type' => 'stripe',
            'event_type' => 'payment_intent.payment_failed',
            'conditions' => [],
            'action' => 'notify',
            'priority' => 'high',
        ]);

        // Notifications (sample history)
        foreach ($allProjects as $project) {
            $projectSubscribers = Subscriber::where('project_id', $project->id)->get();
            $projectRules = AlertRule::where('project_id', $project->id)->get();

            foreach ($projectSubscribers as $subscriber) {
                $rule = $projectRules->random();
                Notification::factory()->count(3)->create([
                    'project_id' => $project->id,
                    'subscriber_id' => $subscriber->id,
                    'alert_rule_id' => $rule->id,
                    'status' => 'sent',
                    'sent_at' => now()->subHours(rand(1, 48)),
                ]);
            }
        }
    }
}

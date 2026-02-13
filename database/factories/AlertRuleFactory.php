<?php

namespace Database\Factories;

use App\Models\AlertRule;
use App\Models\Project;
use Illuminate\Database\Eloquent\Factories\Factory;

class AlertRuleFactory extends Factory
{
    protected $model = AlertRule::class;

    public function definition(): array
    {
        $sourceType = fake()->randomElement(['github', 'stripe', 'monitoring', 'custom']);

        $eventTypes = [
            'github' => ['push', 'pull_request', 'issue', 'release'],
            'stripe' => ['payment_intent.payment_failed', 'charge.succeeded', 'invoice.payment_failed'],
            'monitoring' => ['alert.triggered', 'alert.resolved', 'metric.threshold'],
            'custom' => ['custom.event', 'custom.alert'],
        ];

        return [
            'project_id' => Project::factory(),
            'name' => fake()->words(3, true) . ' rule',
            'source_type' => $sourceType,
            'event_type' => fake()->randomElement($eventTypes[$sourceType]),
            'conditions' => [
                'severity' => fake()->randomElement(['low', 'medium', 'high', 'critical']),
            ],
            'action' => fake()->randomElement(['notify', 'escalate', 'digest']),
            'priority' => fake()->randomElement(['low', 'medium', 'high', 'critical']),
            'is_active' => true,
        ];
    }

    public function inactive(): static
    {
        return $this->state(fn () => ['is_active' => false]);
    }
}

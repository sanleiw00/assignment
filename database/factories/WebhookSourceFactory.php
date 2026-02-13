<?php

namespace Database\Factories;

use App\Models\Project;
use App\Models\WebhookSource;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

class WebhookSourceFactory extends Factory
{
    protected $model = WebhookSource::class;

    public function definition(): array
    {
        $sourceType = fake()->randomElement(['github', 'stripe', 'monitoring', 'custom']);

        return [
            'project_id' => Project::factory(),
            'source_key' => Str::slug(fake()->words(2, true)) . '-' . Str::random(6),
            'source_type' => $sourceType,
            'name' => fake()->words(2, true) . ' webhook',
            'signing_secret' => fake()->optional(0.5)->sha256(),
            'event_mappings' => [
                'push' => 'alert.code_push',
                'alert.triggered' => 'alert.monitoring',
            ],
            'is_active' => true,
        ];
    }

    public function inactive(): static
    {
        return $this->state(fn () => ['is_active' => false]);
    }
}

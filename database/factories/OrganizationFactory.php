<?php

namespace Database\Factories;

use App\Models\Organization;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

class OrganizationFactory extends Factory
{
    protected $model = Organization::class;

    public function definition(): array
    {
        return [
            'uuid' => (string) Str::uuid(),
            'name' => fake()->company(),
            'api_token' => Str::random(64),
            'plan' => fake()->randomElement(['free', 'pro', 'enterprise']),
            'timezone' => fake()->timezone(),
        ];
    }

    public function free(): static
    {
        return $this->state(fn () => ['plan' => 'free']);
    }

    public function pro(): static
    {
        return $this->state(fn () => ['plan' => 'pro']);
    }

    public function enterprise(): static
    {
        return $this->state(fn () => ['plan' => 'enterprise']);
    }
}

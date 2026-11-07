<?php

namespace Database\Factories;

use App\Enums\IssueStatus;
use App\Enums\Level;
use App\Models\Issue;
use App\Models\Project;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Issue>
 */
class IssueFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $firstSeen = fake()->dateTimeBetween('-14 days', '-1 hour');

        return [
            'project_id' => Project::factory(),
            'fingerprint' => hash('sha256', fake()->unique()->uuid()),
            'title' => 'RuntimeException: '.fake()->sentence(),
            'culprit' => 'App\\Http\\Controllers\\'.fake()->word().'Controller@index',
            'level' => Level::Error,
            'status' => IssueStatus::Unresolved,
            'times_seen' => fake()->numberBetween(1, 500),
            'first_seen' => $firstSeen,
            'last_seen' => fake()->dateTimeBetween($firstSeen),
        ];
    }

    public function resolved(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => IssueStatus::Resolved,
            'resolved_at' => now(),
        ]);
    }

    public function ignored(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => IssueStatus::Ignored,
        ]);
    }
}

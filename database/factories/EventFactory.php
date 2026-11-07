<?php

namespace Database\Factories;

use App\Enums\Level;
use App\Models\Event;
use App\Models\Issue;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Event>
 */
class EventFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $eventId = str_replace('-', '', fake()->uuid());

        return [
            'issue_id' => Issue::factory(),
            'project_id' => fn (array $attributes) => Issue::query()->whereKey($attributes['issue_id'])->value('project_id'),
            'event_id' => $eventId,
            'level' => Level::Error,
            'environment' => 'production',
            'release' => null,
            'platform' => 'php',
            'occurred_at' => now(),
            'received_at' => now(),
            'payload' => [
                'event_id' => $eventId,
                'platform' => 'php',
                'level' => 'error',
                'exception' => [
                    'values' => [[
                        'type' => 'RuntimeException',
                        'value' => fake()->sentence(),
                        'stacktrace' => ['frames' => []],
                    ]],
                ],
            ],
        ];
    }
}

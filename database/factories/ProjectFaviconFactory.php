<?php

namespace Database\Factories;

use App\Models\Project;
use App\Models\ProjectFavicon;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ProjectFavicon>
 */
class ProjectFaviconFactory extends Factory
{
    /**
     * A one pixel transparent PNG.
     */
    public const PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==';

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'project_id' => Project::factory(),
            'mime_type' => 'image/png',
            'content' => self::PNG,
            'source_url' => 'https://shop.example.com/favicon.ico',
        ];
    }
}

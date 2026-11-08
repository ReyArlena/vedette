<?php

namespace App\Console\Commands;

use App\Models\Project;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('vedette:self-project')]
#[Description('Create the project Vedette reports its own errors to and print its DSN')]
class SelfProjectCommand extends Command
{
    public function handle(): int
    {
        $project = Project::query()->firstOrCreate(
            ['slug' => 'vedette'],
            ['name' => 'Vedette', 'platform' => 'php'],
        );

        $this->components->info($project->wasRecentlyCreated ? 'Created the Vedette project.' : 'The Vedette project already exists.');
        $this->line('Add this to .env to report Vedette\'s own errors:');
        $this->newLine();
        $this->line("SENTRY_LARAVEL_DSN={$project->dsn()}");
        $this->newLine();

        return self::SUCCESS;
    }
}

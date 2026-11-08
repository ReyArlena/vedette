<?php

namespace App\Console\Commands;

use App\Support\TestErrors;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Sentry\SentrySdk;
use Throwable;

use function Sentry\captureException;

#[Signature('vedette:test-event {type=exception : One of: exception, nested, division, type-error, message, job} {--count=1 : How many events to send}')]
#[Description('Send test errors from Vedette to itself through the Sentry SDK')]
class TestEventCommand extends Command
{
    public function handle(): int
    {
        $type = (string) $this->argument('type');

        if (! array_key_exists($type, TestErrors::TYPES)) {
            $this->components->error("Unknown type [{$type}].");
            $this->components->bulletList(array_map(
                fn (string $key, string $description): string => "{$key}: {$description}",
                array_keys(TestErrors::TYPES),
                TestErrors::TYPES,
            ));

            return self::FAILURE;
        }

        if (blank(config('sentry.dsn'))) {
            $this->components->error('SENTRY_LARAVEL_DSN is not set. Run vedette:self-project first.');

            return self::FAILURE;
        }

        $count = max(1, (int) $this->option('count'));

        for ($i = 0; $i < $count; $i++) {
            try {
                TestErrors::trigger($type);
            } catch (Throwable $exception) {
                captureException($exception);
            }
        }

        SentrySdk::getCurrentHub()->getClient()?->flush();

        $this->components->info("Sent {$count} [{$type}] test event(s).");

        return self::SUCCESS;
    }
}

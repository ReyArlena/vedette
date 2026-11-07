<?php

use App\Models\Project;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Sentry\ClientBuilder;
use Sentry\Event as SentryEvent;
use Sentry\Serializer\PayloadSerializer;
use Sentry\Transport\Result;
use Sentry\Transport\ResultStatus;
use Sentry\Transport\TransportInterface;
use Tests\TestCase;

/*
|--------------------------------------------------------------------------
| Test Case
|--------------------------------------------------------------------------
|
| The closure you provide to your test functions is always bound to a specific PHPUnit test
| case class. By default, that class is "PHPUnit\Framework\TestCase". Of course, you may
| need to change it using the "pest()" function to bind different classes or traits.
|
*/

pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->in('Feature');

/*
|--------------------------------------------------------------------------
| Expectations
|--------------------------------------------------------------------------
|
| When you're writing tests, you often need to check that values meet certain conditions. The
| "expect()" function gives you access to a set of "expectations" methods that you can use
| to assert different things. Of course, you may extend the Expectation API at any time.
|
*/

expect()->extend('toBeOne', function () {
    return $this->toBe(1);
});

/*
|--------------------------------------------------------------------------
| Functions
|--------------------------------------------------------------------------
|
| While Pest is very powerful out-of-the-box, you may have some testing code specific to your
| project that you don't want to repeat in every file. Here you can also expose helpers as
| global functions to help you to reduce the number of lines of code in your test files.
|
*/

/**
 * Build a real Sentry envelope for a project using the official PHP SDK, the
 * same way sentry/sentry-laravel would send it (before compression).
 *
 * @param  array<string, mixed>  $options  Extra Sentry client options.
 */
function sentryEnvelope(Project $project, Throwable|string $subject, array $options = []): string
{
    $transport = new class implements TransportInterface
    {
        public ?SentryEvent $event = null;

        public function send(SentryEvent $event): Result
        {
            $this->event = $event;

            return new Result(ResultStatus::success(), $event);
        }

        public function close(?int $timeout = null): Result
        {
            return new Result(ResultStatus::success());
        }
    };

    $client = ClientBuilder::create(array_merge([
        'dsn' => $project->dsn(),
        'default_integrations' => false,
        'prefixes' => [base_path()],
        'in_app_exclude' => [base_path('vendor')],
        'environment' => 'testing',
    ], $options))->setTransport($transport)->getClient();

    $subject instanceof Throwable
        ? $client->captureException($subject)
        : $client->captureMessage($subject);

    return (new PayloadSerializer($client->getOptions()))->serialize($transport->event);
}

/**
 * Post an envelope to a project's ingest endpoint the way the SDK does.
 *
 * @param  array<string, string>  $headers
 */
function postEnvelope(Project $project, string $body, ?string $key = null, array $headers = []): TestResponse
{
    $server = ['CONTENT_TYPE' => 'application/x-sentry-envelope'];

    $key ??= $project->public_key;
    $server['HTTP_X_SENTRY_AUTH'] = "Sentry sentry_version=7, sentry_client=sentry.php/4, sentry_key={$key}";

    foreach ($headers as $name => $value) {
        $server['HTTP_'.strtoupper(str_replace('-', '_', $name))] = $value;
    }

    return test()->call('POST', "/api/{$project->id}/envelope/", [], [], [], $server, $body);
}

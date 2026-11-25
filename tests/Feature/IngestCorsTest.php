<?php

use App\Filament\Resources\Projects\Pages\CreateProject;
use App\Filament\Resources\Projects\Pages\EditProject;
use App\Models\Event;
use App\Models\Project;
use App\Models\User;
use Laravel\Sanctum\Sanctum;
use Livewire\Livewire;

beforeEach(function () {
    $this->project = Project::factory()->create();
});

function preflight(Project $project, ?string $origin, string $endpoint = 'envelope')
{
    return test()->call('OPTIONS', "/api/{$project->id}/{$endpoint}/", [], [], [], array_filter([
        'HTTP_ORIGIN' => $origin,
        'HTTP_ACCESS_CONTROL_REQUEST_METHOD' => 'POST',
        'HTTP_ACCESS_CONTROL_REQUEST_HEADERS' => 'content-type,x-sentry-auth',
    ]));
}

function browserEvent(Project $project, string $origin)
{
    $body = "{}\n".'{"type":"event"}'."\n".'{"message":"From a browser","platform":"javascript"}';

    return test()->call('POST', "/api/{$project->id}/envelope/?sentry_key={$project->public_key}&sentry_version=7", [], [], [], [
        'HTTP_ORIGIN' => $origin,
        'CONTENT_TYPE' => 'text/plain;charset=UTF-8',
    ], $body);
}

test('projects allow any origin by default', function () {
    expect($this->project->allowedOrigins())->toBe(['*'])
        ->and($this->project->allowsAnyOrigin())->toBeTrue();

    preflight($this->project, 'https://shop.example.com')
        ->assertNoContent()
        ->assertHeader('Access-Control-Allow-Origin', '*')
        ->assertHeader('Access-Control-Allow-Methods', 'POST, OPTIONS')
        ->assertHeader('Access-Control-Max-Age', '3600');

    expect(preflight($this->project, 'https://shop.example.com')->headers->get('Access-Control-Allow-Headers'))
        ->toContain('X-Sentry-Auth')->toContain('Content-Type')->toContain('sentry-trace');
});

test('a browser event from any site is stored when origins are unrestricted', function () {
    browserEvent($this->project, 'https://anything.example.org')
        ->assertOk()
        ->assertHeader('Access-Control-Allow-Origin', '*')
        ->assertHeader('Access-Control-Expose-Headers', 'Retry-After, X-Sentry-Rate-Limits');

    expect(Event::query()->count())->toBe(1);
});

test('a restricted project only lets its own sites report from a browser', function () {
    $this->project->update(['allowed_origins' => ['https://shop.example.com']]);

    preflight($this->project, 'https://shop.example.com')
        ->assertNoContent()
        ->assertHeader('Access-Control-Allow-Origin', 'https://shop.example.com')
        ->assertHeader('Vary', 'Origin');

    browserEvent($this->project, 'https://shop.example.com')
        ->assertOk()
        ->assertHeader('Access-Control-Allow-Origin', 'https://shop.example.com');

    preflight($this->project, 'https://evil.example.net')->assertForbidden()->assertHeaderMissing('Access-Control-Allow-Origin');
    browserEvent($this->project, 'https://evil.example.net')->assertForbidden()->assertHeaderMissing('Access-Control-Allow-Origin');

    expect(Event::query()->count())->toBe(1);
});

test('origin patterns support wildcards, bare hosts and ports', function (array $allowed, string $origin, bool $expected) {
    $this->project->update(['allowed_origins' => $allowed]);

    expect($this->project->allowsOrigin($origin))->toBe($expected);
})->with([
    'exact' => [['https://shop.example.com'], 'https://shop.example.com', true],
    'trailing slash and case' => [['https://Shop.Example.com/'], 'https://shop.example.com', true],
    'other scheme' => [['https://shop.example.com'], 'http://shop.example.com', false],
    'subdomain wildcard' => [['https://*.example.com'], 'https://app.example.com', true],
    'wildcard does not match another domain' => [['https://*.example.com'], 'https://example.com.evil.net', false],
    'bare host' => [['shop.example.com'], 'https://shop.example.com', true],
    'bare host wildcard' => [['*.example.com'], 'http://staging.example.com', true],
    'bare host ignores port' => [['localhost'], 'http://localhost:5173', true],
    'host with port' => [['localhost:5173'], 'http://localhost:5173', true],
    'wrong port' => [['http://localhost:5173'], 'http://localhost:3000', false],
    'second of several' => [['https://a.example.com', 'https://b.example.com'], 'https://b.example.com', true],
    'star among others allows all' => [['https://a.example.com', '*'], 'https://z.example.org', true],
]);

test('server side sdks send no origin and are never blocked', function () {
    $this->project->update(['allowed_origins' => ['https://shop.example.com']]);

    postEnvelope($this->project, sentryEnvelope($this->project, new RuntimeException('From the server')))
        ->assertOk()
        ->assertHeaderMissing('Access-Control-Allow-Origin');

    expect(Event::query()->count())->toBe(1);
});

test('the legacy store endpoint answers preflight too', function () {
    preflight($this->project, 'https://shop.example.com', 'store')->assertNoContent()->assertHeader('Access-Control-Allow-Origin', '*');
});

test('a preflight for an unknown project or without an origin is refused', function () {
    $this->call('OPTIONS', '/api/999999/envelope/', [], [], [], ['HTTP_ORIGIN' => 'https://shop.example.com'])->assertForbidden();
    preflight($this->project, null)->assertForbidden();
});

test('an allowed browser still needs the right key, and can read the error', function () {
    $body = "{}\n".'{"type":"event"}'."\n".'{"message":"x"}';

    $this->call('POST', "/api/{$this->project->id}/envelope/?sentry_key=wrong", [], [], [], ['HTTP_ORIGIN' => 'https://shop.example.com'], $body)
        ->assertForbidden()
        ->assertHeader('Access-Control-Allow-Origin', '*');
});

test('the token api sends no cors headers, so web pages cannot call it', function () {
    Sanctum::actingAs(User::factory()->create(), ['read']);

    $this->getJson('/api/v1/projects', ['Origin' => 'https://evil.example.net'])
        ->assertOk()
        ->assertHeaderMissing('Access-Control-Allow-Origin');

    $this->call('OPTIONS', '/api/v1/projects', [], [], [], [
        'HTTP_ORIGIN' => 'https://evil.example.net',
        'HTTP_ACCESS_CONTROL_REQUEST_METHOD' => 'GET',
    ])->assertHeaderMissing('Access-Control-Allow-Origin');
});

test('a new project defaults to any origin in the form', function () {
    $this->actingAs(User::factory()->create());

    Livewire::test(CreateProject::class)
        ->assertSchemaStateSet(['allowed_origins' => ['*']])
        ->fillForm(['name' => 'Browser app', 'platform' => 'javascript'])
        ->call('create')
        ->assertHasNoFormErrors();

    expect(Project::query()->where('name', 'Browser app')->sole()->allowed_origins)->toBe(['*']);
});

test('allowed origins are tidied when saved, and invalid ones are rejected', function () {
    $this->actingAs(User::factory()->create());

    Livewire::test(EditProject::class, ['record' => $this->project->getRouteKey()])
        ->fillForm(['allowed_origins' => ['HTTPS://Shop.Example.com/', 'https://shop.example.com', '*.example.org']])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($this->project->fresh()->allowed_origins)->toBe(['https://shop.example.com', '*.example.org']);

    Livewire::test(EditProject::class, ['record' => $this->project->getRouteKey()])
        ->fillForm(['allowed_origins' => ['https://shop.example.com/some/path']])
        ->call('save')
        ->assertHasFormErrors(['allowed_origins.0']);

    Livewire::test(EditProject::class, ['record' => $this->project->getRouteKey()])
        ->fillForm(['allowed_origins' => []])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($this->project->fresh()->allowed_origins)->toBe(['*']);
});

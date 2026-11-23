<?php

use App\Enums\IssueStatus;
use App\Models\Event;
use App\Models\Issue;
use App\Models\Project;
use App\Models\User;
use Laravel\Sanctum\Sanctum;

beforeEach(function () {
    $this->user = User::factory()->create();
    $this->project = Project::factory()->create(['name' => 'Storefront', 'repository' => 'owner/storefront']);
});

function readToken(): void
{
    Sanctum::actingAs(test()->user, ['read']);
}

function writeToken(): void
{
    Sanctum::actingAs(test()->user, ['read', 'write']);
}

test('the api needs a token', function () {
    $this->getJson('/api/v1/projects')->assertUnauthorized();
});

test('a real token from the panel works as a bearer token', function () {
    $token = $this->user->createToken('agent', ['read'])->plainTextToken;

    $this->withToken($token)->getJson('/api/v1/projects')->assertOk()->assertJsonPath('data.0.name', 'Storefront');
});

test('an expired token is rejected', function () {
    $token = $this->user->createToken('agent', ['read'], now()->addDay())->plainTextToken;
    $this->travel(2)->days();

    $this->withToken($token)->getJson('/api/v1/projects')->assertUnauthorized();
});

test('a project can be fetched by id or public key', function (string $field) {
    readToken();

    $this->getJson('/api/v1/projects/'.$this->project->{$field})
        ->assertOk()
        ->assertJsonPath('data.id', $this->project->id)
        ->assertJsonPath('data.dsn', $this->project->dsn());
})->with(['id', 'public_key']);

test('names and slugs are not api project identifiers', function (string $field) {
    readToken();

    $this->getJson('/api/v1/projects/'.rawurlencode($this->project->{$field}))->assertNotFound();
})->with(['name', 'slug']);

test('an unknown project is a 404', function () {
    readToken();

    $this->getJson('/api/v1/projects/nope')->assertNotFound();
});

test('projects can be found by repository in any common form', function (string $repository) {
    readToken();
    Project::factory()->create(['name' => 'Other', 'repository' => 'owner/other']);

    $this->getJson('/api/v1/projects?repository='.urlencode($repository))
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.name', 'Storefront');
})->with([
    'owner/storefront',
    'https://github.com/owner/storefront',
    'https://github.com/owner/storefront.git',
    'git@github.com:owner/storefront.git',
]);

test('projects can be found by dsn or public key', function (bool $fullDsn) {
    readToken();
    Project::factory()->create(['name' => 'Other']);

    $dsn = $fullDsn ? $this->project->dsn() : $this->project->public_key;

    $this->getJson('/api/v1/projects?dsn='.urlencode($dsn))
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.name', 'Storefront');
})->with(['full dsn' => true, 'key only' => false]);

test('a dsn whose project id does not match its key finds nothing', function () {
    readToken();
    $other = Project::factory()->create(['name' => 'Other']);
    $mismatched = str_replace("/{$this->project->id}", "/{$other->id}", $this->project->dsn());

    $this->getJson('/api/v1/projects?dsn='.urlencode($mismatched))->assertOk()->assertJsonCount(0, 'data');
});

test('a project lists its unresolved issues, most recent first, by default', function () {
    readToken();
    $older = Issue::factory()->for($this->project)->create(['last_seen' => now()->subHour()]);
    $newer = Issue::factory()->for($this->project)->create(['last_seen' => now()]);
    Issue::factory()->for($this->project)->resolved()->create();
    Issue::factory()->create();

    $this->getJson("/api/v1/projects/{$this->project->id}/issues")
        ->assertOk()
        ->assertJsonCount(2, 'data')
        ->assertJsonPath('data.0.id', $newer->id)
        ->assertJsonPath('data.1.id', $older->id)
        ->assertJsonPath('data.0.project.name', 'Storefront');
});

test('issues can be filtered and sorted', function () {
    readToken();
    $busy = Issue::factory()->for($this->project)->create(['times_seen' => 500, 'title' => 'Payment failed']);
    Issue::factory()->for($this->project)->create(['times_seen' => 5, 'title' => 'Cart empty']);
    $resolved = Issue::factory()->for($this->project)->resolved()->create();

    $dsn = urlencode($this->project->dsn());

    $this->getJson("/api/v1/issues?project={$dsn}&sort=-times_seen")->assertJsonPath('data.0.id', $busy->id);
    $this->getJson("/api/v1/issues?project={$this->project->id}&search=payment")->assertJsonCount(1, 'data');
    $this->getJson("/api/v1/issues?project={$dsn}&status=resolved")->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $resolved->id);
    $this->getJson("/api/v1/issues?project={$this->project->public_key}&status=all")->assertJsonCount(3, 'data');
    $this->getJson('/api/v1/issues?project=Storefront')->assertNotFound();
    $this->getJson('/api/v1/issues?sort=bogus')->assertUnprocessable();
});

test('an issue comes with its latest event in detail, app frames only by default', function () {
    readToken();
    postEnvelope($this->project, sentryEnvelope($this->project, new RuntimeException('Card declined')))->assertOk();
    $issue = Issue::query()->sole();

    $response = $this->getJson("/api/v1/issues/{$issue->id}")
        ->assertOk()
        ->assertJsonPath('data.title', 'RuntimeException: Card declined')
        ->assertJsonPath('data.latest_event.exceptions.0.type', 'RuntimeException');

    $frames = collect($response->json('data.latest_event.exceptions.0.frames'));

    expect($frames)->not->toBeEmpty()
        ->and($frames->every(fn (array $frame) => $frame['in_app']))->toBeTrue()
        ->and($frames->first())->toHaveKeys(['file', 'function', 'line', 'context']);

    $allFrames = $this->getJson("/api/v1/events/{$issue->latestEvent->id}?frames=all")->json('data.exceptions.0.frames');

    expect(count($allFrames))->toBeGreaterThan($frames->count());
});

test('an issue without events still loads', function () {
    readToken();
    $issue = Issue::factory()->for($this->project)->create();

    $this->getJson("/api/v1/issues/{$issue->id}")->assertOk()->assertJsonPath('data.latest_event', null);
});

test('issue events are listed newest first and an event can include its raw payload', function () {
    readToken();
    $issue = Issue::factory()->for($this->project)->create();
    $old = Event::factory()->for($issue)->create(['received_at' => now()->subHour()]);
    $new = Event::factory()->for($issue)->create(['received_at' => now()]);

    $this->getJson("/api/v1/issues/{$issue->id}/events")
        ->assertOk()
        ->assertJsonPath('data.0.id', $new->id)
        ->assertJsonPath('data.1.id', $old->id)
        ->assertJsonMissingPath('data.0.exceptions');

    $this->getJson("/api/v1/events/{$old->id}")->assertOk()->assertJsonMissingPath('data.payload');
    $this->getJson("/api/v1/events/{$old->id}?raw=1")->assertOk()->assertJsonPath('data.payload.event_id', $old->event_id);
});

test('a read and write token can resolve an issue', function () {
    writeToken();
    $issue = Issue::factory()->for($this->project)->create();

    $this->patchJson("/api/v1/issues/{$issue->id}", ['status' => 'resolved'])
        ->assertOk()
        ->assertJsonPath('data.status', 'resolved');

    expect($issue->fresh()->status)->toBe(IssueStatus::Resolved);
});

test('a read only token cannot change issues', function () {
    readToken();
    $issue = Issue::factory()->for($this->project)->create();

    $this->patchJson("/api/v1/issues/{$issue->id}", ['status' => 'resolved'])->assertForbidden();

    expect($issue->fresh()->status)->toBe(IssueStatus::Unresolved);
});

test('changing an issue validates the status', function () {
    writeToken();
    $issue = Issue::factory()->for($this->project)->create();

    $this->patchJson("/api/v1/issues/{$issue->id}", ['status' => 'fixed'])->assertUnprocessable();
});

test('deleting a user removes their api tokens', function () {
    $this->user->createToken('agent', ['read']);
    $this->user->delete();

    expect(Laravel\Sanctum\PersonalAccessToken::query()->count())->toBe(0);
});

test('the ingest endpoints still work alongside the api', function () {
    postEnvelope($this->project, sentryEnvelope($this->project, new RuntimeException('x')))->assertOk();

    expect(Event::query()->count())->toBe(1);
});

test('the api is not rate limited by default', function () {
    readToken();

    for ($i = 0; $i < 150; $i++) {
        $this->getJson('/api/v1/projects')->assertOk();
    }
});

test('the api rate limit from settings is enforced per user', function () {
    app(App\Support\Settings::class)->setMany(['api.rate_limit_per_minute' => 2]);
    readToken();

    $this->getJson('/api/v1/projects')->assertOk();
    $this->getJson('/api/v1/projects')->assertOk();
    $this->getJson('/api/v1/projects')->assertTooManyRequests();

    Sanctum::actingAs(User::factory()->create(), ['read']);
    $this->getJson('/api/v1/projects')->assertOk();
});

test('an api request without a token or json accept header still gets a 401', function () {
    $this->get('/api/v1/projects')->assertUnauthorized()->assertJson(['message' => 'Unauthenticated.']);
});

test('underscores in a repository name are matched literally', function () {
    readToken();
    Project::factory()->create(['name' => 'Underscore', 'repository' => 'owner/my_repo']);
    Project::factory()->create(['name' => 'Lookalike', 'repository' => 'https://github.com/owner/myxrepo']);

    $this->getJson('/api/v1/projects?repository=owner/my_repo')
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.name', 'Underscore');
});

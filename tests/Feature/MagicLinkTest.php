<?php

use App\Filament\Resources\Issues\IssueResource;
use App\Http\Controllers\MagicLinkController;
use App\Models\Event;
use App\Models\Issue;
use App\Models\User;
use App\Notifications\IssueAlert;

beforeEach(function () {
    $this->user = User::factory()->create();
    $this->issue = Issue::factory()->create();
    Event::factory()->for($this->issue)->create();
    $this->issueUrl = IssueResource::getUrl('view', ['record' => $this->issue]);
});

test('a magic link logs the recipient in and opens the issue', function () {
    $this->get(MagicLinkController::urlFor($this->issue, $this->user))
        ->assertRedirect($this->issueUrl);

    $this->assertAuthenticatedAs($this->user);
    $this->get($this->issueUrl)->assertOk();
});

test('an expired link sends you to login and then to the issue', function () {
    $url = MagicLinkController::urlFor($this->issue, $this->user);

    $this->travel(25)->hours();

    $this->get($url)->assertRedirect('/login');
    $this->assertGuest();
    expect(session('url.intended'))->toBe($this->issueUrl);
});

test('a tampered link does not log anyone in', function () {
    $other = User::factory()->create();
    $url = MagicLinkController::urlFor($this->issue, $this->user);

    $this->get(str_replace("/{$this->user->id}?", "/{$other->id}?", $url))->assertRedirect('/login');

    $this->assertGuest();
});

test('changing the password invalidates outstanding links', function () {
    $url = MagicLinkController::urlFor($this->issue, $this->user);

    $this->user->update(['password' => 'a-brand-new-password']);

    $this->get($url)->assertRedirect('/login');
    $this->assertGuest();
});

test('a link without a signature is rejected', function () {
    $this->get("/magic/issues/{$this->issue->id}/{$this->user->id}?v={$this->user->magicLinkVersion()}")
        ->assertRedirect('/login');

    $this->assertGuest();
});

test('alert emails carry a magic link for each recipient', function () {
    $other = User::factory()->create();

    $mine = (string) (new IssueAlert($this->issue))->toMail($this->user)->render();
    $theirs = (string) (new IssueAlert($this->issue))->toMail($other)->render();

    expect($mine)->toContain("/magic/issues/{$this->issue->id}/{$this->user->id}?")
        ->toContain('signature=')
        ->and($theirs)->toContain("/magic/issues/{$this->issue->id}/{$other->id}?");
});

test('an expired link opens the issue when you are already logged in', function () {
    $url = MagicLinkController::urlFor($this->issue, $this->user);
    $this->travel(25)->hours();

    $this->actingAs($this->user)
        ->get($url)
        ->assertRedirect($this->issueUrl);
});

test('an invalid link never switches you to another account', function () {
    $other = User::factory()->create();
    $url = MagicLinkController::urlFor($this->issue, $other);
    $this->travel(25)->hours();

    $this->actingAs($this->user)->get($url)->assertRedirect($this->issueUrl);

    $this->assertAuthenticatedAs($this->user);
});

test('a valid link for another user keeps you on your own account', function () {
    $colleague = User::factory()->create();

    $this->actingAs($this->user)
        ->get(MagicLinkController::urlFor($this->issue, $colleague))
        ->assertRedirect($this->issueUrl);

    $this->assertAuthenticatedAs($this->user);
});

test('a magic link login is remembered like a normal sign in', function () {
    $response = $this->get(MagicLinkController::urlFor($this->issue, $this->user));

    $recaller = auth()->guard()->getRecallerName();

    expect(collect($response->headers->getCookies())->map->getName())->toContain($recaller);
});

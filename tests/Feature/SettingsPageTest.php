<?php

use App\Filament\Pages\Settings as SettingsPage;
use App\Jobs\PruneEvents;
use App\Jobs\TrimEventDetails;
use App\Models\Event;
use App\Models\Issue;
use App\Models\User;
use App\Support\Settings;
use App\Support\StorageStats;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;

beforeEach(function () {
    $this->actingAs(User::factory()->create());
});

test('settings fall back to config defaults', function () {
    $settings = app(Settings::class);

    expect($settings->alertsEnabled())->toBeTrue()
        ->and($settings->spikeThreshold())->toBe(5)
        ->and($settings->spikeWindowMinutes())->toBe(10)
        ->and($settings->spikeMuteMinutes())->toBe(60);
});

test('the settings page shows current values', function () {
    $this->get(SettingsPage::getUrl())->assertOk()->assertSee('Spike protection');

    Livewire::test(SettingsPage::class)
        ->assertSchemaStateSet([
            'alerts_enabled' => true,
            'spike_threshold' => 5,
        ]);
});

test('settings can be saved', function () {
    Livewire::test(SettingsPage::class)
        ->fillForm([
            'spike_threshold' => 20,
            'spike_window_minutes' => 5,
            'spike_mute_minutes' => 120,
        ])
        ->call('save')
        ->assertHasNoFormErrors();

    $settings = app(Settings::class);

    expect($settings->spikeThreshold())->toBe(20)
        ->and($settings->spikeWindowMinutes())->toBe(5)
        ->and($settings->spikeMuteMinutes())->toBe(120);
});

test('turning alerts off keeps the other saved values', function () {
    app(Settings::class)->setMany(['alerts.spike.threshold' => 25]);

    Livewire::test(SettingsPage::class)
        ->fillForm(['alerts_enabled' => false])
        ->call('save')
        ->assertHasNoFormErrors();

    expect(app(Settings::class)->alertsEnabled())->toBeFalse()
        ->and(app(Settings::class)->spikeThreshold())->toBe(25);
});

test('settings are validated', function () {
    Livewire::test(SettingsPage::class)
        ->fillForm(['spike_threshold' => 1, 'spike_window_minutes' => 0])
        ->call('save')
        ->assertHasFormErrors(['spike_threshold', 'spike_window_minutes']);
});

test('the api rate limit can be set and defaults to unlimited', function () {
    expect(app(Settings::class)->apiRateLimitPerMinute())->toBe(0);

    Livewire::test(SettingsPage::class)
        ->fillForm(['api_rate_limit_per_minute' => 300])
        ->call('save')
        ->assertHasNoFormErrors();

    expect(app(Settings::class)->apiRateLimitPerMinute())->toBe(300);
});

test('the ingest rate limit can be set and defaults to unlimited', function () {
    expect(app(Settings::class)->ingestRateLimitPerMinute())->toBe(0);

    Livewire::test(SettingsPage::class)
        ->fillForm(['ingest_rate_limit_per_minute' => 5000])
        ->call('save')
        ->assertHasNoFormErrors();

    expect(app(Settings::class)->ingestRateLimitPerMinute())->toBe(5000);
});

test('horizon is only open to signed-in users outside local', function () {
    $this->get('/horizon')->assertOk();

    auth()->logout();

    $this->get('/horizon')->assertForbidden();
    $this->getJson('/horizon/api/stats')->assertForbidden();
});

test('the maximum event size can be set', function () {
    Livewire::test(SettingsPage::class)
        ->assertSchemaStateSet(['ingest_max_event_kb' => 1024])
        ->fillForm(['ingest_max_event_kb' => 4096])
        ->call('save')
        ->assertHasNoFormErrors();

    expect(app(Settings::class)->ingestMaxEventBytes())->toBe(4096 * 1024);
});

test('the reminder gap can be set', function () {
    Livewire::test(SettingsPage::class)
        ->assertSchemaStateSet(['reminder_hours' => 24])
        ->fillForm(['reminder_hours' => 48])
        ->call('save')
        ->assertHasNoFormErrors();

    expect(app(Settings::class)->reminderHours())->toBe(48);
});

test('the retention period can be set and defaults to keeping events forever', function () {
    Livewire::test(SettingsPage::class)
        ->assertSchemaStateSet(['retention_days' => 0])
        ->fillForm(['retention_days' => 90])
        ->call('save')
        ->assertHasNoFormErrors();

    expect(app(Settings::class)->retentionDays())->toBe(90);
});

test('the number of events per issue that keep their details can be set and defaults to all of them', function () {
    Livewire::test(SettingsPage::class)
        ->assertSchemaStateSet(['event_details_per_issue' => 0])
        ->fillForm(['event_details_per_issue' => 100])
        ->call('save')
        ->assertHasNoFormErrors();

    expect(app(Settings::class)->eventDetailsPerIssue())->toBe(100);
});

test('lowering the number of events that keep their details clears the older ones in the background', function (int $before, int $after, bool $queued) {
    Queue::fake();
    app(Settings::class)->setMany(['retention.event_details_per_issue' => $before]);

    Livewire::test(SettingsPage::class)
        ->fillForm(['event_details_per_issue' => $after])
        ->call('save')
        ->assertHasNoFormErrors();

    Queue::assertPushed(TrimEventDetails::class, $queued ? 1 : 0);
})->with([
    'switched on' => [0, 100, true],
    'lowered' => [100, 50, true],
    'raised' => [50, 100, false],
    'switched off' => [100, 0, false],
    'unchanged' => [100, 100, false],
]);

test('the settings page shows what the database is storing', function () {
    $issue = Issue::factory()->create();
    Event::factory()->for($issue)->count(2)->create();
    Event::factory()->for($issue)->create(['payload' => null]);

    expect(app(StorageStats::class)->summary())->toMatchArray(['events' => 3, 'events_with_details' => 2]);

    Livewire::test(SettingsPage::class)
        ->assertSeeInOrder(['Storage', 'Database', 'Events', '3 stored', 'With stack trace', '2', '(67%)', 'Stack trace cleared', '1', '(33%)'])
        ->call('save')
        ->assertHasNoFormErrors();
});

test('shortening the retention period deletes the older events in the background', function (int $before, int $after, bool $queued) {
    Queue::fake();
    app(Settings::class)->setMany(['retention.days' => $before]);

    Livewire::test(SettingsPage::class)
        ->fillForm(['retention_days' => $after])
        ->call('save')
        ->assertHasNoFormErrors();

    Queue::assertPushed(PruneEvents::class, $queued ? 1 : 0);
    Queue::assertNotPushed(TrimEventDetails::class);
})->with([
    'switched on' => [0, 30, true],
    'shortened' => [90, 30, true],
    'lengthened' => [30, 90, false],
    'switched off' => [30, 0, false],
    'unchanged' => [30, 30, false],
]);

test('the retention period cannot be negative', function () {
    Livewire::test(SettingsPage::class)
        ->fillForm(['retention_days' => -1])
        ->call('save')
        ->assertHasFormErrors(['retention_days']);
});

<?php

namespace App\Support;

use App\Models\Setting;
use Illuminate\Support\Facades\Cache;

/**
 * Application settings edited on the Settings page.
 *
 * Values live in the settings table and are cached as one array, so reading
 * them costs a single cache hit and, once a minute, one query. Anything not saved yet falls
 * back to config/vedette.php (and so to .env).
 */
class Settings
{
    protected const CACHE_KEY = 'vedette:settings';

    /**
     * Saving clears the cache, so this only matters if a reader caches the
     * old values at the very moment of a save: it bounds how long a switch
     * such as "send alert emails" could then be ignored.
     */
    protected const CACHE_SECONDS = 60;

    public function alertsEnabled(): bool
    {
        return (bool) $this->get('alerts.enabled', config('vedette.alerts.enabled'));
    }

    /**
     * Hours after an unresolved issue's last email before a "still
     * occurring" reminder may be sent; 0 means never.
     */
    public function reminderHours(): int
    {
        return max(0, (int) $this->get('alerts.reminder_hours', config('vedette.alerts.reminder_hours')));
    }

    public function spikeAlertsEnabled(): bool
    {
        return (bool) $this->get('alerts.spike.enabled', config('vedette.alerts.spike.enabled'));
    }

    /**
     * Events within the spike window that count as a spike.
     */
    public function spikeThreshold(): int
    {
        return max(2, (int) $this->get('alerts.spike.threshold', config('vedette.alerts.spike.threshold')));
    }

    public function spikeWindowMinutes(): int
    {
        return max(1, (int) $this->get('alerts.spike.window_minutes', config('vedette.alerts.spike.window_minutes')));
    }

    /**
     * How long an issue's spike alerts pause after a spike email.
     */
    public function spikeMuteMinutes(): int
    {
        return max(1, (int) $this->get('alerts.spike.mute_minutes', config('vedette.alerts.spike.mute_minutes')));
    }

    /**
     * Events accepted per project per minute; 0 means unlimited.
     */
    public function ingestRateLimitPerMinute(): int
    {
        return max(0, (int) $this->get('ingest.rate_limit_per_minute', config('vedette.ingest.rate_limit_per_minute')));
    }

    /**
     * The largest single event stored, in bytes; 0 means unlimited.
     */
    public function ingestMaxEventBytes(): int
    {
        return max(0, (int) $this->get('ingest.max_event_kb', config('vedette.ingest.max_event_kb'))) * 1024;
    }

    /**
     * API requests allowed per user per minute; 0 means unlimited.
     */
    public function apiRateLimitPerMinute(): int
    {
        return max(0, (int) $this->get('api.rate_limit_per_minute', config('vedette.api.rate_limit_per_minute')));
    }

    /**
     * Days of events kept before vedette:prune deletes them; 0 means
     * events are kept forever.
     */
    public function retentionDays(): int
    {
        return max(0, (int) $this->get('retention.days', config('vedette.retention_days')));
    }

    /**
     * How many of an issue's latest events keep their details; 0 means
     * every event does.
     */
    public function eventDetailsPerIssue(): int
    {
        return max(0, (int) $this->get('retention.event_details_per_issue', config('vedette.event_details_per_issue')));
    }

    /**
     * Current values for the Settings page form.
     *
     * @return array{alerts_enabled: bool, reminder_hours: int, spike_enabled: bool, spike_threshold: int, spike_window_minutes: int, spike_mute_minutes: int, ingest_rate_limit_per_minute: int, ingest_max_event_kb: int, api_rate_limit_per_minute: int, retention_days: int, event_details_per_issue: int}
     */
    public function formState(): array
    {
        return [
            'alerts_enabled' => $this->alertsEnabled(),
            'reminder_hours' => $this->reminderHours(),
            'spike_enabled' => $this->spikeAlertsEnabled(),
            'spike_threshold' => $this->spikeThreshold(),
            'spike_window_minutes' => $this->spikeWindowMinutes(),
            'spike_mute_minutes' => $this->spikeMuteMinutes(),
            'ingest_rate_limit_per_minute' => $this->ingestRateLimitPerMinute(),
            'ingest_max_event_kb' => intdiv($this->ingestMaxEventBytes(), 1024),
            'api_rate_limit_per_minute' => $this->apiRateLimitPerMinute(),
            'retention_days' => $this->retentionDays(),
            'event_details_per_issue' => $this->eventDetailsPerIssue(),
        ];
    }

    /**
     * @param  array{alerts_enabled: bool, reminder_hours: int, spike_enabled: bool, spike_threshold: int, spike_window_minutes: int, spike_mute_minutes: int, ingest_rate_limit_per_minute: int, ingest_max_event_kb: int, api_rate_limit_per_minute: int, retention_days: int, event_details_per_issue: int}  $state
     */
    public function saveFormState(array $state): void
    {
        $this->setMany([
            'alerts.enabled' => (bool) $state['alerts_enabled'],
            'alerts.reminder_hours' => (int) $state['reminder_hours'],
            'alerts.spike.enabled' => (bool) $state['spike_enabled'],
            'alerts.spike.threshold' => (int) $state['spike_threshold'],
            'alerts.spike.window_minutes' => (int) $state['spike_window_minutes'],
            'alerts.spike.mute_minutes' => (int) $state['spike_mute_minutes'],
            'ingest.rate_limit_per_minute' => (int) $state['ingest_rate_limit_per_minute'],
            'ingest.max_event_kb' => (int) $state['ingest_max_event_kb'],
            'api.rate_limit_per_minute' => (int) $state['api_rate_limit_per_minute'],
            'retention.days' => (int) $state['retention_days'],
            'retention.event_details_per_issue' => (int) $state['event_details_per_issue'],
        ]);
    }

    public function get(string $key, mixed $default = null): mixed
    {
        return array_key_exists($key, $all = $this->all()) ? $all[$key] : $default;
    }

    /**
     * @param  array<string, mixed>  $values
     */
    public function setMany(array $values): void
    {
        foreach ($values as $key => $value) {
            Setting::query()->updateOrCreate(['key' => $key], ['value' => $value]);
        }

        Cache::forget(self::CACHE_KEY);
    }

    /**
     * @return array<string, mixed>
     */
    public function all(): array
    {
        return Cache::remember(
            self::CACHE_KEY,
            self::CACHE_SECONDS,
            fn (): array => Setting::query()->pluck('value', 'key')->all(),
        );
    }
}

<?php

namespace App\Support;

use App\Models\Setting;
use Illuminate\Support\Facades\Cache;

/**
 * Application settings edited on the Settings page.
 *
 * Values live in the settings table and are cached as one array, so reading
 * them costs a single cache hit and no queries. Anything not saved yet falls
 * back to config/vedette.php (and so to .env).
 */
class Settings
{
    protected const CACHE_KEY = 'vedette:settings';

    public function alertsEnabled(): bool
    {
        return (bool) $this->get('alerts.enabled', config('vedette.alerts.enabled'));
    }

    /**
     * How long one issue waits before it can send another new/regression alert.
     */
    public function alertCooldownMinutes(): int
    {
        return max(1, (int) $this->get('alerts.cooldown_minutes', config('vedette.alerts.throttle_minutes')));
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
     * API requests allowed per user per minute; 0 means unlimited.
     */
    public function apiRateLimitPerMinute(): int
    {
        return max(0, (int) $this->get('api.rate_limit_per_minute', config('vedette.api.rate_limit_per_minute')));
    }

    /**
     * Current values for the Settings page form.
     *
     * @return array{alerts_enabled: bool, cooldown_minutes: int, spike_enabled: bool, spike_threshold: int, spike_window_minutes: int, spike_mute_minutes: int, ingest_rate_limit_per_minute: int, api_rate_limit_per_minute: int}
     */
    public function formState(): array
    {
        return [
            'alerts_enabled' => $this->alertsEnabled(),
            'cooldown_minutes' => $this->alertCooldownMinutes(),
            'spike_enabled' => $this->spikeAlertsEnabled(),
            'spike_threshold' => $this->spikeThreshold(),
            'spike_window_minutes' => $this->spikeWindowMinutes(),
            'spike_mute_minutes' => $this->spikeMuteMinutes(),
            'ingest_rate_limit_per_minute' => $this->ingestRateLimitPerMinute(),
            'api_rate_limit_per_minute' => $this->apiRateLimitPerMinute(),
        ];
    }

    /**
     * @param  array{alerts_enabled: bool, cooldown_minutes: int, spike_enabled: bool, spike_threshold: int, spike_window_minutes: int, spike_mute_minutes: int, ingest_rate_limit_per_minute: int, api_rate_limit_per_minute: int}  $state
     */
    public function saveFormState(array $state): void
    {
        $this->setMany([
            'alerts.enabled' => (bool) $state['alerts_enabled'],
            'alerts.cooldown_minutes' => (int) $state['cooldown_minutes'],
            'alerts.spike.enabled' => (bool) $state['spike_enabled'],
            'alerts.spike.threshold' => (int) $state['spike_threshold'],
            'alerts.spike.window_minutes' => (int) $state['spike_window_minutes'],
            'alerts.spike.mute_minutes' => (int) $state['spike_mute_minutes'],
            'ingest.rate_limit_per_minute' => (int) $state['ingest_rate_limit_per_minute'],
            'api.rate_limit_per_minute' => (int) $state['api_rate_limit_per_minute'],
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
        return Cache::rememberForever(
            self::CACHE_KEY,
            fn (): array => Setting::query()->pluck('value', 'key')->all(),
        );
    }
}

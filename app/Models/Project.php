<?php

namespace App\Models;

use App\Jobs\FetchProjectFavicon;
use Database\Factories\ProjectFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Str;

#[Fillable(['name', 'slug', 'platform', 'repository', 'allowed_origins', 'domains'])]
#[Hidden(['public_key'])]
class Project extends Model
{
    /** @use HasFactory<ProjectFactory> */
    use HasFactory;

    protected static function booted(): void
    {
        static::creating(function (Project $project): void {
            $project->public_key ??= static::generatePublicKey();
            $project->slug ??= static::uniqueSlugFor($project->name);
        });

        // The favicon comes from the domains, so fetch it again when they change.
        static::saved(function (Project $project): void {
            if ($project->wasChanged('domains') || ($project->wasRecentlyCreated && $project->domains() !== [])) {
                FetchProjectFavicon::dispatch($project->id)->afterCommit();
            }
        });
    }

    protected function casts(): array
    {
        return [
            'allowed_origins' => 'array',
            'domains' => 'array',
        ];
    }

    /**
     * The sites whose browsers may report to this project; ["*"] means any.
     *
     * @return list<string>
     */
    public function allowedOrigins(): array
    {
        $origins = array_values(array_filter((array) $this->allowed_origins, fn (mixed $origin): bool => is_string($origin) && $origin !== ''));

        return $origins === [] ? ['*'] : $origins;
    }

    /**
     * The sites this project runs on, as entered (a host or a URL), in the
     * order they were given.
     *
     * @return list<string>
     */
    public function domains(): array
    {
        return array_values(array_filter((array) $this->domains, fn (mixed $domain): bool => is_string($domain) && $domain !== ''));
    }

    public function allowsAnyOrigin(): bool
    {
        return in_array('*', $this->allowedOrigins(), true);
    }

    /**
     * Whether a browser on the given origin (e.g. "https://shop.example.com")
     * may report here. Patterns may use "*" wildcards, and a pattern without
     * a scheme ("*.example.com") matches the origin's host.
     */
    public function allowsOrigin(string $origin): bool
    {
        if ($this->allowsAnyOrigin()) {
            return true;
        }

        $origin = strtolower(rtrim(trim($origin), '/'));
        $host = parse_url($origin, PHP_URL_HOST);
        $port = parse_url($origin, PHP_URL_PORT);
        $hostWithPort = is_string($host) ? $host.($port ? ':'.$port : '') : null;

        foreach ($this->allowedOrigins() as $pattern) {
            $pattern = strtolower(rtrim(trim($pattern), '/'));
            $subject = str_contains($pattern, '://') ? $origin : ($hostWithPort ?? $origin);

            if (Str::is($pattern, $subject) || (is_string($host) && ! str_contains($pattern, '://') && Str::is($pattern, $host))) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return HasMany<Issue, $this>
     */
    public function issues(): HasMany
    {
        return $this->hasMany(Issue::class);
    }

    /**
     * @return HasOne<ProjectFavicon, $this>
     */
    public function favicon(): HasOne
    {
        return $this->hasOne(ProjectFavicon::class);
    }

    /**
     * Where the panel loads this project's favicon from, or null when it
     * has none. Reads only what the URL needs, never the image itself.
     */
    public function faviconUrl(): ?string
    {
        return $this->favicon()->select(['id', 'project_id', 'updated_at'])->first()?->url();
    }

    /**
     * @return HasMany<Event, $this>
     */
    public function events(): HasMany
    {
        return $this->hasMany(Event::class);
    }

    /**
     * The Sentry compatible DSN apps use to report to this project.
     */
    public function dsn(): string
    {
        $url = parse_url((string) config('app.url'));

        $scheme = $url['scheme'] ?? 'https';
        $host = ($url['host'] ?? 'localhost').(isset($url['port']) ? ':'.$url['port'] : '');
        $path = rtrim($url['path'] ?? '', '/');

        return "{$scheme}://{$this->public_key}@{$host}{$path}/{$this->getKey()}";
    }

    /**
     * Replace the public key, invalidating the old DSN.
     */
    public function rotatePublicKey(): void
    {
        $this->forceFill(['public_key' => static::generatePublicKey()])->save();
    }

    public static function generatePublicKey(): string
    {
        return bin2hex(random_bytes(16));
    }

    protected static function uniqueSlugFor(string $name): string
    {
        $base = Str::slug($name) ?: 'project';
        $slug = $base;
        $suffix = 2;

        while (static::query()->where('slug', $slug)->exists()) {
            $slug = "{$base}-{$suffix}";
            $suffix++;
        }

        return $slug;
    }
}

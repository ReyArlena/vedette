<?php

namespace App\Models;

use Database\Factories\ProjectFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

#[Fillable(['name', 'slug', 'platform', 'repository'])]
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
    }

    /**
     * @return HasMany<Issue, $this>
     */
    public function issues(): HasMany
    {
        return $this->hasMany(Issue::class);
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

<?php

namespace App\Support;

use App\Models\Project;
use Illuminate\Database\Eloquent\Builder;

/**
 * Finds projects. The API identifies a project by id or DSN (or its public
 * key) and can filter by git repository; the panel's search also matches
 * names and slugs.
 */
class ProjectLookup
{
    /**
     * A single project by id, DSN or public key (the API's project identifiers).
     */
    public function find(string $key): ?Project
    {
        $key = trim($key);

        if (ctype_digit($key)) {
            return Project::query()->find((int) $key);
        }

        $parsed = $this->parseDsn($key);

        if (! isset($parsed['key'])) {
            return null;
        }

        return Project::query()
            ->where('public_key', $parsed['key'])
            ->when($parsed['project_id'] ?? null, fn (Builder $query, int $id) => $query->whereKey($id))
            ->first();
    }

    /**
     * Narrow a project query by free text, repository and/or DSN.
     *
     * @param  Builder<Project>  $query
     * @return Builder<Project>
     */
    public function filter(Builder $query, ?string $search = null, ?string $repository = null, ?string $dsn = null): Builder
    {
        if (filled($search)) {
            $search = trim($search);
            $like = '%'.$this->escapeLike($search).'%';

            $query->where(fn (Builder $query) => $query
                ->where('name', 'like', $like)
                ->orWhere('slug', 'like', $like)
                ->orWhere('repository', 'like', $like)
                ->orWhere('public_key', $this->parseDsn($search)['key'] ?? $search));
        }

        if (filled($repository)) {
            $repository = $this->normaliseRepository($repository);
            $like = $this->escapeLike($repository);

            $query->where(fn (Builder $query) => $query
                ->where('repository', $repository)
                ->orWhere('repository', 'like', '%/'.$like)
                ->orWhere('repository', 'like', '%/'.$like.'.git')
                ->orWhere('repository', 'like', '%:'.$like.'.git'));
        }

        if (filled($dsn)) {
            $parsed = $this->parseDsn($dsn);

            $query->where('public_key', $parsed['key'] ?? '')
                ->when($parsed['project_id'] ?? null, fn (Builder $query, int $id) => $query->whereKey($id));
        }

        return $query;
    }

    /**
     * Escape LIKE wildcards so "_" and "%" in names match literally.
     */
    protected function escapeLike(string $value): string
    {
        return str_replace(['\\', '%', '_'], ['\\\\', '\%', '\_'], $value);
    }

    /**
     * Reduce "https://github.com/owner/repo.git", "git@github.com:owner/repo"
     * and "owner/repo" alike to "owner/repo".
     */
    public function normaliseRepository(string $repository): string
    {
        $repository = trim($repository);
        $repository = preg_replace('#^[a-z]+://[^/]+/#i', '', $repository) ?? $repository;
        $repository = preg_replace('#^[^@/\s]+@[^:/]+:#', '', $repository) ?? $repository;
        $repository = preg_replace('#\.git$#i', '', $repository) ?? $repository;

        return trim($repository, '/');
    }

    /**
     * Pull the public key (and project id) out of a DSN, or accept a bare key.
     *
     * @return array{key?: string, project_id?: int}
     */
    public function parseDsn(string $dsn): array
    {
        $dsn = trim($dsn);

        if (preg_match('/^[0-9a-f]{32}$/i', $dsn)) {
            return ['key' => strtolower($dsn)];
        }

        $user = parse_url($dsn, PHP_URL_USER);
        $path = parse_url($dsn, PHP_URL_PATH);

        if (! is_string($user) || ! preg_match('/^[0-9a-f]{32}$/i', $user)) {
            return [];
        }

        $id = is_string($path) ? basename($path) : '';

        return array_filter([
            'key' => strtolower($user),
            'project_id' => ctype_digit($id) ? (int) $id : null,
        ]);
    }
}

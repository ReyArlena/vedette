# Vedette

Self-hosted error tracking for Laravel, compatible with the official Sentry SDK.

> Early development: expect breaking changes.

## Sending errors

In the app you want to monitor:

```bash
composer require sentry/sentry-laravel
```

Then point the SDK at Vedette using the DSN from your project page:

```env
SENTRY_LARAVEL_DSN=https://<public_key>@vedette.test/<project_id>
```

JavaScript SDKs running in a browser work too. Each project has an **Allowed origins** list (any site by default) that limits which websites may report with its DSN.

## Testing locally

Vedette reports its own errors to itself. With `APP_ENV=local`:

- Visit `/_test/errors/{type}` to throw a test error (`exception`, `nested`, `division`, `type-error`, `message`, `job`)
- Or run `php artisan vedette:test-event`

The events appear under the Vedette project in the panel at the site root.

## API

A JSON API for agents and scripts, under `/api/v1`.

Create a token on the **API tokens** page in the panel and send it as `Authorization: Bearer <token>` with `Accept: application/json`. Read only tokens can use every `GET` endpoint. Changing an issue's status needs a read and write token.

Projects are identified by their id or DSN (or just the DSN's public key).

| Endpoint | Description |
|---|---|
| `GET /api/v1/projects?dsn=&repository=` | List projects, filtered by DSN or key, or by git repository (`owner/repo` or any GitHub style URL) |
| `GET /api/v1/projects/{id or key}` | One project, with issue counts and its DSN |
| `GET /api/v1/projects/{id or key}/issues` | Its issues. Filters: `status` (`unresolved` by default, `resolved`, `ignored`, `all`), `level`, `search`, `sort` (`-last_seen` by default, `-times_seen`, `-first_seen`, ascending without the `-`) |
| `GET /api/v1/issues?project={id, key or DSN}` | The same, across all projects when `project` is left out |
| `GET /api/v1/issues/{id}` | An issue with its latest event: exceptions, app frames with source lines, request, breadcrumbs, tags and contexts |
| `GET /api/v1/issues/{id}/events` | Its events, newest first |
| `GET /api/v1/events/{id}?frames=all&raw=1` | One event. `frames=all` includes vendor frames, `raw=1` adds the payload as sent by the SDK. `details_stored` is false once an event is past the per issue limit on the Settings page |
| `PATCH /api/v1/issues/{id}` | `{"status": "resolved"}`, `"ignored"` or `"unresolved"` |

Lists are paginated (`per_page` up to 100). Every issue and project includes a link to its page in the panel. The API is not rate limited unless a limit is set on the Settings page.

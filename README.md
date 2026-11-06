# Vedette

Self-hosted error tracking for Laravel, compatible with the official Sentry SDK.

> Early development. Error ingestion and the test routes below are still being built.

## Sending errors

In the app you want to monitor:

```bash
composer require sentry/sentry-laravel
```

Then point the SDK at Vedette using the DSN from your project page:

```env
SENTRY_LARAVEL_DSN=https://<public_key>@vedette.test/<project_id>
```

## Testing locally

Vedette reports its own errors to itself. With `APP_ENV=local`:

- Visit `/_test/errors/{type}` to throw a test error (`exception`, `nested`, `division`, `type-error`, `message`, `job`)
- Or run `php artisan vedette:test-event`

The events appear under the Vedette project in the admin panel at `/admin`.

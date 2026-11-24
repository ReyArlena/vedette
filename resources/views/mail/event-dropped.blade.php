<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="color-scheme" content="light">
    <title>Event dropped in {{ $project->name }}</title>
</head>
<body style="margin: 0; padding: 24px; background: #ffffff; color: #18181b; font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Helvetica, Arial, sans-serif; font-size: 14px; line-height: 1.5;">
    <div style="max-width: 640px;">
        <p style="margin: 0 0 4px; color: #b45309; font-size: 12px; font-weight: 600; text-transform: uppercase; letter-spacing: 0.04em;">
            Event dropped in {{ $project->name }}
        </p>

        <h1 style="margin: 0 0 8px; font-size: 18px; font-weight: 600;">An error event was too large to store</h1>

        <p style="margin: 0 0 8px;">
            It was <strong>{{ $size }}</strong> and the maximum event size is <strong>{{ $limit }}</strong>, so it was not saved and will not appear in the issue list.
            @if ($othersDropped > 0)
                {{ number_format($othersDropped) }} other oversized {{ \Illuminate\Support\Str::plural('event', $othersDropped) }} from this project {{ $othersDropped === 1 ? 'was' : 'were' }} also dropped since the last notice.
            @endif
        </p>

        <p style="margin: 0 0 8px; color: #52525b;">
            Raise the limit in Settings, or send less from the app (very large local variables, request bodies or breadcrumbs are the usual cause).
        </p>

        <p style="margin: 20px 0 24px;">
            <a href="{{ $settingsUrl }}" style="display: inline-block; padding: 8px 16px; border-radius: 6px; background: #18181b; color: #ffffff; font-weight: 600; text-decoration: none;">Open settings</a>
            <a href="{{ $projectUrl }}" style="display: inline-block; margin-left: 12px; color: #2563eb;">View project</a>
        </p>

        <h2 style="margin: 0 0 6px; font-size: 13px; font-weight: 600;">What we know about it</h2>
        <table role="presentation" cellpadding="0" cellspacing="0" style="width: 100%; margin: 0 0 20px; border-collapse: collapse; font-size: 12px;">
            @foreach (['Project' => $project->name, 'Size' => $size] + $hints as $label => $value)
                <tr>
                    <td style="width: 35%; padding: 4px 12px 4px 0; border-top: 1px solid #e4e4e7; color: #71717a; vertical-align: top;">{{ $label }}</td>
                    <td style="padding: 4px 0; border-top: 1px solid #e4e4e7; font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace; vertical-align: top; word-break: break-all;">{{ $value }}</td>
                </tr>
            @endforeach
        </table>
    </div>
</body>
</html>

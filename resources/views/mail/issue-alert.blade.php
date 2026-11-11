<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="color-scheme" content="light">
    <title>{{ $kind }}: {{ $issue->title }}</title>
</head>
<body style="margin: 0; padding: 24px; background: #ffffff; color: #18181b; font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Helvetica, Arial, sans-serif; font-size: 14px; line-height: 1.5;">
    <div style="max-width: 640px;">
        <p style="margin: 0 0 4px; color: {{ $color }}; font-size: 12px; font-weight: 600; text-transform: uppercase; letter-spacing: 0.04em;">
            {{ $kind }} in {{ $issue->project->name }}
        </p>

        <h1 style="margin: 0 0 8px; font-size: 18px; font-weight: 600; word-break: break-word;">{{ $issue->title }}</h1>

        @if ($detail)
            <p style="margin: 0 0 8px; font-weight: 600;">{{ $detail }}</p>
        @endif

        @if ($issue->culprit)
            <p style="margin: 0 0 4px; color: #52525b; font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace; font-size: 12px; word-break: break-all;">{{ $issue->culprit }}</p>
        @endif

        @if ($requestUrl)
            <p style="margin: 0 0 4px; font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace; font-size: 12px; word-break: break-all;">
                @if ($requestMethod)<strong>{{ $requestMethod }}</strong> @endif
                @if ($requestLink)<a href="{{ $requestLink }}" style="color: #2563eb;">{{ $requestLink }}</a>@else{{ $requestUrl }}@endif
            </p>
        @elseif ($location)
            <p style="margin: 0 0 4px; color: #52525b; font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace; font-size: 12px; word-break: break-all;">{{ $location }}</p>
        @endif

        <p style="margin: 20px 0 24px;">
            <a href="{{ $issueUrl }}" style="display: inline-block; padding: 8px 16px; border-radius: 6px; background: #18181b; color: #ffffff; font-weight: 600; text-decoration: none;">View issue</a>
        </p>

        @foreach ($tables as $heading => $rows)
            <h2 style="margin: 0 0 6px; font-size: 13px; font-weight: 600;">{{ $heading }}</h2>
            <table role="presentation" cellpadding="0" cellspacing="0" style="width: 100%; margin: 0 0 20px; border-collapse: collapse; font-size: 12px;">
                @foreach ($rows as $key => $value)
                    <tr>
                        <td style="width: 35%; padding: 4px 12px 4px 0; border-top: 1px solid #e4e4e7; color: #71717a; vertical-align: top; word-break: break-word;">{{ $key }}</td>
                        <td style="padding: 4px 0; border-top: 1px solid #e4e4e7; font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace; vertical-align: top; word-break: break-all;">{{ $value }}</td>
                    </tr>
                @endforeach
            </table>
        @endforeach
    </div>
</body>
</html>

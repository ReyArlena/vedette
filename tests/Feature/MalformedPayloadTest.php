<?php

/*
| Malformed payloads: SDKs and anyone holding a DSN can send anything, so
| every shape of garbage must be stored, shown, emailed and served by the
| API without an error and without unescaped output.
*/

use App\Filament\Resources\Issues\IssueResource;
use App\Filament\Widgets\TopIssues;
use App\Models\Event;
use App\Models\Issue;
use App\Models\Project;
use App\Models\User;
use App\Notifications\IssueAlert;
use Illuminate\Support\Facades\Notification;
use Laravel\Sanctum\Sanctum;
use Livewire\Livewire;

function junkValue(int $depth = 0): mixed
{
    $pick = mt_rand(0, $depth > 2 ? 7 : 10);

    return match ($pick) {
        0 => null,
        1 => mt_rand(-5, 5000),
        2 => 1.5,
        3 => true,
        4 => '',
        5 => 'text <script>alert(1)</script> "quoted" \'single\' {{ blade }} @php',
        6 => str_repeat('é', 700),
        7 => 'javascript:alert(1)',
        8 => [junkValue($depth + 1), junkValue($depth + 1)],
        9 => ['a' => junkValue($depth + 1), 'values' => junkValue($depth + 1), 'frames' => junkValue($depth + 1)],
        10 => [['k', 'v'], ['k2', junkValue($depth + 1)]],
    };
}

function junkFrame(): mixed
{
    if (mt_rand(0, 5) === 0) {
        return junkValue();
    }

    return [
        'filename' => junkValue(), 'abs_path' => junkValue(), 'function' => junkValue(), 'module' => junkValue(),
        'lineno' => junkValue(), 'colno' => junkValue(), 'in_app' => junkValue(),
        'pre_context' => junkValue(), 'context_line' => junkValue(), 'post_context' => junkValue(), 'vars' => junkValue(),
    ];
}

function junkPayload(): array
{
    $exception = mt_rand(0, 3) === 0 ? junkValue() : ['values' => array_map(fn () => mt_rand(0, 4) === 0 ? junkValue() : [
        'type' => junkValue(), 'value' => junkValue(), 'mechanism' => junkValue(),
        'stacktrace' => mt_rand(0, 4) === 0 ? junkValue() : ['frames' => mt_rand(0, 4) === 0 ? junkValue() : array_map(fn () => junkFrame(), range(0, mt_rand(0, 3)))],
    ], range(0, mt_rand(0, 2)))];

    $payload = [
        'event_id' => junkValue(), 'timestamp' => mt_rand(0, 2) ? junkValue() : ['9999999999999', 'not a date', '0000-00-00', 1e40, -1, '2026-01-15T10:00:00Z'][mt_rand(0, 5)],
        'level' => junkValue(), 'platform' => junkValue(), 'environment' => junkValue(), 'release' => junkValue(),
        'transaction' => junkValue(), 'culprit' => junkValue(), 'server_name' => junkValue(), 'logger' => junkValue(),
        'message' => junkValue(), 'logentry' => junkValue(), 'fingerprint' => junkValue(),
        'exception' => $exception, 'breadcrumbs' => mt_rand(0, 1) ? junkValue() : ['values' => [junkValue(), ['timestamp' => junkValue(), 'category' => junkValue(), 'level' => junkValue(), 'message' => junkValue(), 'data' => junkValue(), 'type' => junkValue()]]],
        'request' => mt_rand(0, 1) ? junkValue() : ['url' => junkValue(), 'method' => junkValue(), 'query_string' => junkValue(), 'headers' => junkValue(), 'data' => junkValue()],
        'tags' => junkValue(), 'contexts' => mt_rand(0, 1) ? junkValue() : ['os' => junkValue(), 'runtime' => junkValue(), 'x' => junkValue()], 'user' => junkValue(),
    ];

    foreach ((array) array_rand($payload, mt_rand(1, 6)) as $drop) {
        unset($payload[$drop]);
    }

    return $payload;
}

test('malformed event payloads never break ingest, the issue page, the alert email or the api', function () {
    Notification::fake();
    $user = User::factory()->create();
    $project = Project::factory()->create();

    for ($seed = 0; $seed < 40; $seed++) {
        mt_srand($seed);
        $payload = junkPayload();
        $context = "seed {$seed}";

        $body = "{}\n".'{"type":"event"}'."\n".json_encode($payload, JSON_PARTIAL_OUTPUT_ON_ERROR);
        postEnvelope($project, $body)->assertOk();

        $event = Event::query()->latest('id')->first();
        expect($event)->not->toBeNull($context);

        $this->actingAs($user);
        $page = $this->get(IssueResource::getUrl('view', ['record' => $event->issue]).'?event='.$event->id)->assertOk();

        $mail = (string) (new IssueAlert($event->issue, event: $event))->toMail($user)->render();

        foreach ([$page->getContent(), $mail] as $html) {
            expect($html)->not->toContain('<script>alert(1)</script>', $context)
                ->and(preg_match('/href="javascript:/i', $html))->toBe(0, $context);
        }

        Sanctum::actingAs($user, ['read']);
        $this->getJson("/api/v1/issues/{$event->issue_id}")->assertOk();
        $this->getJson("/api/v1/events/{$event->id}?frames=all&raw=1")->assertOk();
        $this->getJson("/api/v1/issues/{$event->issue_id}/events")->assertOk();
    }

    // The same titles and culprits are listed in tables and widgets.
    $this->actingAs($user);

    $lists = [
        $this->get(IssueResource::getUrl('index').'?filters[status][value]=')->assertOk()->getContent(),
        Livewire::test(TopIssues::class)->html(),
    ];

    foreach ($lists as $html) {
        expect($html)->not->toContain('<script>alert(1)</script>');
    }
});

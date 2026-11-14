<?php

use App\Models\Issue;
use App\Models\User;
use App\Notifications\IssueAlert;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    config(['queue.default' => 'database']);
});

test('a queued alert for an issue deleted before sending is dropped, not failed', function () {
    $issue = Issue::factory()->create();
    User::factory()->create()->notify(new IssueAlert($issue));
    expect(DB::table('jobs')->count())->toBe(1);

    $issue->delete();
    $this->artisan('queue:work', ['connection' => 'database', '--once' => true]);

    expect(DB::table('jobs')->count())->toBe(0)
        ->and(DB::table('failed_jobs')->count())->toBe(0);
});

test('a queued alert for a deleted project is dropped too', function () {
    $issue = Issue::factory()->create();
    User::factory()->create()->notify(new IssueAlert($issue));

    $issue->project->delete();
    $this->artisan('queue:work', ['connection' => 'database', '--once' => true]);

    expect(DB::table('jobs')->count())->toBe(0)
        ->and(DB::table('failed_jobs')->count())->toBe(0);
});

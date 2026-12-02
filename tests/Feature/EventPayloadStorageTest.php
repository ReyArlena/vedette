<?php

use App\Models\Event;
use Illuminate\Support\Facades\DB;

test('a payload is stored compressed and read back unchanged', function () {
    $payload = ['message' => 'Café déjà vu', 'request' => ['url' => 'https://shop.test/a/b'], 'extra' => ['empty' => [], 'count' => 3]];

    $event = Event::factory()->create(['payload' => $payload]);
    $stored = DB::table('events')->where('id', $event->id)->value('payload');

    expect(json_validate($stored))->toBeFalse()
        ->and(json_decode(gzdecode(base64_decode($stored)), true))->toBe($payload)
        ->and($event->fresh()->payload)->toBe($payload);
});

test('a payload stored as plain json before compression is still read', function () {
    $event = Event::factory()->create();

    DB::table('events')->where('id', $event->id)->update(['payload' => '{"message":"Stored the old way"}']);

    expect($event->fresh()->payload)->toBe(['message' => 'Stored the old way']);
});

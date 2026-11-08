<?php

namespace App\Http\Controllers;

use App\Support\TestErrors;
use Illuminate\Http\JsonResponse;

/**
 * Local only routes that raise errors so Vedette can report them to itself.
 */
class TestErrorController extends Controller
{
    public function index(): JsonResponse
    {
        return response()->json(collect(TestErrors::TYPES)->map(fn (string $description, string $type): array => [
            'description' => $description,
            'url' => route('test-errors.trigger', $type),
        ])->values());
    }

    public function trigger(string $type): JsonResponse
    {
        abort_unless(array_key_exists($type, TestErrors::TYPES), 404);

        TestErrors::trigger($type);

        return response()->json(['reported' => $type]);
    }
}

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Event payloads are mostly stack traces, which compress to about a
     * tenth of their size. They are stored gzipped and base64 encoded, so
     * they are kept the same way on every database, and may be empty: an
     * event beyond the per issue limit keeps its row but loses its payload.
     */
    public function up(): void
    {
        Schema::table('events', function (Blueprint $table) {
            $table->longText('payload')->nullable()->change();
        });

        DB::table('events')->select(['id', 'payload'])->orderBy('id')->chunkById(200, function ($events): void {
            foreach ($events as $event) {
                if ($this->isPlainJson($event->payload)) {
                    DB::table('events')->where('id', $event->id)->update([
                        'payload' => base64_encode(gzencode($event->payload, 6)),
                    ]);
                }
            }
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        DB::table('events')->select(['id', 'payload'])->orderBy('id')->chunkById(200, function ($events): void {
            foreach ($events as $event) {
                if (! $this->isPlainJson($event->payload)) {
                    DB::table('events')->where('id', $event->id)->update([
                        'payload' => $event->payload === null ? '{}' : gzdecode(base64_decode($event->payload)),
                    ]);
                }
            }
        });

        Schema::table('events', function (Blueprint $table) {
            $table->json('payload')->change();
        });
    }

    protected function isPlainJson(?string $payload): bool
    {
        return $payload !== null && $payload !== '' && ($payload[0] === '{' || $payload[0] === '[');
    }
};

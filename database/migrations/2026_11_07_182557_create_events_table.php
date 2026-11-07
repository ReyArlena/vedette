<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->foreignId('issue_id')->constrained()->cascadeOnDelete();
            $table->char('event_id', 32);
            $table->string('level', 16)->default('error');
            $table->string('environment', 64)->nullable();
            $table->string('release')->nullable();
            $table->string('platform', 32)->nullable();
            $table->dateTime('occurred_at', 6)->nullable();
            $table->dateTime('received_at', 6);
            $table->json('payload');

            $table->unique(['project_id', 'event_id']);
            $table->index(['issue_id', 'received_at']);
            $table->index(['project_id', 'received_at']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('events');
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('issues', function (Blueprint $table) {
            $table->dateTime('last_alerted_at')->nullable()->after('resolved_at');
        });

        // As far as is known, existing issues last emailed when first seen.
        DB::table('issues')->update(['last_alerted_at' => DB::raw('first_seen')]);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('issues', function (Blueprint $table) {
            $table->dropColumn('last_alerted_at');
        });
    }
};

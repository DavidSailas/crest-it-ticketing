<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('meeting_spaces', function (Blueprint $table) {
            // Longest single booking in minutes (empty = no limit beyond the list of lengths).
            $table->unsignedSmallInteger('max_minutes')->nullable()->after('concurrent');
            // A gap kept free after every meeting (set-up, overruns, switching the Zoom host).
            $table->unsignedSmallInteger('buffer_minutes')->default(0)->after('max_minutes');
        });

        Schema::table('meetings', function (Blueprint $table) {
            // Set when the meeting was ended early, to free the rest of its time.
            $table->timestamp('finished_at')->nullable()->after('cancelled_at');
        });

        // With a single Zoom account, one long meeting must not take the whole day.
        DB::table('meeting_spaces')->where('type', 'zoom')->update(['max_minutes' => 120, 'buffer_minutes' => 15]);
    }

    public function down(): void
    {
        Schema::table('meetings', function (Blueprint $table) {
            $table->dropColumn('finished_at');
        });
        Schema::table('meeting_spaces', function (Blueprint $table) {
            $table->dropColumn(['max_minutes', 'buffer_minutes']);
        });
    }
};

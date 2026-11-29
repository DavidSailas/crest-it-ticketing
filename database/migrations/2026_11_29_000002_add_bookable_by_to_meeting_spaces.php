<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Who may book a room: "branch" (only staff of the room's own branch, the default) or "all" (every branch).
 * IT Support and admins can always book any room. Safe to run again.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('meeting_spaces', 'bookable_by')) {
            Schema::table('meeting_spaces', function (Blueprint $table) {
                $table->string('bookable_by', 10)->default('branch')->after('branch');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('meeting_spaces', 'bookable_by')) {
            Schema::table('meeting_spaces', function (Blueprint $table) {
                $table->dropColumn('bookable_by');
            });
        }
    }
};

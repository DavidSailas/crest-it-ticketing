<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Rooms belong to a branch, and Zoom becomes an add-on to a room.
 *
 * Written so it can be run again safely: MySQL does not roll back schema changes, so if an earlier run
 * stopped halfway, every step here first checks whether it has already been done.
 */
return new class extends Migration
{
    /** @return array<int, string> names of the indexes on a table (MySQL / MariaDB) */
    private function indexNames(string $table): array
    {
        try {
            return collect(DB::select("SHOW INDEX FROM `{$table}`"))->pluck('Key_name')->unique()->values()->all();
        } catch (\Throwable) {
            return [];
        }
    }

    public function up(): void
    {
        // Rooms belong to a branch (Cebu now, Manila and others later). Zoom has no branch: it is shared.
        if (! Schema::hasColumn('meeting_spaces', 'branch')) {
            Schema::table('meeting_spaces', function (Blueprint $table) {
                $table->string('branch', 20)->nullable()->after('type')->index();
            });
        }

        // The same room name can exist in two branches ("Board Room" in Cebu and in Manila), so the name
        // is only unique within a branch.
        $indexes = $this->indexNames('meeting_spaces');
        if (in_array('meeting_spaces_name_unique', $indexes, true)) {
            Schema::table('meeting_spaces', function (Blueprint $table) {
                $table->dropUnique('meeting_spaces_name_unique');
            });
        }
        if (! in_array('meeting_spaces_branch_name_unique', $indexes, true)) {
            Schema::table('meeting_spaces', function (Blueprint $table) {
                $table->unique(['branch', 'name'], 'meeting_spaces_branch_name_unique');
            });
        }

        // Zoom is an add-on to a room: the meeting is held in the room, and Zoom lets people in other
        // branches (or clients) join online.
        if (! Schema::hasColumn('meetings', 'with_zoom')) {
            Schema::table('meetings', function (Blueprint $table) {
                $table->boolean('with_zoom')->default(false)->after('platform');
            });
        }

        // The two rooms that exist today are the Cebu rooms.
        DB::table('meeting_spaces')->where('type', 'room')->whereNull('branch')->update(['branch' => 'CEB']);
    }

    public function down(): void
    {
        if (Schema::hasColumn('meetings', 'with_zoom')) {
            Schema::table('meetings', function (Blueprint $table) {
                $table->dropColumn('with_zoom');
            });
        }

        $indexes = $this->indexNames('meeting_spaces');
        if (in_array('meeting_spaces_branch_name_unique', $indexes, true)) {
            Schema::table('meeting_spaces', function (Blueprint $table) {
                $table->dropUnique('meeting_spaces_branch_name_unique');
            });
        }
        if (! in_array('meeting_spaces_name_unique', $indexes, true)) {
            Schema::table('meeting_spaces', function (Blueprint $table) {
                $table->unique('name');
            });
        }
        if (Schema::hasColumn('meeting_spaces', 'branch')) {
            Schema::table('meeting_spaces', function (Blueprint $table) {
                $table->dropColumn('branch');
            });
        }
    }
};

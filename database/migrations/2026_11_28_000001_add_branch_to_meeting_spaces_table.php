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
            // Which branch a ROOM is in. Stores the branch's short code ("CEB"), the same way users.location and
            // assets.location do. Empty = not tied to a branch (Zoom is online and shared by every branch).
            $table->string('branch_code', 20)->nullable()->after('type');

            // "Board Room" can exist in every branch: a name only has to be unique inside its branch.
            $table->dropUnique(['name']);
            $table->unique(['branch_code', 'name']);
        });

        // The rooms that exist today are in Cebu.
        if (DB::table('branches')->where('code', 'CEB')->exists()) {
            DB::table('meeting_spaces')->where('type', 'room')->whereNull('branch_code')->update(['branch_code' => 'CEB']);
        }
    }

    public function down(): void
    {
        Schema::table('meeting_spaces', function (Blueprint $table) {
            $table->dropUnique(['branch_code', 'name']);
            $table->dropColumn('branch_code');
            $table->unique('name');
        });
    }
};

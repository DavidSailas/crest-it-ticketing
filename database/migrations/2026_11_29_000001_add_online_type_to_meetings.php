<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * A meeting is held in a room. The online part is optional and is one of:
 *   none   in the room only
 *   zoom   our company Zoom (IT adds the link)
 *   client staff join the CLIENT's own Zoom / Google Meet / Teams from the room (the client's link is kept in join_url)
 * Safe to run again.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('meetings', 'online_type')) {
            Schema::table('meetings', function (Blueprint $table) {
                $table->string('online_type', 10)->default('none')->after('with_zoom');
            });
        }

        // Existing meetings that already use our Zoom keep working.
        DB::table('meetings')->where(fn ($q) => $q->where('with_zoom', true)->orWhere('platform', 'zoom'))->update(['online_type' => 'zoom']);
    }

    public function down(): void
    {
        if (Schema::hasColumn('meetings', 'online_type')) {
            Schema::table('meetings', function (Blueprint $table) {
                $table->dropColumn('online_type');
            });
        }
    }
};

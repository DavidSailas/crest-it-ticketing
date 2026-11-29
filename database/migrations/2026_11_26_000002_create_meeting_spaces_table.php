<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The places a meeting can happen (Zoom + rooms), and the meeting columns that point at them.
 *
 * Written so it can be run again safely: MySQL does not roll back schema changes, so if an earlier run
 * stopped halfway, every step first checks whether it was already done. It also looks up the real foreign
 * key names instead of assuming them (hosting servers do not always name them the way a local machine does).
 */
return new class extends Migration
{
    /** @return array<int, string> names of the foreign keys on meetings.<column> */
    private function foreignKeysOn(string $column): array
    {
        try {
            return collect(DB::select(
                'SELECT DISTINCT CONSTRAINT_NAME AS name FROM information_schema.KEY_COLUMN_USAGE
                 WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ? AND REFERENCED_TABLE_NAME IS NOT NULL',
                ['meetings', $column]
            ))->pluck('name')->all();
        } catch (\Throwable) {
            return [];
        }
    }

    public function up(): void
    {
        // The places a meeting can happen: Zoom, and any number of rooms an admin adds.
        if (! Schema::hasTable('meeting_spaces')) {
            Schema::create('meeting_spaces', function (Blueprint $table) {
                $table->id();
                $table->string('name', 80)->unique();
                $table->string('type', 20)->default('room');                 // zoom | room
                $table->unsignedSmallInteger('capacity')->nullable();        // seats (rooms)
                $table->unsignedSmallInteger('concurrent')->default(1);      // meetings that can run at the same time
                $table->string('location', 120)->nullable();                 // e.g. "2nd floor"
                $table->string('description', 255)->nullable();
                $table->string('color', 7)->default('#1a6b3c');
                $table->boolean('is_active')->default(true);
                $table->unsignedSmallInteger('sort_order')->default(0);
                $table->timestamps();
            });
        }

        if (DB::table('meeting_spaces')->count() === 0) {
            $now = now();
            DB::table('meeting_spaces')->insert([
                ['name' => 'Zoom', 'type' => 'zoom', 'capacity' => null, 'concurrent' => 1, 'location' => 'Online',
                    'description' => 'Online meeting on the company Zoom account.', 'color' => '#2563eb', 'is_active' => true, 'sort_order' => 1, 'created_at' => $now, 'updated_at' => $now],
                ['name' => 'Board Room', 'type' => 'room', 'capacity' => 12, 'concurrent' => 1, 'location' => null,
                    'description' => null, 'color' => '#7c3aed', 'is_active' => true, 'sort_order' => 2, 'created_at' => $now, 'updated_at' => $now],
                ['name' => 'Conference Room', 'type' => 'room', 'capacity' => 20, 'concurrent' => 1, 'location' => null,
                    'description' => null, 'color' => '#0d9488', 'is_active' => true, 'sort_order' => 3, 'created_at' => $now, 'updated_at' => $now],
            ]);
        }

        // space_id: which space the meeting is in.
        if (! Schema::hasColumn('meetings', 'space_id')) {
            Schema::table('meetings', function (Blueprint $table) {
                $table->unsignedBigInteger('space_id')->nullable()->after('ticket_id');
            });
        }
        if ($this->foreignKeysOn('space_id') === []) {
            Schema::table('meetings', function (Blueprint $table) {
                $table->foreign('space_id')->references('id')->on('meeting_spaces')->nullOnDelete();
            });
        }

        // attendees: how many people will attend.
        if (! Schema::hasColumn('meetings', 'attendees')) {
            Schema::table('meetings', function (Blueprint $table) {
                $table->unsignedSmallInteger('attendees')->nullable()->after('notes');
            });
        }

        // A meeting now starts life as a ticket nobody has accepted yet, so it has no host until IT accepts it.
        foreach ($this->foreignKeysOn('host_id') as $name) {
            DB::statement('ALTER TABLE `meetings` DROP FOREIGN KEY `'.str_replace('`', '', $name).'`');
        }
        Schema::table('meetings', function (Blueprint $table) {
            $table->unsignedBigInteger('host_id')->nullable()->change();
        });
        if ($this->foreignKeysOn('host_id') === []) {
            Schema::table('meetings', function (Blueprint $table) {
                $table->foreign('host_id')->references('id')->on('users')->nullOnDelete();
            });
        }

        // Meetings booked before this update keep working: point them at Zoom or the first room.
        $zoom = DB::table('meeting_spaces')->where('type', 'zoom')->orderBy('id')->value('id');
        $room = DB::table('meeting_spaces')->where('type', 'room')->orderBy('id')->value('id');
        DB::table('meetings')->whereNull('space_id')->where('platform', 'zoom')->update(['space_id' => $zoom]);
        DB::table('meetings')->whereNull('space_id')->where('platform', '!=', 'zoom')->update(['space_id' => $room]);
    }

    public function down(): void
    {
        foreach ($this->foreignKeysOn('space_id') as $name) {
            DB::statement('ALTER TABLE `meetings` DROP FOREIGN KEY `'.str_replace('`', '', $name).'`');
        }
        Schema::table('meetings', function (Blueprint $table) {
            $table->dropColumn(['space_id', 'attendees']);
        });
        Schema::dropIfExists('meeting_spaces');
    }
};

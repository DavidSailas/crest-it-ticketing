<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // The places a meeting can happen: Zoom, and any number of rooms an admin adds.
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

        $now = now();
        DB::table('meeting_spaces')->insert([
            ['name' => 'Zoom', 'type' => 'zoom', 'capacity' => null, 'concurrent' => 1, 'location' => 'Online',
                'description' => 'Online meeting on the company Zoom account.', 'color' => '#2563eb', 'is_active' => true, 'sort_order' => 1, 'created_at' => $now, 'updated_at' => $now],
            ['name' => 'Board Room', 'type' => 'room', 'capacity' => 12, 'concurrent' => 1, 'location' => null,
                'description' => null, 'color' => '#7c3aed', 'is_active' => true, 'sort_order' => 2, 'created_at' => $now, 'updated_at' => $now],
            ['name' => 'Conference Room', 'type' => 'room', 'capacity' => 20, 'concurrent' => 1, 'location' => null,
                'description' => null, 'color' => '#0d9488', 'is_active' => true, 'sort_order' => 3, 'created_at' => $now, 'updated_at' => $now],
        ]);

        Schema::table('meetings', function (Blueprint $table) {
            $table->foreignId('space_id')->nullable()->after('ticket_id')->constrained('meeting_spaces')->nullOnDelete();
            $table->unsignedSmallInteger('attendees')->nullable()->after('notes');
            $table->dropForeign(['host_id']);
        });

        // A meeting now starts life as a ticket nobody has accepted yet, so it has no host until IT accepts it.
        Schema::table('meetings', function (Blueprint $table) {
            $table->unsignedBigInteger('host_id')->nullable()->change();
        });
        Schema::table('meetings', function (Blueprint $table) {
            $table->foreign('host_id')->references('id')->on('users')->nullOnDelete();
        });

        // Meetings booked before this update keep working: point them at Zoom or the first room.
        $zoom = DB::table('meeting_spaces')->where('type', 'zoom')->orderBy('id')->value('id');
        $room = DB::table('meeting_spaces')->where('type', 'room')->orderBy('id')->value('id');
        DB::table('meetings')->where('platform', 'zoom')->update(['space_id' => $zoom]);
        DB::table('meetings')->where('platform', '!=', 'zoom')->update(['space_id' => $room]);
    }

    public function down(): void
    {
        Schema::table('meetings', function (Blueprint $table) {
            $table->dropForeign(['space_id']);
            $table->dropColumn(['space_id', 'attendees']);
        });
        Schema::dropIfExists('meeting_spaces');
    }
};

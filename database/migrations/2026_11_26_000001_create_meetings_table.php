<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('meetings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();   // who asked for the meeting
            $table->foreignId('host_id')->constrained('users')->cascadeOnDelete(); // the IT person / admin who will join
            $table->foreignId('ticket_id')->nullable()->constrained()->nullOnDelete();
            $table->string('subject', 120);
            $table->text('notes')->nullable();
            $table->string('platform', 20)->default('zoom');                  // zoom | in_person
            $table->dateTime('starts_at');
            $table->dateTime('ends_at');
            $table->string('status', 20)->default('pending');                 // pending | confirmed | declined | cancelled
            $table->string('join_url', 500)->nullable();                      // the Zoom link, added when IT confirms
            $table->text('decision_note')->nullable();                        // reason for a decline / cancellation
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->unsignedSmallInteger('reschedule_count')->default(0);
            $table->timestamps();

            // The conflict checks always ask "who is busy between these two times?"
            $table->index(['host_id', 'starts_at', 'ends_at']);
            $table->index(['user_id', 'starts_at']);
            $table->index('status');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('meetings');
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Images (screenshots, photos) sent inside a ticket comment. They belong to the comment,
     * not the ticket, so they appear in the conversation exactly where they were sent.
     */
    public function up(): void
    {
        if (Schema::hasTable('ticket_comment_attachments')) {
            return; // safe to run again
        }

        Schema::create('ticket_comment_attachments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('ticket_comment_id')->constrained('ticket_comments')->cascadeOnDelete();
            $table->string('path');
            $table->string('original_name');
            $table->string('mime', 120)->nullable();
            $table->unsignedBigInteger('size')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ticket_comment_attachments');
    }
};

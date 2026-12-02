<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * A person who has left the company keeps their account, tickets, comments and history,
     * but is marked as resigned. `resigned_at` holds their last working day. Resigning also
     * sets `suspended_at`, so everything that already ignores suspended accounts (sign-in,
     * assignment lists, announcements, emails) ignores them too.
     */
    public function up(): void
    {
        if (Schema::hasColumn('users', 'resigned_at')) {
            return; // safe to run again
        }

        Schema::table('users', function (Blueprint $table) {
            $table->date('resigned_at')->nullable()->after('suspended_at');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('resigned_at');
        });
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Two more ways an account can stop being active, both keeping all history:
     *  - terminated: the company ended the employment (`terminated_at` = date, optional reason).
     *  - archived:   what "Delete" now does. The account is hidden and locked, never erased.
     * Both also set `suspended_at`, so sign-in, assignment lists and emails already ignore them.
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            if (! Schema::hasColumn('users', 'terminated_at')) {
                $table->date('terminated_at')->nullable()->after('resigned_at');
            }
            if (! Schema::hasColumn('users', 'termination_reason')) {
                $table->string('termination_reason', 255)->nullable()->after('terminated_at');
            }
            if (! Schema::hasColumn('users', 'archived_at')) {
                $table->timestamp('archived_at')->nullable()->after('termination_reason');
            }
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['terminated_at', 'termination_reason', 'archived_at']);
        });
    }
};

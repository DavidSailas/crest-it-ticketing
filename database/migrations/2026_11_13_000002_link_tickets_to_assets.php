<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Which device a ticket is about (e.g. the printer being repaired by a vendor).
     *  - asset_id            : the device. Optional; the asset is kept even if the ticket is closed.
     *  - asset_marked_repair : true when THIS ticket is the one that put the device In Repair, so the
     *                          system only ever puts back what it changed itself.
     */
    public function up(): void
    {
        Schema::table('tickets', function (Blueprint $table) {
            if (! Schema::hasColumn('tickets', 'asset_id')) {
                $table->foreignId('asset_id')->nullable()->constrained('assets')->nullOnDelete();
            }
            if (! Schema::hasColumn('tickets', 'asset_marked_repair')) {
                $table->boolean('asset_marked_repair')->default(false);
            }
        });
    }

    public function down(): void
    {
        Schema::table('tickets', function (Blueprint $table) {
            if (Schema::hasColumn('tickets', 'asset_id')) {
                $table->dropConstrainedForeignId('asset_id');
            }
            if (Schema::hasColumn('tickets', 'asset_marked_repair')) {
                $table->dropColumn('asset_marked_repair');
            }
        });
    }
};

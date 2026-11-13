<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The resolution clock stops while a ticket is Pending User, Pending Backend or Awaiting Vendor.
     *  - paused_at      : set while the clock is stopped, null while it is running.
     *  - paused_seconds : total time the ticket has spent paused so far (closed-off pauses only).
     * Resolution time = (resolved_at - created_at) - paused_seconds.
     */
    public function up(): void
    {
        Schema::table('tickets', function (Blueprint $table) {
            if (! Schema::hasColumn('tickets', 'paused_at')) {
                $table->timestamp('paused_at')->nullable();
            }
            if (! Schema::hasColumn('tickets', 'paused_seconds')) {
                $table->unsignedBigInteger('paused_seconds')->default(0);
            }
        });

        // Tickets that are sitting in a paused status right now: start their pause from the best date we have.
        DB::table('tickets')
            ->whereIn('status', ['pending', 'pending_backend', 'pending_vendor'])
            ->whereNull('paused_at')
            ->update(['paused_at' => DB::raw('COALESCE(updated_at, created_at)')]);
    }

    public function down(): void
    {
        Schema::table('tickets', function (Blueprint $table) {
            $drop = array_values(array_filter(
                ['paused_at', 'paused_seconds'],
                fn ($column) => Schema::hasColumn('tickets', $column)
            ));

            if ($drop) {
                $table->dropColumn($drop);
            }
        });
    }
};

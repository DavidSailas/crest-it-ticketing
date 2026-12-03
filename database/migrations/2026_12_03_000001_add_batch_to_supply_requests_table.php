<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * One request can now ask for several items at once (for example all four printer inks).
     * Every item of such a request is its own row, tied together by `batch_id`, and the whole
     * set shares ONE approval and ONE ticket. That is why a ticket may now own several rows,
     * so the "one row per ticket" unique index is replaced by a normal index.
     *
     * Safe to run again after a partial failure.
     */
    public function up(): void
    {
        if (! Schema::hasColumn('supply_requests', 'batch_id')) {
            Schema::table('supply_requests', function (Blueprint $table) {
                $table->string('batch_id', 36)->nullable()->after('id')->index();
            });
        }

        $indexes = collect(Schema::getIndexes('supply_requests'));

        // Make sure ticket_id keeps a plain index (the foreign key needs one) BEFORE the unique one goes.
        $hasPlain = $indexes->contains(fn ($i) => $i['columns'] === ['ticket_id'] && ! $i['unique'] && ! $i['primary']);
        if (! $hasPlain) {
            Schema::table('supply_requests', function (Blueprint $table) {
                $table->index('ticket_id', 'supply_requests_ticket_id_index');
            });
        }

        foreach ($indexes as $index) {
            if ($index['columns'] === ['ticket_id'] && $index['unique'] && ! $index['primary']) {
                Schema::table('supply_requests', function (Blueprint $table) use ($index) {
                    $table->dropUnique($index['name']);
                });
            }
        }
    }

    public function down(): void
    {
        // Rows that share a ticket cannot be made unique again, so only the batch marker is removed.
        if (Schema::hasColumn('supply_requests', 'batch_id')) {
            Schema::table('supply_requests', function (Blueprint $table) {
                $table->dropColumn('batch_id');
            });
        }
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The gifts of a stream: `session` = the diamonds the gifts of THIS broadcast added (starts over when it ends), `diamonds` = every gift the stream
 * ever received (rooms.session and rooms.target_lifetime_diamonds before). A separate migration, because the table's create migration has already run on
 * servers that carry the stream table.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('f_live__streams')) {
            return;
        }

        foreach (['session', 'diamonds'] as $column) {
            if (! Schema::hasColumn('f_live__streams', $column)) {
                Schema::table('f_live__streams', fn (Blueprint $t) => $t->unsignedBigInteger($column)->default(0));
            }
        }
    }

    public function down(): void
    {
        foreach (['session', 'diamonds'] as $column) {
            if (Schema::hasColumn('f_live__streams', $column)) {
                Schema::table('f_live__streams', fn (Blueprint $t) => $t->dropColumn($column));
            }
        }
    }
};

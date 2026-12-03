<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * #607: when the user last put the pack on (WearService writes it). updated_at moves for any edit
 * of the row, so it cannot say which of two worn packs was worn last; this can. NULL on every
 * existing row: the readers fall back to updated_at for those (COALESCE(worn_at, updated_at)).
 * Additive and nullable, no data touched, nothing converted.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('packs', 'worn_at')) {
            Schema::table('packs', function (Blueprint $table) {
                $table->timestamp('worn_at', 3)->nullable();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('packs', 'worn_at')) {
            Schema::table('packs', function (Blueprint $table) {
                $table->dropColumn('worn_at');
            });
        }
    }
};

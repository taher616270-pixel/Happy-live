<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Owner 2026-11-15: no reason is asked for a charge; the panel's admin may leave ONE note, in one language, seen by panel users only.
 * `charges.reason_en` / `reason_ar` become `charges.admin_note`: the note is copied first (the Arabic one, the English one when the Arabic is
 * empty) and the two old columns go only after the copy. A second run does nothing. The original migration is not touched.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('charges')) {
            return;
        }

        if (! Schema::hasColumn('charges', 'admin_note')) {
            Schema::table('charges', function (Blueprint $table) {
                $table->longText('admin_note')->nullable();
            });
        }

        $old = array_values(array_filter(['reason_ar', 'reason_en'], fn ($c) => Schema::hasColumn('charges', $c)));
        if ($old === []) {
            return;
        }

        if (count($old) === 2) {
            DB::statement("UPDATE charges SET admin_note = COALESCE(NULLIF(reason_ar, ''), NULLIF(reason_en, '')) WHERE admin_note IS NULL");
        } elseif ($old === ['reason_ar']) {
            DB::statement("UPDATE charges SET admin_note = NULLIF(reason_ar, '') WHERE admin_note IS NULL");
        } else {
            DB::statement("UPDATE charges SET admin_note = NULLIF(reason_en, '') WHERE admin_note IS NULL");
        }

        if (Schema::hasColumn('charges', 'reason_ar')) {
            Schema::table('charges', function (Blueprint $table) {
                $table->dropColumn('reason_ar');
            });
        }
        if (Schema::hasColumn('charges', 'reason_en')) {
            Schema::table('charges', function (Blueprint $table) {
                $table->dropColumn('reason_en');
            });
        }
    }

    public function down(): void
    {
        // nothing: the note is kept; the two per-language columns are not brought back
    }
};

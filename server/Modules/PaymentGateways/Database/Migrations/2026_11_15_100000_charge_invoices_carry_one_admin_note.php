<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Owner 2026-11-15: one admin note instead of a reason per language. `charge_invoices.reason_en` / `reason_ar` become `admin_note`: copied first
 * (the Arabic one, the English one when the Arabic is empty), dropped after the copy. A second run does nothing; the original migration is not touched.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('charge_invoices')) {
            return;
        }

        if (! Schema::hasColumn('charge_invoices', 'admin_note')) {
            Schema::table('charge_invoices', function (Blueprint $table) {
                $table->longText('admin_note')->nullable();
            });
        }

        $old = array_values(array_filter(['reason_ar', 'reason_en'], fn ($c) => Schema::hasColumn('charge_invoices', $c)));
        if ($old === []) {
            return;
        }

        if (count($old) === 2) {
            DB::statement("UPDATE charge_invoices SET admin_note = COALESCE(NULLIF(reason_ar, ''), NULLIF(reason_en, '')) WHERE admin_note IS NULL");
        } elseif ($old === ['reason_ar']) {
            DB::statement("UPDATE charge_invoices SET admin_note = NULLIF(reason_ar, '') WHERE admin_note IS NULL");
        } else {
            DB::statement("UPDATE charge_invoices SET admin_note = NULLIF(reason_en, '') WHERE admin_note IS NULL");
        }

        if (Schema::hasColumn('charge_invoices', 'reason_ar')) {
            Schema::table('charge_invoices', function (Blueprint $table) {
                $table->dropColumn('reason_ar');
            });
        }
        if (Schema::hasColumn('charge_invoices', 'reason_en')) {
            Schema::table('charge_invoices', function (Blueprint $table) {
                $table->dropColumn('reason_en');
            });
        }
    }

    public function down(): void
    {
        // nothing: the note is kept; the two per-language columns are not brought back
    }
};

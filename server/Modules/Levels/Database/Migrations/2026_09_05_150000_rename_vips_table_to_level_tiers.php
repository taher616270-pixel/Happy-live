<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

/**
 * `vips` never held VIP data — it holds the level ladder (star/gold/
 * charisma/charge tiers: type, level, exp, di, co, img, name_en, name_ar).
 * The real VIP feature lives in users_vips / vip_privileges / vip_prev /
 * vip_auth / o_vips. Renaming so the table carries its real name.
 *
 * Lives on 4 client databases in unknown migration state — tolerate the
 * old name present, the new name already present (already renamed), or
 * both (never happens under a plain RENAME, kept as a no-op guard anyway).
 *
 * Columns are untouched. This is a name change only.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('vips') && !Schema::hasTable('level_tiers')) {
            Schema::rename('vips', 'level_tiers');
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('level_tiers') && !Schema::hasTable('vips')) {
            Schema::rename('level_tiers', 'vips');
        }
    }
};

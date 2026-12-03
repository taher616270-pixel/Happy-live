<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * Owner, 2026-11-06: home_carousels.owner_id is dropped. The panel never wrote it, the answer of the API no longer carries it and the app
 * reads it with a default of 0. The rows that hold a value (not null, not 0) are copied first, id + owner_id, to home_carousels_backup_20261106,
 * and the column goes only when every one of them is in the backup with the same value; if not, the column stays, a warning is logged and
 * the next run tries again. A server without the column (or the table) has nothing to do, and a second run finds nothing to do.
 */
return new class extends Migration
{
    private const BACKUP = 'home_carousels_backup_20261106';

    public function up(): void
    {
        if (! Schema::hasTable('home_carousels') || ! Schema::hasColumn('home_carousels', 'owner_id')) {
            return;
        }

        $held = fn () => DB::table('home_carousels')->whereNotNull('owner_id')->where('owner_id', '<>', 0);

        if ($held()->exists()) {
            if (! Schema::hasTable(self::BACKUP)) {
                Schema::create(self::BACKUP, function (Blueprint $table) {
                    $table->unsignedBigInteger('id')->primary();
                    $table->unsignedBigInteger('owner_id')->nullable();
                });
            }
            $held()->orderBy('id')->select('id', 'owner_id')->get()->chunk(500)
                ->each(fn ($rows) => DB::table('home_carousels_backup_20261106')->insertOrIgnore($rows->map(fn ($r) => (array) $r)->all()));

            $copied = DB::table('home_carousels as h')->join(self::BACKUP . ' as b', fn ($j) => $j->on('b.id', '=', 'h.id')->on('b.owner_id', '=', 'h.owner_id'))
                ->whereNotNull('h.owner_id')->where('h.owner_id', '<>', 0)->count();
            if ($copied !== $held()->count()) {
                Log::warning('banners: home_carousels.owner_id kept, its values are not all in ' . self::BACKUP);

                return;
            }
        }

        Schema::table('home_carousels', fn (Blueprint $table) => $table->dropColumn('owner_id'));
    }

    /** the column comes back empty, as the 2023 migration made it (its values, when there were any, are in the backup table) */
    public function down(): void
    {
        if (Schema::hasTable('home_carousels') && ! Schema::hasColumn('home_carousels', 'owner_id')) {
            Schema::table('home_carousels', fn (Blueprint $table) => $table->unsignedInteger('owner_id')->nullable());
        }
    }
};

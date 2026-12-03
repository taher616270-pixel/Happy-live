<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * The wares half of 2026_08_19_120000_add_unique_special_id_to_users_and_wares, for a server whose base ran that migration before the bag
 * (and its wares table) was installed: duplicate type-25 values are cleaned (lowest id wins), then the STORED generated column that projects
 * `value` for special-id items only (type = 25) and the unique index on it are added. On a server that already has them (every server that
 * had the bag when the base migration ran) it changes nothing.
 */
return new class extends Migration
{
    private const COLUMN = 'special_id_value';

    private const UNIQUE = 'wares_special_id_value_unique';

    public function up(): void
    {
        if (! Schema::hasTable('wares')) {
            return;
        }

        $duplicates = DB::table('wares')->select('value')->where('type', 25)->whereNotNull('value')->groupBy('value')->havingRaw('COUNT(*) > 1')->pluck('value');
        foreach ($duplicates as $value) {
            $keepId = DB::table('wares')->where('type', 25)->where('value', $value)->min('id');
            $cleared = DB::table('wares')->where('type', 25)->where('value', $value)->where('id', '!=', $keepId)->pluck('id');
            DB::table('wares')->whereIn('id', $cleared)->update(['value' => null]);
            Log::warning('[migration wares special_id unique] duplicate wares.value cleaned', ['value' => $value, 'kept_ware_id' => $keepId, 'nulled_ware_ids' => $cleared->all()]);
        }

        if (! Schema::hasColumn('wares', self::COLUMN)) {
            DB::statement('ALTER TABLE wares ADD COLUMN special_id_value VARCHAR(255) GENERATED ALWAYS AS (IF(`type` = 25, `value`, NULL)) STORED');
        }

        $exists = DB::select('SELECT 1 FROM information_schema.statistics WHERE table_schema = ? AND table_name = ? AND index_name = ? LIMIT 1', [DB::getDatabaseName(), 'wares', self::UNIQUE]);
        if ($exists === []) {
            Schema::table('wares', function ($table) {
                $table->unique(self::COLUMN, self::UNIQUE);
            });
        }
    }

    /** nothing to undo: the column and the key belong to the table, which the bag's own create migration removes */
    public function down(): void
    {
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Some original migrations of the base also altered a table of a feature. They moved into that feature's module (same name, same
 * bytes), so a base without the feature no longer runs them - and their base part went with them:
 *
 *   2025_08_13_105827  coin_logs.user_type, user_coin_logs.user_type   (the coin ledger writes it: UserCoinLog::$fillable)
 *   2025_06_29_131626  profiles.image_size
 *   2026_05_05_084856  profiles.avatar_thumb / avatar_medium / avatar_large   (OptimizeMediaJob writes them)
 *   2025_08_31_122929  packs.receive_type   (SeatsCard / AutoReceiveType read it)
 *
 * This puts each of them back for a server that never ran the originals. On every server that did, the column is there and
 * nothing happens. Nothing is dropped, ever (down() is empty: the originals own the columns).
 */
/**
 * The part of the base migration 2026_10_21_100000_ensure_the_base_columns_the_moved_migrations_added.php that is this feature's: its tables only, the same code and the same guards
 * (a table, a column or an index that is not there is skipped, so a server that already ran the original is left as it is).
 */
return new class extends Migration
{
    private const COLUMNS = [
        'user_coin_logs' => ['user_type' => 'string'],
    ];

    public function up(): void
    {
        foreach (self::COLUMNS as $table => $columns) {
            if (! Schema::hasTable($table)) {
                continue;
            }
            foreach ($columns as $column => $type) {
                if (Schema::hasColumn($table, $column)) {
                    continue;
                }
                Schema::table($table, function (Blueprint $t) use ($column, $type) {
                    $type === 'integer' ? $t->integer($column)->nullable() : $t->string($column)->nullable();
                });
            }
        }
    }

    public function down(): void
    {
        // the original migrations own these columns
    }
};

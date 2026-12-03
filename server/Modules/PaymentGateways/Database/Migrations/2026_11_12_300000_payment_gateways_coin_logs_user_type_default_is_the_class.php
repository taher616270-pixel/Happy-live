<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * coin_logs.user_type: the buyer's class. The migration that gave the column its default (2025_09_09_104001) wrote `->default('App\\Models\\User')`, and the schema builder
 * does not escape a backslash in a default, so MySQL read `\M` and `\U` as M and U and stored the default `AppModelsUser`: a row written without a buyer type got a class
 * that is nobody's. This puts it right:
 *
 *  - the default becomes the class, with the backslashes doubled in the SQL text (only where a default is set and it is not already the class: a column that has none, as
 *    on a database built fresh, is left as it is - a writer that writes no type (the Stripe purchase does not) takes the default, and the readers take no type as a user's).
 *    The default is put right BEFORE the rows, so a row written while the batches run already takes the class. Only the default changes (the type and the NULL rule stay),
 *    which MySQL does without touching a row;
 *  - the rows whose type is the broken `AppModelsUser` become the class. Their ids and the old value are copied first to f_payment_gateways__coin_log_type_backup (id 0 keeps the
 *    old default), and down() puts the rows and the default back from the copy. The copy is kept (nothing is dropped).
 *
 * There is no index on the type, so a plain UPDATE would scan and lock the biggest money table while the deploy runs. Like 2026_10_29_000000 on the same table, each pass first
 * asks, without a lock, which ids hold the broken value (nothing: skip), then copies and rewrites them by primary-key batches of CHUNK under a short lock wait (the metadata lock
 * and the row lock alike), so only a small range is locked at a time. Nothing counts the rows. Safe to run again, also after a partial run. The statements are plain strings
 * (the SQL of a migration is read, never built).
 */
return new class extends Migration
{
    private const BROKEN = 'AppModelsUser';

    /** the buyer's class as the plain text the column holds (data, not a class reference) */
    private const USER_CLASS = 'App\\Models\\User';

    private const CHUNK = 5000;

    private const LOCK_WAIT_SECONDS = 5;

    public function up(): void
    {
        if (! Schema::hasTable('coin_logs') || ! Schema::hasColumn('coin_logs', 'user_type')) {
            return;
        }
        $class = self::USER_CLASS;
        $default = $this->default();
        $wrongDefault = $default !== null && $default !== $class;
        $first = $this->broken(0);
        if (! $wrongDefault && $first === []) {
            return;
        }

        $previous = $this->waits();
        $this->setWaits(self::LOCK_WAIT_SECONDS, self::LOCK_WAIT_SECONDS);

        try {
            DB::statement('CREATE TABLE IF NOT EXISTS `f_payment_gateways__coin_log_type_backup` (`id` bigint unsigned NOT NULL, `user_type` varchar(255) NULL DEFAULT NULL, `old_default` varchar(255) NULL DEFAULT NULL, PRIMARY KEY (`id`)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');
            if ($wrongDefault) {
                DB::table('f_payment_gateways__coin_log_type_backup')->insertOrIgnore(['id' => 0, 'user_type' => null, 'old_default' => $default]);
                // the default first: from here a row written without a type takes the class, and the rows below are the ones written before
                DB::statement('ALTER TABLE `coin_logs` ALTER COLUMN `user_type` SET DEFAULT \'App\\\\Models\\\\User\'');
            }

            $ids = $first;
            while ($ids !== []) {
                DB::table('f_payment_gateways__coin_log_type_backup')->insertOrIgnore(array_map(fn (int $id) => ['id' => $id, 'user_type' => self::BROKEN, 'old_default' => null], $ids));
                DB::table('coin_logs')->whereIn('id', $ids)->where('user_type', self::BROKEN)->update(['user_type' => $class]);
                $ids = $this->broken((int) end($ids));
            }
        } finally {
            $this->setWaits($previous[0], $previous[1]);
        }
    }

    public function down(): void
    {
        if (! Schema::hasTable('f_payment_gateways__coin_log_type_backup') || ! Schema::hasTable('coin_logs') || ! Schema::hasColumn('coin_logs', 'user_type')) {
            return;
        }
        $previous = $this->waits();
        $this->setWaits(self::LOCK_WAIT_SECONDS, self::LOCK_WAIT_SECONDS);

        try {
            $from = 0;
            while (true) {
                $ids = DB::table('f_payment_gateways__coin_log_type_backup')->where('id', '>', $from)->orderBy('id')->limit(self::CHUNK)->pluck('id')->map(fn ($id) => (int) $id)->all();
                if ($ids === []) {
                    break;
                }
                DB::table('coin_logs')->whereIn('id', $ids)->where('user_type', self::USER_CLASS)->update(['user_type' => self::BROKEN]);
                $from = (int) end($ids);
            }

            // the default the repair replaced is the one it found: the broken one (the copy keeps it in its row 0)
            if (DB::table('f_payment_gateways__coin_log_type_backup')->where('id', 0)->value('old_default') === self::BROKEN) {
                DB::statement('ALTER TABLE `coin_logs` ALTER COLUMN `user_type` SET DEFAULT \'AppModelsUser\'');
            }
        } finally {
            $this->setWaits($previous[0], $previous[1]);
        }
    }

    /** the two waits of the session: a metadata lock (lock_wait_timeout) and a row lock (innodb_lock_wait_timeout) @return array{0: int, 1: int} */
    private function waits(): array
    {
        $row = DB::selectOne('SELECT /*+ MAX_EXECUTION_TIME(10000) */ @@SESSION.lock_wait_timeout AS m, @@SESSION.innodb_lock_wait_timeout AS r');

        return [(int) $row->m, (int) $row->r];
    }

    private function setWaits(int $metadata, int $row): void
    {
        DB::statement('SET SESSION lock_wait_timeout = ?', [$metadata]);
        DB::statement('SET SESSION innodb_lock_wait_timeout = ?', [$row]);
    }

    /** the ids after $from that hold the broken value, no lock, at most CHUNK of them @return list<int> */
    private function broken(int $from): array
    {
        return DB::table('coin_logs')->where('id', '>', $from)->where('user_type', self::BROKEN)->orderBy('id')->limit(self::CHUNK)->pluck('id')->map(fn ($id) => (int) $id)->all();
    }

    private function default(): ?string
    {
        $row = DB::selectOne("SELECT /*+ MAX_EXECUTION_TIME(10000) */ COLUMN_DEFAULT AS d FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'coin_logs' AND COLUMN_NAME = 'user_type'");

        return $row->d === null ? null : (string) $row->d;
    }
};

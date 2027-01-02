<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * unit_target_accruals keeps a 16-byte digest instead of a 64-character key.
 *
 * WHY IT MATTERS AT THIS TABLE AND NOWHERE ELSE. This is the one table of the unit engine that grows with GIFTS RECEIVED rather than with units
 * paid or switches
 * flipped - one row per gift per host. Measured at roughly 165 bytes a row with
 * its indexes, an install taking a million gifts a day writes about 60 GB a
 * year. A VARCHAR(64) key in utf8mb4 is up to 256 bytes in the row and again in
 * the unique index; sixteen binary bytes are sixteen bytes in both, and a
 * 128-bit digest collides at a rate nobody will ever observe.
 *
 * FRESH INSTALLS NEVER COME HERE. 2026_09_18_110000 now creates the table in
 * its final shape, so this runs only on the databases that took the earlier
 * one, and returns at the first guard everywhere else.
 *
 * THE ORDER IS THE WHOLE POINT. The first
 * version dropped the old unique, dropped the old column, and only then made
 * the digest NOT NULL - so a row written by an app instance that had not been
 * restarted yet (its digest NULL, because the old code only wrote accrual_key)
 * landed between the backfill and the MODIFY, the MODIFY failed on 1265 under
 * our strict sql_mode, and the table was left WITH NO UNIQUE INDEX AT ALL and
 * no way back: re-running returned early on a column-exists guard and recorded
 * the migration as applied. An accruals table without that index counts every
 * redelivered gift twice, silently.
 *
 * So: the new unique goes on FIRST and the old one comes off LAST, the backfill
 * is chunked and repeated until nothing is left to do, and the re-entry guard
 * asks whether the FINAL STATE has been reached - not whether one column
 * happens to exist.
 *
 * ONLINE WHERE THE SERVER ALLOWS IT. Every ALTER states ALGORITHM=INPLACE,
 * LOCK=NONE and falls back to a plain ALTER when the server refuses that
 * combination, so an operator gets a slow rebuild only where there is no other
 * option - never a silent table copy while the gift path waits on it. The
 * session's lock_wait_timeout is bounded for the same reason 2026_09_17_230000
 * bounds it: waiting behind a long transaction queues every later query on the
 * table, and the default is a year.
 */
return new class extends Migration
{
    private const TABLE = 'unit_target_accruals';

    /** The name the old VARCHAR key's unique carried. */
    private const OLD_INDEX = 'uq_unit_target_accruals_key';

    /** The digest's own name. MySQL 5.7 cannot rename an index, so it keeps this one. */
    private const NEW_INDEX = 'uq_unit_target_accruals_digest';

    private const CHUNK = 2000;

    private const LOCK_WAIT_SECONDS = 10;

    public function up(): void
    {
        if (! Schema::hasTable(self::TABLE)) {
            return;
        }

        // THE FINAL STATE, not a column. See the class comment: a guard that
        // asks "does accrual_digest exist" records success for a table stranded
        // half way with no unique index.
        if ($this->isConverted()) {
            return;
        }

        $this->withBoundedLockWait(function () {
            if (! Schema::hasColumn(self::TABLE, 'accrual_digest')) {
                // Appended, not positioned: AFTER forces a rebuild on some
                // servers where a plain add is instant.
                $this->alter('ADD COLUMN `accrual_digest` BINARY(16) NULL');
            }

            // Chunked and repeated: one unbounded UPDATE over the biggest table of the unit engine holds row locks and fills the
            // binlog while every gift
            // waits behind it.
            if (Schema::hasColumn(self::TABLE, 'accrual_key')) {
                $this->backfillDigests();
            }

            // FIRST, while the old one is still there and still enforcing. A
            // unique index tolerates repeated NULLs, so a row an un-restarted
            // instance writes without a digest does not collide - it simply
            // stays unconverted, and the loop below refuses to go further.
            if (! $this->indexExists(self::NEW_INDEX)) {
                $this->alter('ADD UNIQUE INDEX `' . self::NEW_INDEX . '` (`accrual_digest`)');
            }

            if (! $this->indexExists('idx_unit_target_accruals_created')) {
                // The pruner's read. Without it the nightly delete scans.
                $this->alter('ADD INDEX `idx_unit_target_accruals_created` (`created_at`)');
            }

            // Everything below removes the old shape, and none of it may happen
            // while a single row still lacks a digest - that row is the one the
            // NOT NULL would fail on, and by then the old unique would be gone.
            //
            // GUARDED ON THE COLUMN, because backfillDigests() READS accrual_key
            // and the branch that gets here may have dropped it already - a
            // database that died on the first version's MODIFY reaches this with
            // the column gone, and the unguarded call answered `1054 Unknown
            // column`, on every re-run, for ever: `migrate` never completed
            // again on that client and every later migration behind it was
            // blocked.
            if ($this->rowsWithoutADigest() > 0 && Schema::hasColumn(self::TABLE, 'accrual_key')) {
                $this->backfillDigests();
            }

            if ($this->rowsWithoutADigest() > 0) {
                // An app instance is still writing the old column. Leave the
                // table in a state that is CORRECT AND GUARDED - both uniques
                // present, both columns present - and say so. Re-running after
                // the deploy finishes the job.
                // Two different situations, one refusal, and the message has to
                // tell them apart: either an instance is still writing the old
                // column (wait for the deploy), or the column is gone and those
                // rows can no longer be digested at all (they have to be looked
                // at by a person - each one is a receipt, and deleting it lets a
                // redelivered gift be counted twice).
                $ids = DB::table(self::TABLE)->whereNull('accrual_digest')->orderBy('id')->limit(20)->pluck('id')->all();

                throw new RuntimeException(sprintf(
                    'unit_target_accruals has %d row(s) with no accrual_digest and %s. Nothing was removed and '
                    . 'the table is still guarded by a unique index. %s First ids: %s',
                    $this->rowsWithoutADigest(),
                    Schema::hasColumn(self::TABLE, 'accrual_key')
                        ? 'accrual_key is still present, so an app instance is still writing the old key'
                        : 'accrual_key is ALREADY GONE, so they cannot be digested from anything',
                    Schema::hasColumn(self::TABLE, 'accrual_key')
                        ? 'Re-run this migration once every instance is on the new code.'
                        : 'These rows must be resolved by hand: each is an exactly-once receipt, and deleting '
                            . 'one lets a redelivered gift be counted twice.',
                    implode(',', $ids)
                ));
            }

            if ($this->indexExists(self::OLD_INDEX)) {
                $this->alter('DROP INDEX `' . self::OLD_INDEX . '`');
            }

            if (Schema::hasColumn(self::TABLE, 'accrual_key')) {
                $this->alter('DROP COLUMN `accrual_key`');
            }

            $this->alter('MODIFY `accrual_digest` BINARY(16) NOT NULL');
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable(self::TABLE) || ! Schema::hasColumn(self::TABLE, 'accrual_digest')) {
            return;
        }

        $this->withBoundedLockWait(function () {
            // The key itself cannot be recovered from its digest, so down()
            // gives back a column of the right shape holding the digest's hex -
            // still unique, still an exact-once check, just wider.
            if (! Schema::hasColumn(self::TABLE, 'accrual_key')) {
                $this->alter('ADD COLUMN `accrual_key` VARCHAR(64) NULL');
                DB::statement('UPDATE `' . self::TABLE . '` SET `accrual_key` = HEX(`accrual_digest`)');
                $this->alter('MODIFY `accrual_key` VARCHAR(64) NOT NULL');
            }

            if (! $this->indexExists(self::OLD_INDEX)) {
                $this->alter('ADD UNIQUE INDEX `' . self::OLD_INDEX . '` (`accrual_key`)');
            }

            if ($this->indexExists(self::NEW_INDEX)) {
                $this->alter('DROP INDEX `' . self::NEW_INDEX . '`');
            }

            if (Schema::hasColumn(self::TABLE, 'accrual_digest')) {
                $this->alter('DROP COLUMN `accrual_digest`');
            }
        });
    }

    /** The end state: the digest is unique, NOT NULL, and the old column is gone. */
    private function isConverted(): bool
    {
        return $this->indexExists(self::NEW_INDEX)
            && ! Schema::hasColumn(self::TABLE, 'accrual_key')
            && ! $this->indexExists(self::OLD_INDEX)
            && $this->digestIsNotNullable();
    }

    private function digestIsNotNullable(): bool
    {
        $column = DB::table('information_schema.columns')
            ->selectRaw('IS_NULLABLE AS is_nullable')
            ->where('table_schema', DB::getDatabaseName())
            ->where('table_name', self::TABLE)
            ->where('column_name', 'accrual_digest')
            ->value('is_nullable');

        return $column === 'NO';
    }

    /**
     * Exactly Modules\Targets\Entities\UnitTargetAccrual::digestFor(): the first 16 bytes -
     * 32 hex characters - of SHA-256 over the same string. If the two ever
     * disagree, every receipt written before this stops matching its own job.
     */
    private function backfillDigests(): void
    {
        do {
            $done = DB::update(
                'UPDATE `' . self::TABLE . '` SET `accrual_digest` = UNHEX(LEFT(SHA2(`accrual_key`, 256), 32))'
                . ' WHERE `accrual_digest` IS NULL LIMIT ' . self::CHUNK
            );

            if ($done > 0) {
                // Let the gift path through between chunks.
                usleep(50000);
            }
        } while ($done > 0);
    }

    private function rowsWithoutADigest(): int
    {
        return (int) DB::table(self::TABLE)->whereNull('accrual_digest')->count();
    }

    /**
     * ALTER, online if the server will take it. INPLACE/LOCK=NONE is stated
     * rather than hoped for, so a server that would silently copy the table
     * refuses instead - and only then is the plain form used, deliberately.
     */
    private function alter(string $change): void
    {
        try {
            DB::statement('ALTER TABLE `' . self::TABLE . '` ' . $change . ', ALGORITHM=INPLACE, LOCK=NONE');
        } catch (\Throwable) {
            DB::statement('ALTER TABLE `' . self::TABLE . '` ' . $change);
        }
    }

    private function withBoundedLockWait(callable $work): void
    {
        $previous = (int) DB::selectOne('SELECT @@SESSION.lock_wait_timeout AS v')->v;
        DB::statement('SET SESSION lock_wait_timeout = ' . self::LOCK_WAIT_SECONDS);

        try {
            $work();
        } finally {
            DB::statement('SET SESSION lock_wait_timeout = ' . $previous);
        }
    }

    private function indexExists(string $index): bool
    {
        return DB::table('information_schema.statistics')
            ->where('table_schema', DB::getDatabaseName())
            ->where('table_name', self::TABLE)
            ->where('index_name', $index)
            ->exists();
    }
};

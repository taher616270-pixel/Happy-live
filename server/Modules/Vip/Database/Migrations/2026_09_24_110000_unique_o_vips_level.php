<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Fifth adversarial review, 2026-09-24 (HIGH-3): OVip::wares() matches by
 * LEVEL, not id ($this->hasMany(Ware::class, 'level', 'level')) - deleting
 * one VIP level was pulling in and deleting every ware whose level happened
 * to equal another level's row (measured: deleting VIP A deleted VIP B's
 * ware, both sharing one level number). o_vips.level was never actually
 * unique in the schema - only in OVipController::form()'s
 * Rule::unique('o_vips', 'level'), which guards the admin form and nothing
 * else (an import, a seeder, an API write, `tinker` - anything bypassing
 * that one controller could still create the collision this migration closes
 * for good). Read (not assumed from the original migration): `level` is a
 * plain nullable `int`, no existing index besides the primary key, confirmed
 * identical on the local test schema and on a client. A UNIQUE index still lets
 * NULL repeat (standard SQL), so unset levels are unaffected.
 *
 * Measured 2026-09-24 on all five environments (the demo and
 * four clients): zero duplicate o_vips.level values. Not run on production - queued
 * with 2026_09_24_010000/020000/100000, same deploy batch.
 *
 * Same device as 2026_09_17_230000 / 2026_09_24_010000: plain index, online
 * DDL (ALGORITHM=INPLACE, LOCK=NONE so a fallback to a table copy is refused
 * rather than silently taken), bounded lock_wait_timeout so a migration stuck
 * behind a long-running query fails fast and can be re-run. VERIFY BEFORE
 * MUTATE: if a duplicate exists at run time regardless of today's zero
 * measurement, the migration refuses, names the exact levels and their row
 * ids, and changes nothing - a raw duplicate-key error would not say which
 * levels collided.
 */
return new class extends Migration
{
    private const INDEX = 'uq_o_vips_level';
    private const LOCK_WAIT_SECONDS = 10;
    private const ONLINE = ', ALGORITHM=INPLACE, LOCK=NONE';

    public function up(): void
    {
        $this->refuseIfDuplicatesExist();

        $this->withBoundedLockWait(function () {
            if (Schema::hasTable('o_vips') && Schema::hasColumn('o_vips', 'level')
                && !$this->indexExists('o_vips', self::INDEX)) {
                DB::statement('ALTER TABLE `o_vips` ADD UNIQUE INDEX `' . self::INDEX . '` (`level`)' . self::ONLINE);
            }
        });
    }

    public function down(): void
    {
        $this->withBoundedLockWait(function () {
            if (Schema::hasTable('o_vips') && $this->indexExists('o_vips', self::INDEX)) {
                DB::statement('ALTER TABLE `o_vips` DROP INDEX `' . self::INDEX . '`' . self::ONLINE);
            }
        });
    }

    private function refuseIfDuplicatesExist(): void
    {
        if (!Schema::hasTable('o_vips') || !Schema::hasColumn('o_vips', 'level')
            || $this->indexExists('o_vips', self::INDEX)) {
            return;
        }

        $groups = DB::select(
            'SELECT level, COUNT(*) AS n, GROUP_CONCAT(id ORDER BY id) AS ids'
            . ' FROM o_vips WHERE level IS NOT NULL'
            . ' GROUP BY level HAVING COUNT(*) > 1 ORDER BY level LIMIT 20'
        );

        if (!$groups) {
            return;
        }

        throw new \RuntimeException(
            'Refusing to add uq_o_vips_level: duplicate level(s) exist, and OVip::wares()/waresOvip()/wareIcon()'
            . ' match by level - merging them touches which wares belong to which VIP tier. Nothing was changed.'
            . ' Resolve the duplicates first, then migrate again. Level -> row ids: '
            . implode('; ', array_map(fn ($g) => "{$g->level} -> {$g->ids}", $groups))
        );
    }

    private function withBoundedLockWait(callable $alter): void
    {
        $previous = (int) DB::selectOne('SELECT @@SESSION.lock_wait_timeout AS v')->v;
        DB::statement('SET SESSION lock_wait_timeout = ' . self::LOCK_WAIT_SECONDS);

        try {
            $alter();
        } finally {
            DB::statement('SET SESSION lock_wait_timeout = ' . $previous);
        }
    }

    private function indexExists(string $table, string $index): bool
    {
        return DB::table('information_schema.statistics')
            ->where('table_schema', DB::getDatabaseName())
            ->where('table_name', $table)
            ->where('index_name', $index)
            ->exists();
    }
};

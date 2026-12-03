<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Owner rule 2026-11-16 (big numbers): a coin value holds up to 9x10^15, because a client puts $1 = 50 million coins. `gifts.price` was an
 * INT (2,147,483,647 at most): a gift priced above that was refused by the database. It is a BIGINT now (signed, NOT NULL, default 0, the same
 * comment); every value stays as it was, widening loses nothing.
 *
 * Nothing is lost silently even so: the id and the price of every gift are copied first into `f_gifts__price_backup_20261116` (kept), and
 * down() narrows the column back only when no price is above the INT range (then it stops, and says so, instead of cutting a price).
 * Safe to run any number of times: a column that is already a bigint is left alone and the copy only adds the gifts it does not hold.
 */
return new class extends Migration
{
    private const BACKUP = 'f_gifts__price_backup_20261116';

    private const INT_MAX = 2147483647;

    public function up(): void
    {
        if (! Schema::hasTable('gifts') || ! Schema::hasColumn('gifts', 'price')) {
            return;
        }

        if (! Schema::hasTable(self::BACKUP)) {
            Schema::create(self::BACKUP, function (Blueprint $table) {
                $table->unsignedBigInteger('gift_id')->primary();
                $table->bigInteger('price');
            });
        }
        DB::statement('INSERT IGNORE INTO `' . self::BACKUP . '` (`gift_id`, `price`) SELECT `id`, `price` FROM `gifts`');

        if ($this->isBig()) {
            return;
        }

        DB::statement("ALTER TABLE `gifts` MODIFY `price` BIGINT NOT NULL DEFAULT 0 COMMENT 'السعر'");
    }

    public function down(): void
    {
        if (! Schema::hasTable('gifts') || ! Schema::hasColumn('gifts', 'price') || ! $this->isBig()) {
            return;
        }

        $above = (int) DB::table('gifts')->where('price', '>', self::INT_MAX)->count();
        if ($above > 0) {
            throw new RuntimeException("gifts.price cannot go back to INT: {$above} gift(s) are priced above " . self::INT_MAX . ' (the copy of the old prices is in ' . self::BACKUP . ').');
        }

        DB::statement("ALTER TABLE `gifts` MODIFY `price` INT NOT NULL DEFAULT 0 COMMENT 'السعر'");
    }

    private function isBig(): bool
    {
        foreach (Schema::getColumns('gifts') as $column) {
            if ($column['name'] === 'price') {
                return strtolower((string) $column['type_name']) === 'bigint';
            }
        }

        return false;
    }
};

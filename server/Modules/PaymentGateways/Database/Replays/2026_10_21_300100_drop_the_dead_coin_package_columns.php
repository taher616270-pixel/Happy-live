<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Six columns of `coins` that nothing writes and nothing reads (no admin form, no seeder, no code; the app parses them and never shows
 * them). Measured 2026-10-21 on the five customers: empty (null) or 0 everywhere. A row that holds a value in any of them is copied to
 * coins_dead_columns_backup_20261021 before the columns go; down() puts the columns back and the values with them.
 * The API keeps answering the same keys with a fixed null / 0 (CoinResource), so installed apps notice nothing.
 */
return new class extends Migration
{
    private const BACKUP = 'coins_dead_columns_backup_20261021';
    private const COLUMNS = ['first_charge_coin', 'discount_code', 'discount_code_expire_in', 'extra_value', 'extra_value_end_in', 'sort'];

    public function up(): void
    {
        if (! Schema::hasTable('coins')) {
            return;
        }
        $present = array_values(array_filter(self::COLUMNS, fn ($c) => Schema::hasColumn('coins', $c)));
        if ($present === []) {
            return;
        }

        if (! Schema::hasTable(self::BACKUP)) {
            Schema::create(self::BACKUP, function (Blueprint $t) {
                $t->unsignedInteger('id')->primary();
                $t->unsignedBigInteger('first_charge_coin')->nullable();
                $t->string('discount_code')->nullable();
                $t->integer('discount_code_expire_in')->nullable();
                $t->unsignedBigInteger('extra_value')->nullable();
                $t->integer('extra_value_end_in')->nullable();
                $t->integer('sort')->nullable();
            });
        }

        $holds = fn ($q) => $q->where(function ($w) use ($present) {
            foreach ($present as $c) {
                $w->orWhere(fn ($x) => $c === 'discount_code' ? $x->whereNotNull($c)->where($c, '<>', '') : $x->whereNotNull($c)->where($c, '<>', 0));
            }
        });
        $cols = implode(',', array_map(fn ($c) => "`{$c}`", $present));
        $rows = DB::table('coins')->where($holds)->pluck('id')->all();
        if ($rows !== []) {
            DB::statement('INSERT IGNORE INTO ' . self::BACKUP . " (id,{$cols}) SELECT id,{$cols} FROM coins WHERE id IN (" . implode(',', array_map('intval', $rows)) . ')');
        }

        Schema::table('coins', function (Blueprint $t) use ($present) {
            $t->dropColumn($present);
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('coins')) {
            return;
        }
        Schema::table('coins', function (Blueprint $t) {
            Schema::hasColumn('coins', 'first_charge_coin') || $t->unsignedBigInteger('first_charge_coin')->nullable();
            Schema::hasColumn('coins', 'discount_code') || $t->string('discount_code')->nullable();
            Schema::hasColumn('coins', 'discount_code_expire_in') || $t->integer('discount_code_expire_in')->nullable();
            Schema::hasColumn('coins', 'extra_value') || $t->unsignedBigInteger('extra_value')->nullable();
            Schema::hasColumn('coins', 'extra_value_end_in') || $t->integer('extra_value_end_in')->nullable();
            Schema::hasColumn('coins', 'sort') || $t->integer('sort')->default(0);
        });
        if (Schema::hasTable(self::BACKUP)) {
            DB::statement('UPDATE coins c JOIN ' . self::BACKUP . ' b ON b.id = c.id SET c.first_charge_coin = b.first_charge_coin, c.discount_code = b.discount_code, c.discount_code_expire_in = b.discount_code_expire_in, c.extra_value = b.extra_value, c.extra_value_end_in = b.extra_value_end_in, c.sort = COALESCE(b.sort, 0)');
        }
    }
};

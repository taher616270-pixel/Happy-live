<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Owner decision 2026-11-03: the silver currency is removed. `targets.gold` was the silver amount of a target level; nothing reads or
 * writes it (the column is not in a target screen, a resource or a payout).
 *
 * Nothing is lost silently: the id and the value of every row are copied first into `targets_dead_columns_backup_20261103` (up() keeps
 * it), and down() puts the column back with its values from it and then removes the copy.
 */
return new class extends Migration
{
    private const BACKUP = 'targets_dead_columns_backup_20261103';

    public function up(): void
    {
        if (! Schema::hasTable('targets') || ! Schema::hasColumn('targets', 'gold')) {
            return;
        }

        if (! Schema::hasTable(self::BACKUP)) {
            Schema::create(self::BACKUP, function (Blueprint $t) {
                $t->unsignedBigInteger('id')->primary();
                $t->decimal('gold')->nullable();
            });
            DB::table(self::BACKUP)->insertUsing(['id', 'gold'], DB::table('targets')->select(['id', 'gold']));
        }

        Schema::table('targets', fn (Blueprint $t) => $t->dropColumn('gold'));
    }

    public function down(): void
    {
        if (! Schema::hasTable('targets') || Schema::hasColumn('targets', 'gold')) {
            return;
        }

        Schema::table('targets', fn (Blueprint $t) => $t->decimal('gold')->nullable());

        if (Schema::hasTable(self::BACKUP)) {
            DB::table(self::BACKUP)->orderBy('id')->chunk(500, function ($rows) {
                foreach ($rows as $row) {
                    DB::table('targets')->where('id', $row->id)->update(['gold' => $row->gold]);
                }
            });
            Schema::drop(self::BACKUP);
        }
    }
};

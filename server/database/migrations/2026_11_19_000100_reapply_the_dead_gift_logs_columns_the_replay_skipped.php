<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * gift_logs.room_gift_status, Summited, platform_obtain, room_boom_level, start_boom_ranking: the gift_logs part of 2026_10_21_110000_drop_dead_gifts_and_lucky_schema, which the
 * wrappers skipped on a server that ran the old history (see 2026_11_19_000000). Its own file because gift_logs is the hottest write table and the drop rebuilds it:
 * it can be run alone, in a quiet hour, before the release (php artisan migrate --path=database/migrations/<this file> --force), after the size check
 * (_ops/deploy/replay-audit/size-check.sql); the release's migrate then finds it recorded.
 *
 * ONE ALTER, ALGORITHM=INPLACE, LOCK=NONE: the writers keep inserting while it runs (the engine logs them and applies them at the end); where the engine cannot do
 * it that way the statement FAILS instead of locking the table, and nothing changes. (room_boom_level and start_boom_ranking sit in gift_logs_room_boom_idx, so
 * INSTANT is not available; INPLACE rebuilds the table in the background.) Mind the disk: a rebuild needs about the table's size again as free space, and on a slow disk
 * it is IO the app also needs.
 *
 * Before the drop, the rows that carry a value in any of the five (id + the columns) are copied to gift_logs_dropped_columns_backup_20261021, as the replay did.
 * gift_logs.roomowner_obtain is NOT touched (owner decision 2026-09-04).
 */
return new class extends Migration
{
    private const COLUMNS = [
        'room_gift_status' => '`room_gift_status` <> 0',
        'Summited' => '`Summited` <> 0',
        'platform_obtain' => 'COALESCE(`platform_obtain`, 0) <> 0',
        'room_boom_level' => '`room_boom_level` IS NOT NULL',
        'start_boom_ranking' => '`start_boom_ranking` <> 0',
    ];

    private const BACKUP = 'gift_logs_dropped_columns_backup_20261021';

    public function up(): void
    {
        if (! Schema::hasTable('gift_logs')) {
            return;
        }

        $present = array_values(array_filter(array_keys(self::COLUMNS), fn (string $c) => Schema::hasColumn('gift_logs', $c)));
        if ($present === []) {
            return;
        }

        $where = implode(' OR ', array_map(fn (string $c) => self::COLUMNS[$c], $present));
        if (! Schema::hasTable(self::BACKUP)) {
            if (DB::table('gift_logs')->whereRaw($where)->exists()) {
                $list = implode(', ', array_map(fn (string $c) => "`{$c}`", $present));
                DB::statement('CREATE TABLE `' . self::BACKUP . "` AS SELECT `id`, {$list} FROM `gift_logs` WHERE {$where}");
            }
        } else {
            // a run that saved the values and then failed at the ALTER left this backup behind; gift_logs took writes since, so a retry brings it up to date
            // (the rows that carry a value and are not in it yet, by id) before the columns go
            $inBackup = array_values(array_filter($present, fn (string $c) => Schema::hasColumn(self::BACKUP, $c)));
            if ($inBackup !== []) {
                $list = implode(', ', array_map(fn (string $c) => "`{$c}`", $inBackup));
                $all = implode(', ', array_map(fn (string $c) => "g.`{$c}`", $inBackup));
                $now = implode(' OR ', array_map(fn (string $c) => str_replace('`' . $c . '`', 'g.`' . $c . '`', self::COLUMNS[$c]), $inBackup));
                DB::statement('INSERT INTO `' . self::BACKUP . "` (`id`, {$list}) SELECT g.`id`, {$all} FROM `gift_logs` g LEFT JOIN `" . self::BACKUP . "` b ON b.`id` = g.`id` WHERE b.`id` IS NULL AND ({$now})");
            }
        }

        $drops = implode(', ', array_map(fn (string $c) => "DROP COLUMN `{$c}`", $present));
        DB::statement("ALTER TABLE `gift_logs` {$drops}, ALGORITHM=INPLACE, LOCK=NONE");
    }

    public function down(): void
    {
        if (! Schema::hasTable('gift_logs')) {
            return;
        }

        Schema::table('gift_logs', function (Blueprint $t) {
            Schema::hasColumn('gift_logs', 'room_gift_status') || $t->boolean('room_gift_status')->default(false);
            Schema::hasColumn('gift_logs', 'Summited') || $t->boolean('Summited')->default(false);
            Schema::hasColumn('gift_logs', 'platform_obtain') || $t->decimal('platform_obtain', 18, 2)->unsigned()->nullable();
            Schema::hasColumn('gift_logs', 'room_boom_level') || $t->tinyInteger('room_boom_level')->nullable();
            Schema::hasColumn('gift_logs', 'start_boom_ranking') || $t->boolean('start_boom_ranking')->default(false);
        });

        if (Schema::hasTable(self::BACKUP)) {
            $present = array_values(array_filter(array_keys(self::COLUMNS), fn (string $c) => Schema::hasColumn(self::BACKUP, $c)));
            if ($present !== []) {
                $set = implode(', ', array_map(fn (string $c) => "t.`{$c}` = b.`{$c}`", $present));
                DB::statement('UPDATE `gift_logs` t JOIN `' . self::BACKUP . "` b ON b.`id` = t.`id` SET {$set}");
            }
        }
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const TABLE = 'chat_messages';

    private const BACKUP = 'f_chat__messages_dead_cols_backup_20261106';

    private const COLUMNS = ['room_id', 'room_owner_id'];

    public function up(): void
    {
        if (! Schema::hasTable(self::TABLE)) {
            return;
        }

        $present = array_values(array_filter(self::COLUMNS, fn (string $c): bool => Schema::hasColumn(self::TABLE, $c)));
        if ($present === []) {
            return;
        }

        if (! $this->keepTheValues($present)) {
            return;
        }
        $this->dropTheKeysOn($present);

        try {
            if (count($present) === 2) {
                DB::statement('ALTER TABLE `chat_messages` DROP COLUMN `room_id`, DROP COLUMN `room_owner_id`, ALGORITHM=INSTANT');
            } elseif ($present === ['room_id']) {
                DB::statement('ALTER TABLE `chat_messages` DROP COLUMN `room_id`, ALGORITHM=INSTANT');
            } else {
                DB::statement('ALTER TABLE `chat_messages` DROP COLUMN `room_owner_id`, ALGORITHM=INSTANT');
            }
        } catch (QueryException $e) {
            if (! $this->algorithmIsNotSupported($e)) {
                throw $e;
            }
            Schema::table(self::TABLE, fn (Blueprint $table) => $table->dropColumn($present));
        }
    }

    private function algorithmIsNotSupported(QueryException $e): bool
    {
        return in_array((int) ($e->errorInfo[1] ?? 0), [1845, 1064], true) && stripos((string) ($e->errorInfo[2] ?? ''), 'INSTANT') !== false;
    }

    public function down(): void
    {
        if (! Schema::hasTable(self::TABLE)) {
            return;
        }

        foreach (self::COLUMNS as $column) {
            if (! Schema::hasColumn(self::TABLE, $column)) {
                Schema::table(self::TABLE, function (Blueprint $table) use ($column) {
                    $table->bigInteger($column)->nullable();
                });
            }
        }
    }

    private function keepTheValues(array $present): bool
    {
        $filled = DB::table(self::TABLE)->where(function ($q) use ($present) {
            foreach ($present as $column) {
                $q->orWhereNotNull($column);
            }
        });

        $expected = (clone $filled)->count();
        if ($expected === 0) {
            return true;
        }

        if (! Schema::hasTable(self::BACKUP)) {
            Schema::create(self::BACKUP, function (Blueprint $table) {
                $table->unsignedBigInteger('id')->primary();
                $table->bigInteger('room_id')->nullable();
                $table->bigInteger('room_owner_id')->nullable();
            });
        }

        if (count($present) === 2) {
            DB::statement('INSERT IGNORE INTO `f_chat__messages_dead_cols_backup_20261106` (`id`, `room_id`, `room_owner_id`) SELECT `id`, `room_id`, `room_owner_id` FROM `chat_messages` WHERE `room_id` IS NOT NULL OR `room_owner_id` IS NOT NULL');
        } elseif ($present === ['room_id']) {
            DB::statement('INSERT IGNORE INTO `f_chat__messages_dead_cols_backup_20261106` (`id`, `room_id`) SELECT `id`, `room_id` FROM `chat_messages` WHERE `room_id` IS NOT NULL');
        } else {
            DB::statement('INSERT IGNORE INTO `f_chat__messages_dead_cols_backup_20261106` (`id`, `room_owner_id`) SELECT `id`, `room_owner_id` FROM `chat_messages` WHERE `room_owner_id` IS NOT NULL');
        }

        $kept = DB::table(self::TABLE . ' as m')
            ->join(self::BACKUP . ' as b', 'b.id', '=', 'm.id')
            ->where(function ($q) use ($present) {
                foreach ($present as $column) {
                    $q->whereRaw('b.`' . $column . '` <=> m.`' . $column . '`');
                }
            })
            ->whereRaw('(' . implode(' OR ', array_map(fn (string $c): string => 'm.`' . $c . '` IS NOT NULL', $present)) . ')')
            ->count();

        if ($kept !== $expected) {
            Log::warning('chat_messages.room_id / room_owner_id are kept: ' . $expected . ' message(s) hold a value in them but only ' . $kept . ' are copied equal into ' . self::BACKUP . '. Nothing was dropped. Fix the copy table, then run `php artisan migrate` again.');

            return false;
        }

        return true;
    }

    private function dropTheKeysOn(array $present): void
    {
        $schema = DB::getDatabaseName();
        $marks = implode(', ', array_fill(0, count($present), '?'));

        $foreign = DB::select(
            'SELECT DISTINCT CONSTRAINT_NAME AS name FROM information_schema.KEY_COLUMN_USAGE WHERE TABLE_SCHEMA = ? AND TABLE_NAME = ? AND REFERENCED_TABLE_NAME IS NOT NULL AND COLUMN_NAME IN (' . $marks . ')',
            array_merge([$schema, self::TABLE], $present)
        );
        foreach ($foreign as $row) {
            Schema::table(self::TABLE, fn (Blueprint $table) => $table->dropForeign($row->name));
        }

        $indexes = DB::select(
            'SELECT DISTINCT INDEX_NAME AS name FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = ? AND TABLE_NAME = ? AND INDEX_NAME <> ? AND COLUMN_NAME IN (' . $marks . ')',
            array_merge([$schema, self::TABLE, 'PRIMARY'], $present)
        );
        foreach ($indexes as $row) {
            Schema::table(self::TABLE, fn (Blueprint $table) => $table->dropIndex($row->name));
        }
    }
};

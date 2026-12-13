<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * "UUID" leaves the product: the public number of a user is `uid`, and the keys that were random UUIDs are `*_key`.
 * A rename, with every value kept, run once at rollout after a dump:
 *
 *   users.uuid            -> users.uid            (index users_uuid_unique -> users_uid_unique)
 *   users.firebase_uuid   -> users.firebase_uid   (index users_firebase_uuid_unique -> users_firebase_uid_unique)
 *   (chat_messages.client_uuid -> client_key is the Chat feature's own migration 2026_10_28_000001)
 *   wallet_logs / agency_wallet_logs / shipping_admin_transactions .operation_uuid -> operation_key (their unique indexes follow)
 *   gift_logs.room_boom_uuid -> room_boom_key (its indexes follow)
 *   the three coin-game views that read users.uuid are re-created reading users.uid (column user_uuid -> user_uid)
 *   admin_permissions / admin_menu rows named after "uuid" (the dedicate screens) -> "uid"
 *
 * Not touched: the Laravel / Telescope tables (failed_jobs.uuid, telescope_entries*), which belong to the libraries.
 * Every step checks the old column exists and the new one does not, so a second run, or a server that never had a table, changes nothing.
 */
return new class extends Migration
{
    private const VIEWS = ['coin_game_users_aggregated', 'coin_game_users_aggregated_archive', 'coin_game_users_aggregated_current'];

    /** table => [old column => new column] */
    private const COLUMNS = [
        'users' => ['uuid' => 'uid', 'firebase_uuid' => 'firebase_uid'],
        'wallet_logs' => ['operation_uuid' => 'operation_key'],
        'agency_wallet_logs' => ['operation_uuid' => 'operation_key'],
        'shipping_admin_transactions' => ['operation_uuid' => 'operation_key'],
        'gift_logs' => ['room_boom_uuid' => 'room_boom_key'],
    ];

    /** table => [old index name => new index name] */
    private const INDEXES = [
        'users' => ['users_uuid_unique' => 'users_uid_unique', 'users_firebase_uuid_unique' => 'users_firebase_uid_unique'],
        'wallet_logs' => ['wallet_logs_operation_uuid_type_unique' => 'wallet_logs_operation_key_type_unique'],
        'agency_wallet_logs' => ['agency_wallet_logs_operation_uuid_type_unique' => 'agency_wallet_logs_operation_key_type_unique'],
        'shipping_admin_transactions' => ['shipping_admin_tx_uuid_type_unique' => 'shipping_admin_tx_key_type_unique'],
        'gift_logs' => [
            'uq_gift_logs_room_boom_uuid_receiver' => 'uq_gift_logs_room_boom_key_receiver',
            'gift_logs_room_boom_uuid_index' => 'gift_logs_room_boom_key_index',
        ],
    ];

    public function up(): void
    {
        $views = $this->dropViews();

        foreach (self::COLUMNS as $table => $renames) {
            if (! Schema::hasTable($table)) {
                continue;
            }
            foreach ($renames as $old => $new) {
                if (Schema::hasColumn($table, $old) && ! Schema::hasColumn($table, $new)) {
                    $this->renameColumn($table, $old, $new);
                }
            }
        }

        foreach (self::INDEXES as $table => $renames) {
            if (! Schema::hasTable($table)) {
                continue;
            }
            foreach ($renames as $old => $new) {
                if ($this->indexExists($table, $old) && ! $this->indexExists($table, $new)) {
                    $this->renameIndex($table, $old, $new);
                }
            }
        }

        // dropped outer view first, so they come back inner first: the outer one reads the _current and _archive views
        foreach (array_reverse($views, true) as $name => $definition) {
            $definition = str_replace(['`user_uuid`', '`uuid`'], ['`user_uid`', '`uid`'], $definition);
            DB::statement("CREATE OR REPLACE VIEW `{$name}` AS {$definition}");
        }

        $this->renameScreens();
    }

    public function down(): void
    {
        // a rename that keeps every value is not undone by name: restore the dump taken before the rollout
    }

    /** @return array<string, string> view name => its SELECT, for the views that exist and read the old column */
    private function dropViews(): array
    {
        $out = [];
        foreach (self::VIEWS as $view) {
            $row = DB::selectOne('SELECT VIEW_DEFINITION AS d FROM information_schema.VIEWS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?', [$view]);
            if ($row === null || ! str_contains((string) $row->d, 'uuid')) {
                continue;
            }
            $out[$view] = (string) $row->d;
            DB::statement("DROP VIEW `{$view}`");
        }

        return $out;
    }

    /** raw RENAME COLUMN (MySQL 8, MariaDB 10.5.2+): Schema renameColumn reads the table through DBAL and dies on a functional index (users.idx_users_phone_last10). Older MariaDB re-declares the column with CHANGE, from its own definition. */
    private function renameColumn(string $table, string $from, string $to): void
    {
        try {
            DB::statement("ALTER TABLE `{$table}` RENAME COLUMN `{$from}` TO `{$to}`");

            return;
        } catch (\Throwable $e) {
            // no RENAME COLUMN on this server
        }
        $c = DB::selectOne('SELECT COLUMN_TYPE t, IS_NULLABLE n, COLUMN_DEFAULT d, EXTRA e, COLUMN_COMMENT c, CHARACTER_SET_NAME cs, COLLATION_NAME co FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?', [$table, $from]);
        $def = $c->t . ($c->cs ? " CHARACTER SET {$c->cs} COLLATE {$c->co}" : '') . ($c->n === 'YES' ? ' NULL' : ' NOT NULL')
            . self::defaultClause($c) . ($c->e ? ' ' . $c->e : '')
            . ($c->c !== '' ? ' COMMENT ' . DB::getPdo()->quote($c->c) : '');
        DB::statement("ALTER TABLE `{$table}` CHANGE `{$from}` `{$to}` {$def}");
    }

    /** MySQL 8 and MariaDB 10.5.2+ have RENAME INDEX; older MariaDB gets the same index (same columns, same uniqueness) created under the new name */
    private function renameIndex(string $table, string $old, string $new): void
    {
        try {
            DB::statement("ALTER TABLE `{$table}` RENAME INDEX `{$old}` TO `{$new}`");

            return;
        } catch (\Throwable $e) {
            // fall through to drop and create
        }

        $rows = DB::select("SHOW INDEX FROM `{$table}` WHERE Key_name = ?", [$old]);
        usort($rows, fn ($a, $b) => $a->Seq_in_index <=> $b->Seq_in_index);
        $columns = implode(', ', array_map(fn ($r) => '`' . $r->Column_name . '`' . ($r->Sub_part ? '(' . (int) $r->Sub_part . ')' : ''), $rows));
        $unique = (int) $rows[0]->Non_unique === 0 ? 'UNIQUE ' : '';
        DB::statement("ALTER TABLE `{$table}` DROP INDEX `{$old}`, ADD {$unique}INDEX `{$new}` ({$columns})");
    }

    private function indexExists(string $table, string $index): bool
    {
        return DB::select("SHOW INDEX FROM `{$table}` WHERE Key_name = ?", [$index]) !== [];
    }

    /** the permission slugs and menu rows of the dedicate screens carried "uuid" in their names */
    private function renameScreens(): void
    {
        if (Schema::hasTable('admin_permissions')) {
            foreach (['slug', 'name', 'http_path'] as $column) {
                if (Schema::hasColumn('admin_permissions', $column)) {
                    DB::statement("UPDATE admin_permissions SET `{$column}` = REPLACE(REPLACE(REPLACE(`{$column}`, 'uuid', 'uid'), 'Uuid', 'UID'), 'UUID', 'UID') WHERE `{$column}` LIKE '%uuid%'");
                }
            }
        }
        if (Schema::hasTable('admin_menu')) {
            foreach (['uri', 'title'] as $column) {
                if (Schema::hasColumn('admin_menu', $column)) {
                    DB::statement("UPDATE admin_menu SET `{$column}` = REPLACE(REPLACE(REPLACE(`{$column}`, 'uuid', 'uid'), 'Uuid', 'UID'), 'UUID', 'UID') WHERE `{$column}` LIKE '%uuid%'");
                }
            }
        }
        if (Schema::hasTable('feature_panel_rows')) {
            foreach (['key', 'slug', 'uri'] as $column) {
                if (Schema::hasColumn('feature_panel_rows', $column)) {
                    DB::statement("UPDATE feature_panel_rows SET `{$column}` = REPLACE(REPLACE(`{$column}`, 'uuid', 'uid'), 'Uuid', 'UID') WHERE `{$column}` LIKE '%uuid%'");
                }
            }
        }
    }
    /** the DEFAULT of a column read from information_schema: MariaDB 10.4 answers the string 'NULL' for a NULL default and quotes string defaults itself */
    private static function defaultClause(object $c): string
    {
        $d = $c->d;
        if ($d === null || strtoupper((string) $d) === 'NULL') {
            return $c->n === 'YES' ? ' DEFAULT NULL' : '';
        }
        $d = (string) $d;
        if ($d !== '' && $d[0] === "'") {
            return ' DEFAULT ' . $d;
        }

        return ' DEFAULT ' . (is_numeric($d) || str_contains(strtolower($d), 'current_timestamp') ? $d : DB::getPdo()->quote($d));
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $this->dropBlockUsers();
        $this->dropPinToTops();
        $this->dropChatSettings();
        $this->dropMessageColumns();
        $this->dropMemberColumns();
    }

    public function down(): void
    {
        $this->restoreTable('block_users', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('blocker_id')->nullable();
            $t->unsignedBigInteger('blocked_id')->nullable();
            $t->timestamps();
        });
        $this->restoreTable('pin_to_tops', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('user_id')->nullable();
            $t->unsignedBigInteger('chat_room_id')->nullable();
            $t->timestamps();
        });
        $this->restoreTable('chat_settings', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('user_id')->nullable();
            $t->boolean('chat_with_friends')->default(0);
            $t->boolean('chat_with_followers')->default(0);
            $t->boolean('chat_with_all')->default(0);
            $t->boolean('chat_with_following')->default(0);
            $t->timestamps();
        });

        if (Schema::hasTable('chat_messages')) {
            Schema::table('chat_messages', function (Blueprint $table) {
                if (! Schema::hasColumn('chat_messages', 'reply_to_id')) {
                    $table->unsignedBigInteger('reply_to_id')->nullable();
                }
                if (! Schema::hasColumn('chat_messages', 'edited_at')) {
                    $table->timestamp('edited_at')->nullable();
                }
                if (! Schema::hasColumn('chat_messages', 'delivered_at')) {
                    $table->timestamp('delivered_at')->nullable();
                }
                if (! Schema::hasColumn('chat_messages', 'read_at')) {
                    $table->timestamp('read_at')->nullable();
                }
            });
            if (Schema::hasTable('chat_messages_dead_columns_backup_20261021')) {
                DB::statement('UPDATE `chat_messages` `t` JOIN `chat_messages_dead_columns_backup_20261021` `b` ON `b`.`id` = `t`.`id` SET `t`.`reply_to_id` = `b`.`reply_to_id`, `t`.`edited_at` = `b`.`edited_at`, `t`.`delivered_at` = `b`.`delivered_at`, `t`.`read_at` = `b`.`read_at`');
            }
        }

        if (Schema::hasTable('chat_room_members')) {
            Schema::table('chat_room_members', function (Blueprint $table) {
                if (! Schema::hasColumn('chat_room_members', 'last_delivered_seq')) {
                    $table->unsignedBigInteger('last_delivered_seq')->default(0);
                }
                if (! Schema::hasColumn('chat_room_members', 'cleared_seq')) {
                    $table->unsignedBigInteger('cleared_seq')->default(0);
                }
                if (! Schema::hasColumn('chat_room_members', 'invited_by')) {
                    $table->unsignedBigInteger('invited_by')->nullable();
                }
            });
            if (Schema::hasTable('chat_room_members_dead_columns_backup_20261021')) {
                DB::statement('UPDATE `chat_room_members` `t` JOIN `chat_room_members_dead_columns_backup_20261021` `b` ON `b`.`id` = `t`.`id` SET `t`.`last_delivered_seq` = `b`.`last_delivered_seq`, `t`.`cleared_seq` = `b`.`cleared_seq`, `t`.`invited_by` = `b`.`invited_by`');
            }
        }
    }

    private function dropBlockUsers(): void
    {
        if (! Schema::hasTable('block_users') || $this->referencedByForeignKey('block_users')) {
            return;
        }

        $rows = DB::table('block_users')->count();
        if ($rows > 0) {
            if (! Schema::hasTable('block_users_backup_20261021')) {
                DB::statement('CREATE TABLE `block_users_backup_20261021` AS SELECT * FROM `block_users`');
            }
            if (DB::table('block_users_backup_20261021')->count() !== $rows) {
                return;
            }
        }

        Schema::drop('block_users');
    }

    private function dropPinToTops(): void
    {
        if (! Schema::hasTable('pin_to_tops') || $this->referencedByForeignKey('pin_to_tops')) {
            return;
        }

        $rows = DB::table('pin_to_tops')->count();
        if ($rows > 0) {
            if (! Schema::hasTable('pin_to_tops_backup_20261021')) {
                DB::statement('CREATE TABLE `pin_to_tops_backup_20261021` AS SELECT * FROM `pin_to_tops`');
            }
            if (DB::table('pin_to_tops_backup_20261021')->count() !== $rows) {
                return;
            }
        }

        Schema::drop('pin_to_tops');
    }

    private function dropChatSettings(): void
    {
        if (! Schema::hasTable('chat_settings') || $this->referencedByForeignKey('chat_settings')) {
            return;
        }

        $rows = DB::table('chat_settings')->count();
        if ($rows > 0) {
            if (! Schema::hasTable('chat_settings_backup_20261021')) {
                DB::statement('CREATE TABLE `chat_settings_backup_20261021` AS SELECT * FROM `chat_settings`');
            }
            if (DB::table('chat_settings_backup_20261021')->count() !== $rows) {
                return;
            }
        }

        Schema::drop('chat_settings');
    }

    private function dropMessageColumns(): void
    {
        if (! Schema::hasTable('chat_messages')) {
            return;
        }

        $present = array_values(array_filter(
            ['reply_to_id', 'edited_at', 'delivered_at', 'read_at'],
            fn (string $c) => Schema::hasColumn('chat_messages', $c)
        ));
        if (count($present) !== 4) {
            return;
        }

        $held = DB::table('chat_messages')->where(function ($q) {
            $q->whereNotNull('reply_to_id')->orWhereNotNull('edited_at')->orWhereNotNull('delivered_at')->orWhereNotNull('read_at');
        })->count();
        if ($held > 0) {
            if (! Schema::hasTable('chat_messages_dead_columns_backup_20261021')) {
                DB::statement('CREATE TABLE `chat_messages_dead_columns_backup_20261021` AS SELECT `id`, `reply_to_id`, `edited_at`, `delivered_at`, `read_at` FROM `chat_messages` WHERE `reply_to_id` IS NOT NULL OR `edited_at` IS NOT NULL OR `delivered_at` IS NOT NULL OR `read_at` IS NOT NULL');
            }
            if (DB::table('chat_messages_dead_columns_backup_20261021')->count() !== $held) {
                return;
            }
        }

        if (in_array('reply_to_id', $present, true) && $this->foreignKeyExists('chat_messages', 'chat_messages_reply_to_id_foreign')) {
            Schema::table('chat_messages', fn (Blueprint $t) => $t->dropForeign('chat_messages_reply_to_id_foreign'));
        }

        Schema::table('chat_messages', fn (Blueprint $t) => $t->dropColumn($present));
    }

    private function dropMemberColumns(): void
    {
        if (! Schema::hasTable('chat_room_members')) {
            return;
        }

        $present = array_values(array_filter(
            ['last_delivered_seq', 'cleared_seq', 'invited_by'],
            fn (string $c) => Schema::hasColumn('chat_room_members', $c)
        ));
        if (count($present) !== 3) {
            return;
        }

        $held = DB::table('chat_room_members')->where(function ($q) {
            $q->where('last_delivered_seq', '<>', 0)->orWhere('cleared_seq', '<>', 0)->orWhereNotNull('invited_by');
        })->count();
        if ($held > 0) {
            if (! Schema::hasTable('chat_room_members_dead_columns_backup_20261021')) {
                DB::statement('CREATE TABLE `chat_room_members_dead_columns_backup_20261021` AS SELECT `id`, `last_delivered_seq`, `cleared_seq`, `invited_by` FROM `chat_room_members` WHERE `last_delivered_seq` <> 0 OR `cleared_seq` <> 0 OR `invited_by` IS NOT NULL');
            }
            if (DB::table('chat_room_members_dead_columns_backup_20261021')->count() !== $held) {
                return;
            }
        }

        Schema::table('chat_room_members', fn (Blueprint $t) => $t->dropColumn($present));
    }

    private function restoreTable(string $table, \Closure $columns): void
    {
        if (Schema::hasTable($table)) {
            return;
        }

        Schema::create($table, $columns);

        $backup = $table . '_backup_20261021';
        if (Schema::hasTable($backup)) {
            DB::table($table)->insertUsing(Schema::getColumnListing($backup), DB::table($backup)->select(Schema::getColumnListing($backup)));
        }
    }

    private function referencedByForeignKey(string $table): bool
    {
        return DB::table('information_schema.REFERENTIAL_CONSTRAINTS')
            ->where('CONSTRAINT_SCHEMA', DB::getDatabaseName())
            ->where('REFERENCED_TABLE_NAME', $table)
            ->exists();
    }

    private function foreignKeyExists(string $table, string $name): bool
    {
        return DB::table('information_schema.TABLE_CONSTRAINTS')
            ->where('CONSTRAINT_SCHEMA', DB::getDatabaseName())
            ->where('TABLE_NAME', $table)
            ->where('CONSTRAINT_NAME', $name)
            ->where('CONSTRAINT_TYPE', 'FOREIGN KEY')
            ->exists();
    }
};

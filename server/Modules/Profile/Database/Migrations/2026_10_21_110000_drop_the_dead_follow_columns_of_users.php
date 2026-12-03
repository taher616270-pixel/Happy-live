<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * users.following / users.follower / users.friend (added 2025-02-06) were never read or written by any code: the numbers on a profile
 * are users.number_of_fans / number_of_followings / number_of_friends (a cache of the follows table). A column called `following`
 * also hides the user relation of the same name. Nothing reads them, so they go; a row that holds a value other than 0 is kept in
 * users_follow_dead_columns_backup_20261021 first. down() puts the three columns back (and their values) so the step can be undone.
 */
return new class extends Migration
{
    private const COLUMNS = ['following', 'follower', 'friend'];

    private const BACKUP = 'users_follow_dead_columns_backup_20261021';

    public function up(): void
    {
        $gone = ! Schema::hasColumn('users', 'following') && ! Schema::hasColumn('users', 'follower') && ! Schema::hasColumn('users', 'friend');
        if ($gone) {
            return;
        }

        if (! Schema::hasTable(self::BACKUP)) {
            Schema::create(self::BACKUP, function (Blueprint $table) {
                $table->unsignedBigInteger('user_id')->primary();
                foreach (self::COLUMNS as $column) {
                    $table->integer($column)->default(0);
                }
            });
        }

        $present = array_values(array_filter(self::COLUMNS, fn (string $c): bool => Schema::hasColumn('users', $c)));
        $any = implode(' OR ', array_map(fn (string $c): string => "`$c` <> 0", $present));
        $cols = implode(', ', array_map(fn (string $c): string => "`$c`", $present));
        DB::statement('INSERT IGNORE INTO ' . self::BACKUP . " (user_id, $cols) SELECT id, $cols FROM users WHERE $any");

        Schema::table('users', function (Blueprint $table) {
            if (Schema::hasColumn('users', 'following')) {
                $table->dropColumn('following');
            }
            if (Schema::hasColumn('users', 'follower')) {
                $table->dropColumn('follower');
            }
            if (Schema::hasColumn('users', 'friend')) {
                $table->dropColumn('friend');
            }
        });
    }

    public function down(): void
    {
        foreach (self::COLUMNS as $column) {
            if (! Schema::hasColumn('users', $column)) {
                Schema::table('users', fn (Blueprint $table) => $table->integer($column)->default(0));
            }
        }

        if (Schema::hasTable(self::BACKUP)) {
            DB::statement('UPDATE users u JOIN ' . self::BACKUP . ' b ON b.user_id = u.id SET u.following = b.following, u.follower = b.follower, u.friend = b.friend');
        }
    }
};

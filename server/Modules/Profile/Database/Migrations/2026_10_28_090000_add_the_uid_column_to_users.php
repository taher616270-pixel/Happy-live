<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * users.uid belongs to the UID add-on (database/schema/users-columns.json): a server built with this add-on gets the column and its unique
 * index here. A server that already has them (every server today: the column was users.uuid and was renamed to uid by
 * 2026_10_28_000000_rename_uuid_to_uid_everywhere) finds both and changes nothing; nothing is ever dropped or altered.
 */
return new class extends Migration {
    public function up(): void
    {
        if (! Schema::hasTable('users')) {
            return;
        }

        if (! Schema::hasColumn('users', 'uid')) {
            Schema::table('users', function (Blueprint $table) {
                $table->string('uid', 255)->nullable()->charset('utf8mb4')->collation('utf8mb4_unicode_ci')->after('id');
            });
        }

        if (! Schema::hasIndex('users', 'users_uid_unique')) {
            Schema::table('users', function (Blueprint $table) {
                $table->unique('uid', 'users_uid_unique');
            });
        }
    }

    public function down(): void
    {
        // nothing to undo: the column holds the people's numbers
    }
};

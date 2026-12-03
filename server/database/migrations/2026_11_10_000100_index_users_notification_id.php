<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * users.notification_id (the FCM token) is looked up by value on every push (`whereIn('notification_id', $tokens)`) and when a failed
 * token is traced back to its owner; with no index each push scanned the whole table.
 */
return new class extends Migration
{
    private const INDEX = 'users_notification_id_index';

    public function up(): void
    {
        if (! Schema::hasTable('users') || ! Schema::hasColumn('users', 'notification_id') || Schema::hasIndex('users', self::INDEX)) {
            return;
        }
        Schema::table('users', fn (Blueprint $table) => $table->index('notification_id', self::INDEX));
    }

    public function down(): void
    {
        if (Schema::hasTable('users') && Schema::hasIndex('users', self::INDEX)) {
            Schema::table('users', fn (Blueprint $table) => $table->dropIndex(self::INDEX));
        }
    }
};

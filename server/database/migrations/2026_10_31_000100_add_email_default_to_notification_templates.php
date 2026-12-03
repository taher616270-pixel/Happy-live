<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

/**
 * Whether a user gets the email of this event's type until they choose (no row in user_notification_prefs). Off by default: only the base's
 * `system` and `support` start on, and those are read from the type's registration, not from a row. A feature's event declares it with
 * `default_email` in slots.notification_types. Nothing is written per user.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('notification_templates') && ! Schema::hasColumn('notification_templates', 'email_default')) {
            Schema::table('notification_templates', function ($table) {
                $table->boolean('email_default')->default(false)->after('mandatory');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('notification_templates') && Schema::hasColumn('notification_templates', 'email_default')) {
            Schema::table('notification_templates', function ($table) {
                $table->dropColumn('email_default');
            });
        }
    }
};

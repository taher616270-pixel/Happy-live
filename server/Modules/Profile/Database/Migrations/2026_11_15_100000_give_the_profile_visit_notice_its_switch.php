<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The "someone visited your profile" notice gets a switch in the notification settings: its row names the type profile_visit. Only a row
 * with no type yet is filled, so a type an admin or a later version set is left as it is. down() empties the same row again.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('notification_templates') || ! Schema::hasColumn('notification_templates', 'type_key')) {
            return;
        }
        DB::table('notification_templates')->where('key', 'profile.visit_profile')->whereNull('type_key')->update(['type_key' => 'profile_visit']);
    }

    public function down(): void
    {
        if (! Schema::hasTable('notification_templates') || ! Schema::hasColumn('notification_templates', 'type_key')) {
            return;
        }
        DB::table('notification_templates')->where('key', 'profile.visit_profile')->where('type_key', 'profile_visit')->update(['type_key' => null]);
    }
};

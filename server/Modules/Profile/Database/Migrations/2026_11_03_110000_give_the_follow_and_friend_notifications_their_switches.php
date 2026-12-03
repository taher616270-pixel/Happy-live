<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The follow and friend-request notifications get a switch in the notification settings: their rows name the type. Only rows with no
 * type yet are filled, so a type an admin or a later version set is left as it is. down() empties the same three rows again.
 */
return new class extends Migration
{
    private const TYPES = [
        'profile.follow' => 'profile_follow',
        'profile.friend_request' => 'profile_friend_request',
        'profile.friend_request_accepted' => 'profile_friend_request_accepted',
    ];

    public function up(): void
    {
        if (! Schema::hasTable('notification_templates') || ! Schema::hasColumn('notification_templates', 'type_key')) {
            return;
        }
        foreach (self::TYPES as $key => $type) {
            DB::table('notification_templates')->where('key', $key)->whereNull('type_key')->update(['type_key' => $type]);
        }
    }

    public function down(): void
    {
        if (! Schema::hasTable('notification_templates') || ! Schema::hasColumn('notification_templates', 'type_key')) {
            return;
        }
        foreach (self::TYPES as $key => $type) {
            DB::table('notification_templates')->where('key', $key)->where('type_key', $type)->update(['type_key' => null]);
        }
    }
};

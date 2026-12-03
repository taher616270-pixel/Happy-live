<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * A build of this feature (2.11.18 and 2.11.19) planted a welcome notice profile.welcome with the type profile_welcome. It never fired
 * (the profile row is made at sign-up, so a first save is never the first row) and the base already sends the account welcome, so the
 * notice goes: its one template row (only when it belongs to the profile feature), the text keys and values of that row, and the choices
 * people saved for the type. A server that never had the row changes nothing. down() has nothing to put back: the welcome is not in the manifest.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('notification_templates')) {
            return;
        }

        DB::transaction(function (): void {
            $ids = DB::table('notification_templates')->where('key', 'profile.welcome')->where('feature_slug', 'profile')->pluck('id')->all();
            if ($ids !== []) {
                if (Schema::hasTable('translation_keys') && Schema::hasTable('translation_values')) {
                    $keyIds = DB::table('translation_keys')->where('ref_table', 'notification_templates')->whereIn('ref_id', $ids)->pluck('id')->all();
                    if ($keyIds !== []) {
                        DB::table('translation_values')->whereIn('key_id', $keyIds)->delete();
                        DB::table('translation_keys')->whereIn('id', $keyIds)->delete();
                    }
                }
                DB::table('notification_templates')->whereIn('id', $ids)->delete();
            }
            if (Schema::hasTable('user_notification_prefs')) {
                DB::table('user_notification_prefs')->where('type_key', 'profile_welcome')->delete();
            }
        });
    }

    public function down(): void
    {
    }
};

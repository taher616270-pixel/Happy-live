<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * A user has two notification channels: in_app (the inbox, and the phone alert that rides on it) and email. `push` is no longer a channel of
 * its own: it was only the way an in_app notification reached the phone.
 *
 *  - notification_templates.channels of a user event: push is folded into in_app, and email is added to every event that is not a dialog.
 *  - user_notification_prefs gets a `channel` column, one row per type x channel (only the switched-off ones are stored). A row written before this
 *    migration locked the whole type, so it becomes an in_app lock AND an email lock; the in_app lock of a mandatory type goes (it cannot be
 *    switched off any more).
 *
 * Idempotent: a second run changes nothing. down() puts the single-channel shape back (a type locked on either channel stays locked).
 */
return new class extends Migration
{
    public function up(): void
    {
        $this->foldChannels();
        $this->splitPrefs();
    }

    public function down(): void
    {
        if (Schema::hasTable('user_notification_prefs') && Schema::hasColumn('user_notification_prefs', 'channel')) {
            DB::table('user_notification_prefs')->where('channel', '!=', 'in_app')->delete();
            Schema::table('user_notification_prefs', function ($table) {
                $table->dropUnique('user_notification_prefs_user_type_channel_unique');
                $table->dropIndex('user_notification_prefs_type_channel_user_index');
            });
            Schema::table('user_notification_prefs', function ($table) {
                $table->dropColumn('channel');
                $table->unique(['user_id', 'type_key'], 'user_notification_prefs_user_type_unique');
                $table->index(['type_key', 'user_id'], 'user_notification_prefs_type_user_index');
            });
        }
    }

    private function foldChannels(): void
    {
        if (! Schema::hasTable('notification_templates')) {
            return;
        }
        foreach (DB::table('notification_templates')->where('audience', 'user')->get(['id', 'channels']) as $row) {
            $list = array_values(array_filter(array_map('trim', explode(',', (string) $row->channels))));
            $new = [];
            foreach ($list as $channel) {
                $channel = $channel === 'push' ? 'in_app' : $channel;
                if (! in_array($channel, $new, true)) {
                    $new[] = $channel;
                }
            }
            if ($new !== [] && ! in_array('dialog', $new, true) && ! in_array('email', $new, true)) {
                $new[] = 'email';
            }
            if ($new !== $list) {
                DB::table('notification_templates')->where('id', $row->id)->update(['channels' => implode(',', $new)]);
            }
        }
    }

    private function splitPrefs(): void
    {
        if (! Schema::hasTable('user_notification_prefs') || Schema::hasColumn('user_notification_prefs', 'channel')) {
            return;
        }

        Schema::table('user_notification_prefs', function ($table) {
            $table->string('channel', 16)->default('in_app')->after('type_key');
        });
        Schema::table('user_notification_prefs', function ($table) {
            $table->dropUnique('user_notification_prefs_user_type_unique');
            $table->dropIndex('user_notification_prefs_type_user_index');
            $table->unique(['user_id', 'type_key', 'channel'], 'user_notification_prefs_user_type_channel_unique');
            $table->index(['type_key', 'channel', 'user_id'], 'user_notification_prefs_type_channel_user_index');
        });

        // every old lock gets its email twin; a row that was not a lock (enabled = 1) never opens the email of a type that starts off
        DB::statement("INSERT IGNORE INTO user_notification_prefs (user_id, type_key, channel, enabled, created_at, updated_at) SELECT user_id, type_key, 'email', enabled, created_at, updated_at FROM user_notification_prefs WHERE channel = 'in_app' AND enabled = 0");

        // a type whose every event is mandatory (the base's `system`) cannot be switched off in_app
        $mandatory = DB::table('notification_templates')->where('audience', 'user')->whereNotNull('type_key')->groupBy('type_key')
            ->havingRaw('MIN(mandatory) = 1')->pluck('type_key')->all();
        $mandatory[] = 'system';
        DB::table('user_notification_prefs')->where('channel', 'in_app')->whereIn('type_key', array_unique($mandatory))->delete();
    }
};

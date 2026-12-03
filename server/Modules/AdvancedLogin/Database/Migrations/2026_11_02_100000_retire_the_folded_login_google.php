<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Sign in with Google was the add-on login_google of this feature; it is the feature itself now. A server that had it keeps every
 * column and setting it made (users.google_id, google_client_id: nothing moves); this only forgets the add-on's registrations: its
 * switch row in app_features and its entries in the installed-features files (module name in modules_statuses.json, slug in
 * modules_statuses_versions.json).
 *
 * The switch that was open stays open: when the login_google row was open and the advanced_login row is missing, the advanced_login
 * row is inserted open (insert-if-missing; an existing advanced_login row, open or closed, is never touched). Running it again
 * changes nothing.
 *
 * Google keeps its own on/off inside this feature (the setting google_login_enabled, a switch in its panel tab). A login_google row that
 * was CLOSED is carried over as that setting = 0, so a server where the owner had closed Google does not get it opened by the
 * upgrade (advanced_login being open for the phone). An open or missing row writes nothing: no setting means on.
 */
return new class extends Migration {
    public function up(): void
    {
        if (Schema::hasTable('app_features')) {
            $closed = DB::table('app_features')->where('slug', 'login_google')->where('status', 0)->exists();
            if ($closed && Schema::hasTable('settings')) {
                DB::table('settings')->updateOrInsert(['key' => 'google_login_enabled'], ['value' => '0', 'created_at' => now(), 'updated_at' => now()]);
                foreach (['google_login_enabled', 'settings.google_login_enabled'] as $slot) {
                    Cache::forget($slot);
                    Cache::forget($slot . ':absent');
                }
            }
            $wasOpen = (int) DB::table('app_features')->where('slug', 'login_google')->value('status') === 1;
            if ($wasOpen) {
                DB::table('app_features')->insertOrIgnore([
                    'name' => 'Advanced Login Feature',
                    'slug' => 'advanced_login',
                    'status' => 1,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
            DB::table('app_features')->where('slug', 'login_google')->delete();
        }
        Cache::forget('app_feature_status_login_google');
        Cache::forget('app_feature_status_advanced_login');

        $statuses = (string) config('modules.activators.file.statuses-file', base_path('modules_statuses.json'));
        $this->forget($statuses, ['LoginGoogle']);
        $this->forget((preg_replace('/\.json$/', '', $statuses) ?? $statuses) . '_versions.json', ['login_google']);
    }

    public function down(): void
    {
        // nothing to undo: the add-on's registrations do not exist any more
    }

    /** @param string[] $keys */
    private function forget(string $file, array $keys): void
    {
        $doc = is_file($file) ? json_decode((string) file_get_contents($file), true) : null;
        if (! is_array($doc) || array_intersect_key($doc, array_flip($keys)) === []) {
            return;
        }

        $tmp = $file . '.' . bin2hex(random_bytes(4)) . '.tmp';
        file_put_contents($tmp, json_encode(array_diff_key($doc, array_flip($keys)), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES), LOCK_EX);
        if (! @rename($tmp, $file)) {
            @unlink($file);
            rename($tmp, $file);
        }
    }
};

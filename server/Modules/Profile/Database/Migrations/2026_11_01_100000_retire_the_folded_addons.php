<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Following people (social), the UID (user_uid) and the date of birth and country (personal_data) were three add-ons of the profile; they are
 * the profile now. A server that had them installed keeps every table and every row they made (the tables, the columns and the migration
 * records are the profile's from here on); this only forgets the three registrations: their switch rows in app_features and their entries
 * in the installed-features files (module name in modules_statuses.json, slug in modules_statuses_versions.json). The profile's own switch
 * decides now. The three follow notifications (social.follow, social.follow_back, social.visit_profile) are the profile's too: their rows
 * keep the admin's texts and become profile.follow, profile.follow_back, profile.visit_profile; the two country permissions
 * personal_data.browse-country-settings and personal_data.edit-country-settings become profile.* in place, so every role keeps its grant, and the country-settings menu row moves from personal-data/settings to profile/country-settings. Running it again changes nothing.
 */
return new class extends Migration {
    private const SLUGS = ['social', 'user_uid', 'personal_data'];

    /** the two country permissions the personal_data add-on planted; the profile names them now */
    private const PERMISSIONS = [
        'personal_data.browse-country-settings' => 'profile.browse-country-settings',
        'personal_data.edit-country-settings' => 'profile.edit-country-settings',
    ];

    private const MODULES = ['Social', 'UserUid', 'PersonalData'];

    public function up(): void
    {
        if (Schema::hasTable('app_features')) {
            DB::table('app_features')->whereIn('slug', self::SLUGS)->delete();
        }
        foreach (self::SLUGS as $slug) {
            Cache::forget("app_feature_status_{$slug}");
        }

        $this->renameTheFollowNotifications();
        $this->renameTheCountryPermissions();

        $statuses = (string) config('modules.activators.file.statuses-file', base_path('modules_statuses.json'));
        $this->forget($statuses, self::MODULES);
        $this->forget((preg_replace('/\.json$/', '', $statuses) ?? $statuses) . '_versions.json', self::SLUGS);
    }

    public function down(): void
    {
        // nothing to undo: the three registrations do not exist any more
    }

    private function renameTheFollowNotifications(): void
    {
        if (! Schema::hasTable('notification_templates')) {
            return;
        }
        foreach (['follow', 'follow_back', 'visit_profile'] as $event) {
            if (DB::table('notification_templates')->where('key', 'profile.' . $event)->exists()) {
                continue;
            }
            DB::table('notification_templates')->where('key', 'social.' . $event)->update(['key' => 'profile.' . $event, 'feature_slug' => 'profile']);
        }
    }

    /** a role that held the old name keeps the grant: the row is renamed in place (its id, its role links and its types stay) */
    private function renameTheCountryPermissions(): void
    {
        if (! Schema::hasTable('admin_permissions')) {
            return;
        }
        foreach (self::PERMISSIONS as $old => $new) {
            $oldId = DB::table('admin_permissions')->where('slug', $old)->value('id');
            if ($oldId !== null) {
                if (! DB::table('admin_permissions')->where('slug', $new)->exists()) {
                    DB::table('admin_permissions')->where('id', $oldId)->update(['slug' => $new]);
                } else {
                    $this->moveTheGrants((int) $oldId, (int) DB::table('admin_permissions')->where('slug', $new)->value('id'));
                }
            }
            if (Schema::hasTable('feature_panel_rows')) {
                $rows = DB::table('feature_panel_rows')->where('kind', 'permission')->where('ref_key', $old);
                if (DB::table('feature_panel_rows')->where('kind', 'permission')->where('ref_key', $new)->exists()) {
                    $rows->delete();
                } else {
                    $rows->update(['ref_key' => $new, 'feature_slug' => 'profile']);
                }
            }
            if (Schema::hasTable('admin_menu') && Schema::hasColumn('admin_menu', 'permission')) {
                DB::table('admin_menu')->where('permission', $old)->update(['permission' => $new]);
            }
        }
        $this->renameTheCountrySettingsPage();
    }

    /** the country-settings page moved from personal-data/settings to profile/country-settings: its menu row (and the record of it) follow */
    private function renameTheCountrySettingsPage(): void
    {
        $old = 'personal-data/settings';
        $new = 'profile/country-settings';
        if (Schema::hasTable('admin_menu')) {
            if (! DB::table('admin_menu')->where('uri', $new)->exists()) {
                DB::table('admin_menu')->where('uri', $old)->update(['uri' => $new]);
            } else {
                $ids = DB::table('admin_menu')->where('uri', $old)->pluck('id');
                if (Schema::hasTable('admin_role_menu')) {
                    DB::table('admin_role_menu')->whereIn('menu_id', $ids)->delete();
                }
                DB::table('admin_menu')->whereIn('id', $ids)->delete();
            }
        }
        if (Schema::hasTable('feature_panel_rows')) {
            $rows = DB::table('feature_panel_rows')->where('kind', 'menu')->where('ref_key', $old);
            if (DB::table('feature_panel_rows')->where('kind', 'menu')->where('ref_key', $new)->exists()) {
                $rows->delete();
            } else {
                $rows->update(['ref_key' => $new, 'feature_slug' => 'profile']);
            }
        }
    }

    /** the new name already exists (planted before the upgrade): the old row hands its role and account grants to it and goes */
    private function moveTheGrants(int $oldId, int $newId): void
    {
        foreach (['admin_role_permissions' => 'role_id', 'admin_user_permissions' => 'user_id'] as $table => $owner) {
            if (! Schema::hasTable($table)) {
                continue;
            }
            foreach (DB::table($table)->where('permission_id', $oldId)->pluck($owner) as $who) {
                DB::table($table)->insertOrIgnore([$owner => $who, 'permission_id' => $newId, 'created_at' => now(), 'updated_at' => now()]);
            }
            DB::table($table)->where('permission_id', $oldId)->delete();
        }
        if (Schema::hasTable('permission_types')) {
            DB::table('permission_types')->where('permission_id', $oldId)->delete();
        }
        DB::table('admin_permissions')->where('id', $oldId)->delete();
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

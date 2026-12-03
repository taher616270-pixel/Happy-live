<?php

use App\Services\SettingsService;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Owner decision 2026-11-19: the old way of choosing a look is removed ("the clients take the classic one and then pick one of the
 * themes that exist"). Gone from the code: the three add-ons theme_1, theme_2 and theme_3, the stored look settings.app_ui_variant, the old
 * new-theme flag, the Theme Settings page and the column themes.legacy_variant.
 *
 * This removes what they left in the data, for real (nothing is only locked):
 *   - app_features rows theme_1, theme_2, theme_3 (and theme_mico, if a client server had one: mico is now only a template);
 *   - settings rows app_ui_variant and is_new_theme_enabled;
 *   - the panel menu row "Theme Settings" (themes/settings), its role links and its feature_panel_rows record;
 *   - the column f_themes__themes.legacy_variant.
 *
 * Nothing is lost silently: every row (and every legacy_variant value) is copied first, whole, into f_themes__legacy_backup_20261119
 * (up() keeps the table), and down() puts it all back. Safe to run any number of times: a row already copied is not copied twice, a row or
 * a column that is not there is skipped. The active theme is not touched: a server that wears a theme keeps it, a server that wore only the
 * old look draws the classic one until the customer picks a theme.
 */
return new class extends Migration
{
    private const BACKUP = 'f_themes__legacy_backup_20261119';

    private const SWITCHES = ['theme_1', 'theme_2', 'theme_3', 'theme_mico'];

    private const SETTINGS = ['app_ui_variant', 'is_new_theme_enabled'];

    private const MENU_URI = 'themes/settings';

    public function up(): void
    {
        $this->ensureBackup();

        if (Schema::hasTable('app_features')) {
            foreach (DB::table('app_features')->whereIn('slug', self::SWITCHES)->get() as $row) {
                $this->keep('app_features', (string) $row->slug, (array) $row);
            }
            DB::table('app_features')->whereIn('slug', self::SWITCHES)->delete();
            foreach (self::SWITCHES as $slug) {
                \Illuminate\Support\Facades\Cache::forget("app_feature_status_{$slug}");
            }
        }

        if (Schema::hasTable('settings')) {
            foreach (DB::table('settings')->whereIn('key', self::SETTINGS)->get() as $row) {
                $this->keep('settings', (string) $row->key, (array) $row);
            }
            DB::table('settings')->whereIn('key', self::SETTINGS)->delete();
            foreach (self::SETTINGS as $key) {
                SettingsService::forgetSettingCaches($key);
            }
        }

        $this->dropTheMenuRow();

        if (Schema::hasTable('f_themes__themes') && Schema::hasColumn('f_themes__themes', 'legacy_variant')) {
            foreach (DB::table('f_themes__themes')->whereNotNull('legacy_variant')->get(['id', 'legacy_variant']) as $row) {
                $this->keep('themes.legacy_variant', (string) $row->id, (array) $row);
            }
            Schema::table('f_themes__themes', fn (Blueprint $t) => $t->dropColumn('legacy_variant'));
        }
    }

    public function down(): void
    {
        if (! Schema::hasTable(self::BACKUP)) {
            return;
        }

        if (Schema::hasTable('f_themes__themes') && ! Schema::hasColumn('f_themes__themes', 'legacy_variant')) {
            Schema::table('f_themes__themes', fn (Blueprint $t) => $t->string('legacy_variant', 40)->nullable());
        }

        foreach (DB::table(self::BACKUP)->orderBy('id')->get() as $saved) {
            $row = json_decode((string) $saved->payload, true) ?: [];
            switch ($saved->source) {
                case 'app_features':
                    if (Schema::hasTable('app_features')) {
                        DB::table('app_features')->insertOrIgnore($row);
                    }
                    break;
                case 'settings':
                    if (Schema::hasTable('settings') && ! DB::table('settings')->where('key', $saved->ref)->exists()) {
                        DB::table('settings')->insert($row);
                    }
                    break;
                case 'admin_menu':
                    if (Schema::hasTable('admin_menu') && ! DB::table('admin_menu')->where('uri', $saved->ref)->exists()) {
                        DB::table('admin_menu')->insertOrIgnore($row);
                    }
                    break;
                case 'admin_role_menu':
                    if (Schema::hasTable('admin_role_menu') && DB::table('admin_menu')->where('id', $row['menu_id'] ?? 0)->exists()) {
                        DB::table('admin_role_menu')->insertOrIgnore($row);
                    }
                    break;
                case 'feature_panel_rows':
                    if (Schema::hasTable('feature_panel_rows')) {
                        DB::table('feature_panel_rows')->insertOrIgnore($row);
                    }
                    break;
                case 'themes.legacy_variant':
                    if (Schema::hasColumn('f_themes__themes', 'legacy_variant')) {
                        DB::table('f_themes__themes')->where('id', $row['id'])->update(['legacy_variant' => $row['legacy_variant']]);
                    }
                    break;
            }
        }
    }

    private function dropTheMenuRow(): void
    {
        if (! Schema::hasTable('admin_menu')) {
            return;
        }

        $ids = DB::table('admin_menu')->where('uri', self::MENU_URI)->pluck('id')->map(fn ($v) => (int) $v)->all();
        foreach (DB::table('admin_menu')->whereIn('id', $ids)->get() as $row) {
            $this->keep('admin_menu', (string) $row->uri, (array) $row);
        }
        if (Schema::hasTable('admin_role_menu') && $ids !== []) {
            foreach (DB::table('admin_role_menu')->whereIn('menu_id', $ids)->get() as $link) {
                $this->keep('admin_role_menu', $link->role_id . ':' . $link->menu_id, (array) $link);
            }
            DB::table('admin_role_menu')->whereIn('menu_id', $ids)->delete();
        }
        if (Schema::hasTable('feature_panel_rows')) {
            foreach (DB::table('feature_panel_rows')->where(['feature_slug' => 'themes', 'kind' => 'menu', 'ref_key' => self::MENU_URI])->get() as $rec) {
                $this->keep('feature_panel_rows', self::MENU_URI, (array) $rec);
            }
            DB::table('feature_panel_rows')->where(['feature_slug' => 'themes', 'kind' => 'menu', 'ref_key' => self::MENU_URI])->delete();
        }
        if ($ids !== []) {
            DB::table('admin_menu')->whereIn('id', $ids)->delete();
        }
        if (class_exists(\App\Features\PanelMenuGate::class)) {
            \App\Features\PanelMenuGate::forget();
        }
    }

    private function ensureBackup(): void
    {
        if (Schema::hasTable(self::BACKUP)) {
            return;
        }

        Schema::create(self::BACKUP, function (Blueprint $t) {
            $t->id();
            $t->string('source', 40);
            $t->string('ref', 120);
            $t->longText('payload');
            $t->unique(['source', 'ref']);
        });
    }

    /** @param  array<string, mixed>  $row */
    private function keep(string $source, string $ref, array $row): void
    {
        DB::table(self::BACKUP)->updateOrInsert(
            ['source' => $source, 'ref' => $ref],
            ['payload' => json_encode($row, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)],
        );
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Twelve tables, thirteen columns and one default that an install older than 10-22 may not have, because the migrations that made them (10-11..10-29) were folded into the schema baseline
 * (database/schema/mysql-schema.sql) and removed: the baseline loads only on an empty database, so such an install reaches the first
 * migration after them (2026_10_31_000000, which reads notification_templates) without them. Each is created here exactly as the baseline
 * defines it, and only where it is missing; a database that already has a table (built from the baseline, or new enough) is left alone.
 * A column that is added carries what the removed migration did to the rows with it (the 5 system pages, the ticket times, the told-bans mark),
 * and a renamed one (uuid, firebase_uuid, is_points_first) keeps every value. Only what is added here is filled.
 * Dated before the first of the folded migrations (10-11), so it runs before every migration that reads one of these tables (a module migration of 10-18
 * reads feature_panel_rows) and, being idempotent, is harmless on a database that is newer. down() drops nothing.
 */
return new class extends Migration
{
    public function up(): void
    {
        $this->adminDashboardSections();
        $this->adminNotificationPrefs();
        $this->notificationTemplates();
        $this->translationAppDeltas();
        $this->userActivityDays();
        $this->userNotificationPrefs();
        $this->translationKeys();
        $this->translationValues();
        $this->translationVersions();
        $this->translationStats();
        $this->featurePanelRows();
        $this->authEmailCodes();
        $this->authEmailCodesExpiresAtDefault();
        $this->bansColumns();
        $this->pagesColumns();
        $this->ticketsColumns();
        $this->usersColumns();
    }

    public function down(): void
    {
        // the tables belong to the baseline: nothing is dropped
    }

    private function table(Blueprint $table): void
    {
        $table->engine = 'InnoDB';
        $table->charset = 'utf8mb4';
        $table->collation = 'utf8mb4_unicode_ci';
    }

    private function adminDashboardSections(): void
    {
        if (Schema::hasTable('admin_dashboard_sections')) {
            return;
        }

        Schema::create('admin_dashboard_sections', function (Blueprint $table) {
            $this->table($table);
            $table->id();
            $table->unsignedBigInteger('admin_user_id');
            $table->longText('order')->charset('utf8mb4')->collation('utf8mb4_bin');
            $table->longText('hidden')->charset('utf8mb4')->collation('utf8mb4_bin');
            $table->timestamp('created_at')->nullable();
            $table->timestamp('updated_at')->nullable();
            $table->longText('cards')->nullable()->charset('utf8mb4')->collation('utf8mb4_bin');
            $table->longText('hidden_cards')->nullable()->charset('utf8mb4')->collation('utf8mb4_bin');
            $table->unique('admin_user_id', 'admin_dashboard_sections_admin_user_id_unique');
        });

        // the baseline holds JSON as longtext utf8mb4_bin with a json_valid check (what a json column is on MariaDB, and on a MySQL 8 that loaded it)
        if (in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            foreach (['order', 'hidden', 'cards', 'hidden_cards'] as $column) {
                DB::statement("ALTER TABLE `admin_dashboard_sections` ADD CONSTRAINT CHECK (json_valid(`{$column}`))");
            }
        }
    }

    private function adminNotificationPrefs(): void
    {
        if (Schema::hasTable('admin_notification_prefs')) {
            return;
        }

        Schema::create('admin_notification_prefs', function (Blueprint $table) {
            $this->table($table);
            $table->id();
            $table->unsignedBigInteger('admin_id');
            $table->string('type_key', 64);
            $table->boolean('enabled')->default(false);
            $table->timestamp('created_at')->nullable();
            $table->timestamp('updated_at')->nullable();
            $table->unique(['admin_id', 'type_key'], 'admin_notification_prefs_admin_type_unique');
            $table->index(['type_key', 'admin_id'], 'admin_notification_prefs_type_admin_index');
        });
    }

    private function notificationTemplates(): void
    {
        if (Schema::hasTable('notification_templates')) {
            return;
        }

        Schema::create('notification_templates', function (Blueprint $table) {
            $this->table($table);
            $table->id();
            $table->string('key', 64);
            $table->string('audience', 8);
            $table->string('feature_slug', 64)->nullable();
            $table->string('channels', 64);
            $table->string('title', 255);
            $table->text('body');
            $table->string('variables', 255)->default('');
            $table->string('type_key', 64)->nullable();
            $table->string('message_type', 64)->nullable();
            $table->string('panel_type', 32)->nullable();
            $table->boolean('enabled')->default(true);
            $table->boolean('mandatory')->default(false);
            $table->boolean('editable')->default(true);
            $table->unsignedSmallInteger('sort')->default(0);
            $table->timestamp('created_at')->nullable();
            $table->timestamp('updated_at')->nullable();
            $table->unique('key', 'notification_templates_key_unique');
            $table->index(['audience', 'feature_slug'], 'notification_templates_audience_feature_index');
        });
    }

    private function translationAppDeltas(): void
    {
        if (Schema::hasTable('translation_app_deltas')) {
            return;
        }

        Schema::create('translation_app_deltas', function (Blueprint $table) {
            $this->table($table);
            $table->string('language_code', 10);
            $table->unsignedBigInteger('version');
            $table->mediumText('changes');
            $table->timestamp('created_at')->nullable();
            $table->primary(['language_code', 'version']);
        });
    }

    private function userActivityDays(): void
    {
        if (Schema::hasTable('user_activity_days')) {
            return;
        }

        Schema::create('user_activity_days', function (Blueprint $table) {
            $this->table($table);
            $table->id();
            $table->unsignedBigInteger('user_id');
            $table->date('day');
            $table->string('platform', 16);
            $table->unsignedInteger('app_version')->default(0);
            $table->timestamp('created_at')->nullable();
            $table->unique(['user_id', 'day'], 'user_activity_days_user_id_day_unique');
            $table->index('day', 'user_activity_days_day_index');
        });
    }

    private function userNotificationPrefs(): void
    {
        if (Schema::hasTable('user_notification_prefs')) {
            return;
        }

        Schema::create('user_notification_prefs', function (Blueprint $table) {
            $this->table($table);
            $table->id();
            $table->unsignedBigInteger('user_id');
            $table->string('type_key', 64);
            $table->boolean('enabled')->default(false);
            $table->timestamp('created_at')->nullable();
            $table->timestamp('updated_at')->nullable();
            $table->unique(['user_id', 'type_key'], 'user_notification_prefs_user_type_unique');
            $table->index(['type_key', 'user_id'], 'user_notification_prefs_type_user_index');
        });
    }

    private function translationKeys(): void
    {
        if (Schema::hasTable('translation_keys')) {
            return;
        }

        Schema::create('translation_keys', function (Blueprint $table) {
            $this->table($table);
            $table->id();
            $table->unsignedTinyInteger('kind')->default(1);
            $table->unsignedTinyInteger('source')->default(1);
            $table->string('namespace', 64)->nullable();
            $table->string('group_name', 64)->nullable();
            $table->text('key_text');
            $table->char('key_hash', 40);
            $table->unsignedTinyInteger('scope_app')->default(0);
            $table->unsignedTinyInteger('scope_panel')->default(0);
            $table->unsignedTinyInteger('in_bundle')->default(0);
            $table->unsignedTinyInteger('unclassified')->default(0);
            $table->string('ref_table', 64)->nullable();
            $table->unsignedBigInteger('ref_id')->nullable();
            $table->string('ref_field', 64)->nullable();
            $table->text('source_text')->nullable();
            $table->char('source_hash', 40)->nullable();
            $table->string('feature_slug', 64)->nullable();
            $table->unsignedTinyInteger('status')->default(1);
            $table->unsignedTinyInteger('sensitive')->default(0);
            $table->unsignedTinyInteger('is_html')->default(0);
            $table->string('context', 255)->nullable();
            $table->timestamp('created_at')->nullable();
            $table->timestamp('updated_at')->nullable();
            $table->unique(['kind', 'key_hash'], 'translation_keys_kind_hash_unique');
            $table->index(['ref_table', 'ref_id', 'ref_field'], 'translation_keys_ref_index');
            $table->index(['status', 'scope_app'], 'translation_keys_status_app_index');
            $table->index(['status', 'scope_panel'], 'translation_keys_status_panel_index');
            $table->index('feature_slug', 'translation_keys_feature_index');
        });
    }

    private function translationValues(): void
    {
        if (Schema::hasTable('translation_values')) {
            return;
        }

        Schema::create('translation_values', function (Blueprint $table) {
            $this->table($table);
            $table->id();
            $table->unsignedBigInteger('key_id');
            $table->string('language_code', 10);
            $table->mediumText('text');
            $table->unsignedTinyInteger('origin')->default(2);
            $table->unsignedTinyInteger('reviewed')->default(0);
            $table->unsignedTinyInteger('quarantined')->default(0);
            $table->char('source_hash', 40)->nullable();
            $table->unsignedBigInteger('run_id')->nullable();
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->timestamp('created_at')->nullable();
            $table->timestamp('updated_at')->nullable();
            $table->unique(['key_id', 'language_code'], 'translation_values_key_language_unique');
            $table->index('run_id', 'translation_values_run_index');
            $table->index(['language_code', 'reviewed'], 'translation_values_language_reviewed_index');
            $table->foreign('key_id', 'translation_values_key_foreign')->references('id')->on('translation_keys')->onDelete('cascade');
        });
    }

    private function translationVersions(): void
    {
        if (Schema::hasTable('translation_versions')) {
            return;
        }

        Schema::create('translation_versions', function (Blueprint $table) {
            $this->table($table);
            $table->string('language_code', 10);
            $table->unsignedTinyInteger('scope');
            $table->unsignedBigInteger('version')->default(0);
            $table->timestamp('updated_at')->nullable();
            $table->primary(['language_code', 'scope']);
        });
    }

    private function translationStats(): void
    {
        if (Schema::hasTable('translation_stats')) {
            return;
        }

        Schema::create('translation_stats', function (Blueprint $table) {
            $this->table($table);
            $table->string('language_code', 10);
            $table->unsignedTinyInteger('scope');
            $table->unsignedInteger('total')->default(0);
            $table->unsignedInteger('translated')->default(0);
            $table->unsignedInteger('stale')->default(0);
            $table->timestamp('updated_at')->nullable();
            $table->primary(['language_code', 'scope']);
        });
    }

    private function featurePanelRows(): void
    {
        if (Schema::hasTable('feature_panel_rows')) {
            return;
        }

        Schema::create('feature_panel_rows', function (Blueprint $table) {
            $this->table($table);
            $table->id();
            $table->string('feature_slug', 64);
            $table->string('kind', 16);
            $table->string('ref_key', 191);
            $table->unsignedBigInteger('ref_id')->nullable();
            $table->timestamp('created_at')->nullable();
            $table->unique(['feature_slug', 'kind', 'ref_key'], 'feature_panel_rows_owner_unique');
            $table->index(['kind', 'ref_id'], 'feature_panel_rows_kind_ref_index');
        });
    }

    private function authEmailCodes(): void
    {
        if (Schema::hasTable('auth_email_codes')) {
            return;
        }

        // expires_at is made as the baseline has it (it moves on every update); 2026_11_11_000700 then takes the ON UPDATE away
        Schema::create('auth_email_codes', function (Blueprint $table) {
            $this->table($table);
            $table->id();
            $table->string('email', 191);
            $table->string('purpose', 16);
            $table->string('code_hash', 64);
            $table->text('payload')->nullable();
            $table->unsignedTinyInteger('attempts')->default(0);
            $table->timestamp('expires_at')->useCurrent()->useCurrentOnUpdate();
            $table->timestamp('consumed_at')->nullable();
            $table->timestamp('created_at')->nullable();
            $table->timestamp('updated_at')->nullable();
            $table->index(['email', 'purpose', 'created_at'], 'auth_email_codes_lookup');
        });
    }

    /**
     * auth_email_codes.expires_at on an install that made the table before the baseline: NOT NULL with no default. Only a column that has none gets the
     * baseline's (2026_11_11_000700 takes the ON UPDATE away again); one that has a default, with or without ON UPDATE, is left as it is.
     */
    private function authEmailCodesExpiresAtDefault(): void
    {
        if (! Schema::hasTable('auth_email_codes') || ! Schema::hasColumn('auth_email_codes', 'expires_at')) {
            return;
        }

        $column = DB::selectOne('SELECT /*+ MAX_EXECUTION_TIME(10000) */ COLUMN_DEFAULT d, IS_NULLABLE n FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?', ['auth_email_codes', 'expires_at']);
        if ($column === null || $column->n !== 'NO' || ($column->d !== null && strtoupper((string) $column->d) !== 'NULL')) {
            return;
        }

        DB::statement('ALTER TABLE `auth_email_codes` MODIFY `expires_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP');
    }

    /** bans.expiry_notified_at (10-22): a suspension that ended before the column existed is marked told, so nobody is told about one that ended long ago */
    private function bansColumns(): void
    {
        if (! Schema::hasTable('bans') || Schema::hasColumn('bans', 'expiry_notified_at')) {
            return;
        }

        Schema::table('bans', function (Blueprint $table) {
            $table->timestamp('expiry_notified_at')->nullable();
            $table->index(['type', 'expiry_notified_at', 'expires_at'], 'bans_expiry_notice_index');
        });
        DB::table('bans')->whereNotNull('expires_at')->where('expires_at', '<=', now())->update(['expiry_notified_at' => now()]);
    }

    /** pages.is_system (10-22): the five fixed pages are rows with is_system = 1; a row that exists keeps its text, an empty one is filled from the old settings key */
    private function pagesColumns(): void
    {
        if (! Schema::hasTable('pages') || Schema::hasColumn('pages', 'is_system')) {
            return;
        }

        Schema::table('pages', function (Blueprint $table) {
            $table->boolean('is_system')->default(false);
        });

        $system = [
            'about' => ['about_us_ar', 'about_us_en'],
            'privacy' => ['privacy_policy_ar', 'privacy_policy_en'],
            'terms' => ['terms_of_service_ar', 'terms_of_service_en'],
            'child-safety' => ['child_safety_ar', 'child_safety_en'],
            'delete-account' => [null, null],
        ];
        $hasContentEn = Schema::hasColumn('pages', 'content_en');
        $hasSettings = Schema::hasTable('settings');
        foreach ($system as $name => [$arKey, $enKey]) {
            $ar = $arKey && $hasSettings ? DB::table('settings')->where('key', $arKey)->value('value') : null;
            $en = $enKey && $hasSettings ? DB::table('settings')->where('key', $enKey)->value('value') : null;
            $row = DB::table('pages')->where('name', $name)->orderBy('id')->first();
            if ($row === null) {
                DB::table('pages')->insert([
                    'name' => $name,
                    'content' => $ar,
                    'is_system' => 1,
                    'created_at' => now(),
                    'updated_at' => now(),
                ] + ($hasContentEn ? ['content_en' => $en] : []));

                continue;
            }
            $fill = ['is_system' => 1];
            if (trim((string) $row->content) === '' && $ar !== null) {
                $fill['content'] = $ar;
            }
            if ($hasContentEn && trim((string) ($row->content_en ?? '')) === '' && $en !== null) {
                $fill['content_en'] = $en;
            }
            DB::table('pages')->where('id', $row->id)->update($fill);
        }
    }

    /** tickets: the guest columns (10-19), the reply (10-22), its picture (10-24) and the two times (10-26, with their backfill) */
    private function ticketsColumns(): void
    {
        if (! Schema::hasTable('tickets')) {
            return;
        }

        $columns = [
            'is_guest' => fn (Blueprint $table) => $table->boolean('is_guest')->default(false),
            'guest_device' => fn (Blueprint $table) => $table->string('guest_device', 200)->nullable(),
            'guest_ip' => fn (Blueprint $table) => $table->string('guest_ip', 45)->nullable(),
            'admin_reply' => fn (Blueprint $table) => $table->text('admin_reply')->nullable(),
            'replied_at' => fn (Blueprint $table) => $table->timestamp('replied_at')->nullable(),
            'admin_reply_img' => fn (Blueprint $table) => $table->string('admin_reply_img', 255)->nullable(),
            'closed_at' => fn (Blueprint $table) => $table->timestamp('closed_at')->nullable()->index('tickets_closed_at_index'),
            'first_replied_at' => fn (Blueprint $table) => $table->timestamp('first_replied_at')->nullable(),
        ];
        $added = [];
        foreach ($columns as $name => $define) {
            if (! Schema::hasColumn('tickets', $name)) {
                Schema::table('tickets', fn (Blueprint $table) => $define($table));
                $added[] = $name;
            }
        }

        // a ticket closed or answered before the columns existed gets the nearest thing the row knows (approximations, the only rows written)
        if (in_array('closed_at', $added, true)) {
            DB::table('tickets')->where('status', 0)->whereNull('closed_at')->update(['closed_at' => DB::raw('updated_at')]);
        }
        if (in_array('first_replied_at', $added, true)) {
            DB::table('tickets')->whereNotNull('replied_at')->whereNull('first_replied_at')->update(['first_replied_at' => DB::raw('replied_at')]);
        }
    }

    /**
     * users.uid, users.firebase_uid, users.is_first_login. An install that has the column under its old name (uuid, firebase_uuid, is_points_first)
     * gets it renamed with every value kept (10-28, 11-01); one that has neither gets it added, empty.
     */
    private function usersColumns(): void
    {
        if (! Schema::hasTable('users')) {
            return;
        }

        // new column => [old column, definition, [old index names], new index name or null]
        $renames = [
            'uid' => ['uuid', 'varchar(255) DEFAULT NULL', ['users_uuid_unique'], 'users_uid_unique'],
            'firebase_uid' => ['firebase_uuid', 'char(36) DEFAULT NULL', ['users_firebase_uuid_unique', 'users_firebase_uuid_index'], 'users_firebase_uid_unique'],
            'is_first_login' => ['is_points_first', 'tinyint(1) DEFAULT 0', [], null],
        ];
        // the three coin-game views read users.uuid: they are dropped and made again reading users.uid (what the removed 10-28 migration did)
        $renamedUid = false;
        $views = Schema::hasColumn('users', 'uuid') && ! Schema::hasColumn('users', 'uid') ? $this->dropViewsThatReadUuid() : [];
        foreach ($renames as $new => [$old, $definition, $oldIndexes, $index]) {
            if (Schema::hasColumn('users', $new)) {
                continue;
            }

            if ($new === 'uid') {
                $renamedUid = Schema::hasColumn('users', $old);
            }

            if (Schema::hasColumn('users', $old)) {
                DB::statement("ALTER TABLE `users` CHANGE `{$old}` `{$new}` {$definition}");
            } else {
                DB::statement("ALTER TABLE `users` ADD `{$new}` {$definition}");
            }

            foreach ($oldIndexes as $oldIndex) {
                if ($this->indexExists('users', $oldIndex)) {
                    DB::statement("ALTER TABLE `users` DROP INDEX `{$oldIndex}`");
                }
            }
            if ($index !== null && ! $this->indexExists('users', $index)) {
                DB::statement("ALTER TABLE `users` ADD UNIQUE INDEX `{$index}` (`{$new}`)");
            }
        }

        // dropped outer view first, so they come back inner first: the outer one reads the _current and _archive views
        foreach (array_reverse($views, true) as $name => [$definition, $security]) {
            $definition = str_replace(['`user_uuid`', '`uuid`'], ['`user_uid`', '`uid`'], $definition);
            DB::statement("CREATE OR REPLACE SQL SECURITY {$security} VIEW `{$name}` AS {$definition}");
        }
        if ($views !== [] || $renamedUid) {
            $this->renameScreens();
        }

        // users_name_index (10-27): the baseline has it, the removed migration made it
        if (Schema::hasColumn('users', 'name') && ! $this->indexExists('users', 'users_name_index')) {
            DB::statement('ALTER TABLE `users` ADD INDEX `users_name_index` (`name`)');
        }
    }

    /** @return array<string, array{0: string, 1: string}> view name => [its SELECT, its SQL SECURITY], for the views that exist and read the old column; they are dropped */
    private function dropViewsThatReadUuid(): array
    {
        $out = [];
        foreach (['coin_game_users_aggregated', 'coin_game_users_aggregated_archive', 'coin_game_users_aggregated_current'] as $view) {
            $row = DB::selectOne('SELECT /*+ MAX_EXECUTION_TIME(10000) */ VIEW_DEFINITION AS d, SECURITY_TYPE AS s FROM information_schema.VIEWS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?', [$view]);
            if ($row === null || ! str_contains((string) $row->d, 'uuid')) {
                continue;
            }
            $out[$view] = [(string) $row->d, strtoupper((string) $row->s) === 'DEFINER' ? 'DEFINER' : 'INVOKER'];
            DB::statement("DROP VIEW `{$view}`");
        }

        return $out;
    }

    /** the permission slugs and menu rows of the dedicate screens carried "uuid" in their names (10-28) */
    private function renameScreens(): void
    {
        if (Schema::hasTable('admin_permissions')) {
            foreach (['slug', 'name', 'http_path'] as $column) {
                if (Schema::hasColumn('admin_permissions', $column)) {
                    DB::statement("UPDATE admin_permissions SET `{$column}` = REPLACE(REPLACE(REPLACE(`{$column}`, 'uuid', 'uid'), 'Uuid', 'UID'), 'UUID', 'UID') WHERE `{$column}` LIKE '%uuid%'");
                }
            }
        }
        if (Schema::hasTable('admin_menu')) {
            foreach (['uri', 'title'] as $column) {
                if (Schema::hasColumn('admin_menu', $column)) {
                    DB::statement("UPDATE admin_menu SET `{$column}` = REPLACE(REPLACE(REPLACE(`{$column}`, 'uuid', 'uid'), 'Uuid', 'UID'), 'UUID', 'UID') WHERE `{$column}` LIKE '%uuid%'");
                }
            }
        }
    }

    private function indexExists(string $table, string $index): bool
    {
        return DB::select("SHOW INDEX FROM `{$table}` WHERE Key_name = ?", [$index]) !== [];
    }
};

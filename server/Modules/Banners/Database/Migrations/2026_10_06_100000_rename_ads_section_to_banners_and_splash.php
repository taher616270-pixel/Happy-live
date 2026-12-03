<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Owner decision: the word "Ads / Advertisements"
 * is reserved for a future feature, so the sidebar section that holds the
 * banners, splash screens and official messages is now "Banners & Splash".
 *
 * RENAME, NOT DELETE: roles and users keep every right they already hold. The
 * permission rows keep their ids and slugs (so the pivots follow); only the
 * category label changes. Banner/splash/official-message slugs never carried
 * the word.
 * (The advertising-space slugs are not renamed: #574 retires that dead page
 * and those slugs in 2026_10_06_100100.)
 */
return new class extends Migration
{
    private const OLD_TITLE = 'Ads';
    private const NEW_TITLE = 'Banners & Splash';
    private const OLD_CATEGORY = 'Advertisements';

    public function up(): void
    {
        $this->renameMenu(self::OLD_TITLE, self::NEW_TITLE);
        $this->renameCategory(self::OLD_CATEGORY, self::NEW_TITLE);
    }

    public function down(): void
    {
        $this->renameCategory(self::NEW_TITLE, self::OLD_CATEGORY);
        $this->renameMenu(self::NEW_TITLE, self::OLD_TITLE);
    }

    private function renameMenu(string $from, string $to): void
    {
        if (! Schema::hasTable('admin_menu')) {
            return;
        }

        DB::table('admin_menu')->where('title', $from)->whereNull('uri')->update(['title' => $to]);
        // A section row that was written with an empty-string uri.
        DB::table('admin_menu')->where('title', $from)->where('uri', '')->update(['title' => $to]);
    }

    private function renameCategory(string $from, string $to): void
    {
        if (Schema::hasTable('admin_permissions') && Schema::hasColumn('admin_permissions', 'category')) {
            DB::table('admin_permissions')->where('category', $from)->update(['category' => $to]);
        }

        if (Schema::hasTable('role_categories')) {
            DB::table('role_categories')->where('slug', $from)->update(['slug' => $to, 'name_en' => $to]);
        }
    }

};

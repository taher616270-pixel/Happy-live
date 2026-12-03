<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Owner 2026-11-10: the 631 emojis (and the 9 categories) an older install got from the old seed have no pictures anywhere, so the upgrade task
 * ClearTheUntouchedSeedEmojis takes away the rows an admin never touched. It writes what it removes to these two tables first (same columns as
 * the originals, nothing else): emojis and emoji_categories as they were. Safe to run any number of times.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('emojis') && ! Schema::hasTable('f_emoji__emojis_seed_backup')) {
            DB::statement('CREATE TABLE IF NOT EXISTS `f_emoji__emojis_seed_backup` LIKE `emojis`');
        }
        if (Schema::hasTable('emoji_categories') && ! Schema::hasTable('f_emoji__emoji_categories_seed_backup')) {
            DB::statement('CREATE TABLE IF NOT EXISTS `f_emoji__emoji_categories_seed_backup` LIKE `emoji_categories`');
        }
    }

    /** The copies are the only record of what was removed: they are kept. */
    public function down(): void
    {
    }
};

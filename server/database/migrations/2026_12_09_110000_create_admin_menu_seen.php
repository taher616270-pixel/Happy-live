<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Which admin has already seen which new menu row (App\Support\MenuNewDot): the red dot is per administrator. A separate table on purpose: a write
     * to it must not move the sidebar cache's epoch (PanelFragmentCache watches admin_menu and its neighbours, not this).
     */
    public function up(): void
    {
        if (Schema::hasTable('admin_menu_seen')) {
            return;
        }
        DB::statement('CREATE TABLE `admin_menu_seen` (
            `admin_id` BIGINT UNSIGNED NOT NULL,
            `menu_id` BIGINT UNSIGNED NOT NULL,
            `created_at` TIMESTAMP NULL DEFAULT NULL,
            PRIMARY KEY (`admin_id`, `menu_id`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');
    }

    public function down(): void
    {
    }
};

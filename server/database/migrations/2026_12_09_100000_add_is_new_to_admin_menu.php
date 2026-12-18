<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * `is_new`: a row a feature install or a seeder planted after the menu existed. The sidebar shows a red dot on it until the owner
     * opens the page, moves it or saves the order (App\Support\MenuNewDot). Additive column, no value is converted.
     */
    public function up(): void
    {
        require_once base_path('database/migrations/support/AddsTableColumns.php');

        \Database\Migrations\Support\AddsTableColumns::add('admin_menu', [
            'is_new' => 'tinyint(1) NOT NULL DEFAULT 0',
        ]);

        // a system already in use (it has a menu and an admin has entered the panel) is settled: what is planted into it from now on is news.
        // A new one is settled by the first admin page opened (MarkMenuPageSeen). The marker is written here by a copy of App\Support\MenuNewDot::settle()
        // (a migration is shipped alone and names no application code; FreezeMigrationCopiesAgreeWithTheOriginalsTest holds the two together).
        if (Schema::hasTable('settings') && Schema::hasTable('admin_operation_log') && DB::table('admin_menu')->exists() && DB::table('admin_operation_log')->exists()) {
            $this->settle();
        }
    }

    /** the marker row of MenuNewDot::SETTLED_KEY; written once, a second call changes nothing */
    private function settle(): void
    {
        if (DB::table('settings')->where('key', 'menu_settled_at')->exists()) {
            return;
        }
        DB::table('settings')->insert(['key' => 'menu_settled_at', 'value' => now()->toDateTimeString(), 'created_at' => now(), 'updated_at' => now()]);
    }

    public function down(): void
    {
    }
};

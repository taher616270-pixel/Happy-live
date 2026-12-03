<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * voice-room/meow-live-backend#715: the "Store Types" screen (order + on/off of the kinds the store sells) gets its sidebar
 * row under Store. No new permission: it is gated by the products screen's own (browse-store to see, edit-store to save).
 *
 * Idempotent; an install without the Store section is left alone (the seeder back-fills the row once it exists).
 * down() removes the row only.
 */
return new class extends Migration
{
    private const URI = 'store-types';

    public function up(): void
    {
        if (! Schema::hasTable('admin_menu') || DB::table('admin_menu')->where('uri', self::URI)->exists()) {
            return;
        }

        $storeId = DB::table('admin_menu')->where('parent_id', 0)->where('title', 'Store')->whereNull('uri')->value('id');
        if (! $storeId) {
            return;
        }

        DB::table('admin_menu')->insert([
            'parent_id' => $storeId,
            'order' => (int) DB::table('admin_menu')->where('parent_id', $storeId)->max('order') + 1,
            'title' => 'Store Types',
            'icon' => '•',
            'uri' => self::URI,
            'permission' => 'browse-store',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        if (! Schema::hasTable('admin_menu')) {
            return;
        }

        $id = DB::table('admin_menu')->where('uri', self::URI)->value('id');
        if ($id) {
            if (Schema::hasTable('admin_role_menu')) {
                DB::table('admin_role_menu')->where('menu_id', $id)->delete();
            }
            DB::table('admin_menu')->where('id', $id)->delete();
        }
    }
};

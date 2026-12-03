<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Owner 2026-11-10: the rooms and the live broadcast are two separate features, each with a panel section of its own; both planted their screens
 * under one root titled "Rooms & Live". The rooms now plant their own root, "Rooms" (slots.panel_menu of VoiceRooms and RoomBackgrounds), and this
 * moves what a server already has: the rows of the rooms' screens (by uri) that sit under "Rooms & Live" go under "Rooms", made with the old
 * root's icon, place and roles when it is missing. A row somebody put elsewhere is not touched. When nothing is left under "Rooms & Live" (the live
 * feature moved its two screens out as well) the old root is removed, with its role links.
 *
 * Before anything moves or goes, the rows are copied to f_voice_rooms__menu_backup and f_voice_rooms__role_menu_backup (as admin_menu and
 * admin_role_menu held them). The panel menu draws itself again by itself: it renews its markup when a write to the menu tables happens (the migration
 * writes them), so no cache is touched here. Safe to run any number of times.
 */
return new class extends Migration
{
    private const URIS = ['rooms', 'categories', 'room-settings', 'room-levels', 'bans-rooms', 'room-reports', 'room-background-manager'];

    public function up(): void
    {
        if (Schema::hasTable('admin_menu') && ! Schema::hasTable('f_voice_rooms__menu_backup')) {
            DB::statement('CREATE TABLE IF NOT EXISTS `f_voice_rooms__menu_backup` LIKE `admin_menu`');
        }
        if (Schema::hasTable('admin_role_menu') && ! Schema::hasTable('f_voice_rooms__role_menu_backup')) {
            DB::statement('CREATE TABLE IF NOT EXISTS `f_voice_rooms__role_menu_backup` LIKE `admin_role_menu`');
        }
        if (! Schema::hasTable('admin_menu') || ! Schema::hasTable('f_voice_rooms__menu_backup')) {
            return;
        }

        $old = DB::table('admin_menu')->where('parent_id', 0)->where('title', 'Rooms & Live')->whereNull('uri')->first();
        if ($old === null) {
            return;
        }

        $moving = DB::table('admin_menu')->where('parent_id', $old->id)->whereIn('uri', self::URIS)->pluck('id')->all();
        if ($moving !== []) {
            $new = DB::table('admin_menu')->where('parent_id', 0)->where('title', 'Rooms')->whereNull('uri')->first();
            if ($new === null) {
                $newId = DB::table('admin_menu')->insertGetId([
                    'parent_id' => 0, 'order' => $old->order, 'title' => 'Rooms', 'icon' => $old->icon, 'uri' => null, 'permission' => $old->permission,
                    'created_at' => now(), 'updated_at' => now(),
                ]);
                if (Schema::hasTable('admin_role_menu')) {
                    foreach (DB::table('admin_role_menu')->where('menu_id', $old->id)->get() as $link) {
                        DB::table('admin_role_menu')->insert(['role_id' => $link->role_id, 'menu_id' => $newId, 'created_at' => now(), 'updated_at' => now()]);
                    }
                }
            } else {
                $newId = $new->id;
            }

            DB::table('f_voice_rooms__menu_backup')->insertOrIgnore(DB::table('admin_menu')->whereIn('id', $moving)->get()->map(fn ($row) => (array) $row)->all());
            DB::table('admin_menu')->whereIn('id', $moving)->update(['parent_id' => $newId, 'updated_at' => now()]);
        }

        // nothing left under the old root: it goes, after a copy of it and of its role links
        if (DB::table('admin_menu')->where('parent_id', $old->id)->doesntExist()) {
            DB::table('f_voice_rooms__menu_backup')->insertOrIgnore([(array) $old]);
            if (Schema::hasTable('admin_role_menu') && Schema::hasTable('f_voice_rooms__role_menu_backup')) {
                DB::table('f_voice_rooms__role_menu_backup')->insertOrIgnore(DB::table('admin_role_menu')->where('menu_id', $old->id)->get()->map(fn ($row) => (array) $row)->all());
                DB::table('admin_role_menu')->where('menu_id', $old->id)->delete();
            }
            DB::table('admin_menu')->where('id', $old->id)->delete();
        }
    }

    /** The copies keep where the rows were; nothing is undone here. */
    public function down(): void
    {
    }
};

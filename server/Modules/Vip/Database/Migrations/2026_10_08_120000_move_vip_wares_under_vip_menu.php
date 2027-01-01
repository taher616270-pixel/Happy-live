<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * voice-room/meow-live-backend#711 (owner 2026-10-08): the VIP products screen (wares-vips) is part of the VIP feature, so its
 * sidebar row moves from the Store section to the VIP section, right after VIP Levels. Only parent_id/order change: the
 * row keeps its id, title and permission (browse-wares-vips), so every role that saw it still sees it (MenuVisibility goes by the
 * permission slug, not by the section).
 *
 * Idempotent; an install without both sections is left alone. down() puts the row back at the end of the Store section.
 */
return new class extends Migration
{
    private const URI = 'wares-vips';

    public function up(): void
    {
        $this->move('VIP', 'ovip');
    }

    public function down(): void
    {
        $this->move('Store', null);
    }

    private function move(string $sectionTitle, ?string $afterUri): void
    {
        if (! Schema::hasTable('admin_menu')) {
            return;
        }

        $section = DB::table('admin_menu')->where('parent_id', 0)->where('title', $sectionTitle)->whereNull('uri')->first();
        $row = DB::table('admin_menu')->where('uri', self::URI)->orderBy('id')->first();

        if (! $section || ! $row || (int) $row->parent_id === (int) $section->id) {
            return;
        }

        $order = (int) DB::table('admin_menu')->where('parent_id', $section->id)->max('order') + 1;

        $after = $afterUri ? DB::table('admin_menu')->where('parent_id', $section->id)->where('uri', $afterUri)->first() : null;
        if ($after) {
            DB::table('admin_menu')->where('parent_id', $section->id)->where('order', '>', $after->order)
                ->update(['order' => DB::raw('`order` + 1')]);
            $order = (int) $after->order + 1;
        }

        DB::table('admin_menu')->where('id', $row->id)->update([
            'parent_id' => $section->id,
            'order' => $order,
            'updated_at' => now(),
        ]);
    }
};

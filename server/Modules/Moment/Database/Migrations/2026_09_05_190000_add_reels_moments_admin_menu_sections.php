<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The moments section of the panel menu (the list page, with its permission `browse-moment`) on a server whose menu has none. It plants nothing
 * of the reels or the old viewer page; rows a server already has from earlier versions of this file are left as they are. Idempotent: every
 * insert is uri-existence-checked. down() removes exactly the rows this migration adds.
 */
return new class extends Migration
{
    private const SECTIONS = [
        [
            'title' => 'Moments',
            'icon' => 'fa-picture-o',
            'children' => [
                'moments' => ['title' => 'Moments List', 'permission' => 'browse-moment'],
            ],
        ],
    ];

    public function up(): void
    {
        if (!Schema::hasTable('admin_menu')) {
            return;
        }

        foreach (self::SECTIONS as $section) {
            $root = DB::table('admin_menu')
                ->where('parent_id', 0)
                ->where('title', $section['title'])
                ->whereNull('uri')
                ->first();

            if ($root) {
                $rootId = $root->id;
            } else {
                $rootId = DB::table('admin_menu')->insertGetId([
                    'parent_id' => 0,
                    'order' => (int) DB::table('admin_menu')->where('parent_id', 0)->max('order') + 1,
                    'title' => $section['title'],
                    'icon' => $section['icon'],
                    'uri' => null,
                    'permission' => null,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }

            $childOrder = (int) DB::table('admin_menu')->where('parent_id', $rootId)->max('order');

            foreach ($section['children'] as $uri => $child) {
                if (DB::table('admin_menu')->where('uri', $uri)->exists()) {
                    continue;
                }

                DB::table('admin_menu')->insert([
                    'parent_id' => $rootId,
                    'order' => ++$childOrder,
                    'title' => $child['title'],
                    'icon' => '•',
                    'uri' => $uri,
                    'permission' => $child['permission'],
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
        }
    }

    public function down(): void
    {
        if (!Schema::hasTable('admin_menu')) {
            return;
        }

        foreach (self::SECTIONS as $section) {
            $childUris = array_keys($section['children']);

            $menuIds = DB::table('admin_menu')->whereIn('uri', $childUris)->pluck('id')->all();

            $rootId = DB::table('admin_menu')
                ->where('parent_id', 0)
                ->where('title', $section['title'])
                ->whereNull('uri')
                ->value('id');

            if ($rootId) {
                $menuIds[] = $rootId;
            }

            if (empty($menuIds)) {
                continue;
            }

            if (Schema::hasTable('admin_role_menu')) {
                DB::table('admin_role_menu')->whereIn('menu_id', $menuIds)->delete();
            }

            DB::table('admin_menu')->whereIn('id', $menuIds)->delete();
        }
    }
};

<?php

namespace Modules\Mall\Tests\Support;

/**
 * The Store section of the admin menu is the features' own (slots.panel_menu of their feature.json), no longer a section of
 * the base seeder's tree(): this reads it back the way the old tests read tree() and URI_PERMISSION.
 */
final class StoreMenu
{
    /** @return array{children: array<string,string>, permissions: array<string,string>} title => uri, uri => permission */
    public static function read(): array
    {
        $children = [];
        $permissions = [];
        foreach (glob(base_path('Modules/*/feature.json')) ?: [] as $file) {
            $manifest = json_decode((string) file_get_contents($file), true);
            foreach ($manifest['slots']['panel_menu'] ?? [] as $section) {
                if ($section['title'] !== 'Store') {
                    continue;
                }
                foreach ($section['children'] as $leaf) {
                    $children[$leaf['title']] = $leaf['uri'];
                    $permissions[$leaf['uri']] = $leaf['permission'];
                }
            }
        }

        return ['children' => $children, 'permissions' => $permissions];
    }

    /** plants the Store section when the test database has none (the base seeder no longer does) and returns its id */
    public static function ensureSection(): int
    {
        $id = \Illuminate\Support\Facades\DB::table('admin_menu')->where('parent_id', 0)->where('title', 'Store')->whereNull('uri')->value('id');

        return (int) ($id ?: \Illuminate\Support\Facades\DB::table('admin_menu')->insertGetId([
            'parent_id' => 0, 'order' => 21, 'title' => 'Store', 'icon' => 'fa-shopping-cart', 'uri' => null, 'created_at' => now(), 'updated_at' => now(),
        ]));
    }
}

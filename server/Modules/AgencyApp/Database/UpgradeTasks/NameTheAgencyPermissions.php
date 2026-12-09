<?php

declare(strict_types=1);

namespace Modules\AgencyApp\Database\UpgradeTasks;

use App\Contracts\FeatureUpgradeTask;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Four permissions of this feature were declared with no name (agencies.browse-target-settings, agencies.edit-target-settings,
 * agencies.suspend-agency, agencies.delete-agency): a server that installed them holds the name the installer derived from the slug
 * ("Agencies suspend agency") and no Arabic, and the role screen shows that English text in every language. Their names are translation
 * keys now (feature.json), which a fresh install plants; a row planted before gets the same two texts here, once, and only while it still
 * carries the derived name and no Arabic (a name an admin chose is kept). The name column is unique: a name another row already has is
 * left alone. The texts are read from this feature's own language files, so the task needs no provider booted.
 */
class NameTheAgencyPermissions implements FeatureUpgradeTask
{
    /** slug => the key (in Resources/lang/<code>/feature.php) of its name */
    public const NAMES = [
        'agencies.browse-target-settings' => 'permissions.browse_target_settings',
        'agencies.edit-target-settings' => 'permissions.edit_target_settings',
        'agencies.suspend-agency' => 'permissions.suspend_agency',
        'agencies.delete-agency' => 'permissions.delete_agency',
    ];

    public function run(): int
    {
        if (! Schema::hasTable('admin_permissions')) {
            return 0;
        }
        $done = 0;
        foreach (self::NAMES as $slug => $key) {
            $row = DB::table('admin_permissions')->where('slug', $slug)->first(['id', 'name', 'name_ar']);
            if ($row === null || trim((string) $row->name_ar) !== '' || ! in_array((string) $row->name, [self::derived($slug), $slug], true)) {
                continue;
            }
            $en = self::text('en', $key);
            if ($en === null || DB::table('admin_permissions')->where('name', $en)->where('id', '!=', $row->id)->exists()) {
                continue;
            }
            $done += DB::table('admin_permissions')->where('id', $row->id)->update(['name' => $en, 'name_ar' => self::text('ar', $key), 'updated_at' => now()]);
        }

        return $done;
    }

    /** the name the installer writes for a permission declared without one (PanelSlotsApplier::permissionRows) */
    public static function derived(string $slug): string
    {
        return ucfirst(str_replace(['-', '.', '_'], ' ', $slug));
    }

    private static function text(string $language, string $key): ?string
    {
        $file = dirname(__DIR__, 2) . "/Resources/lang/{$language}/feature.php";
        $lines = is_file($file) ? include $file : [];
        $text = data_get(is_array($lines) ? $lines : [], $key);

        return is_string($text) && trim($text) !== '' ? $text : null;
    }
}

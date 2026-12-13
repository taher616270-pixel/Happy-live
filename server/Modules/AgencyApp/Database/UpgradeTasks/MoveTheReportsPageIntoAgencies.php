<?php

declare(strict_types=1);

namespace Modules\AgencyApp\Database\UpgradeTasks;

use App\Contracts\FeatureUpgradeTask;
use App\Features\PanelSettingsLast;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Owner 2026-11-29: the Reports page (uri `reports`: the host report and the agencies report, with their Excel exports) is an agencies page, so it
 * sits at the end of the Agencies section as "Agencies & Hosts Reports" and the section Reports, which held only it, goes. A server that planted the
 * old menu keeps the page under that section: the row moves (same row, same id, so the links of roles to it and the feature's panel record stay), takes
 * the new title only while it still has the old one ("Reports"), and the roles that see it are linked to the Agencies section too (a section hides its
 * pages from a role that does not see it). A row the admin arranged himself (arranged = 1) is left where he put it. The old section is removed only
 * when it is empty, with its links and its record. The owner's rule (11-05) that a section ends with its settings page is applied after the move
 * (`PanelSettingsLast`), so the page comes before "Agency Settings" as on a fresh install. Nothing else is touched: the permission, the route, the page
 * and the data stay as they are.
 */
class MoveTheReportsPageIntoAgencies implements FeatureUpgradeTask
{
    public const URI = 'reports';

    public const OLD_TITLE = 'Reports';

    public const NEW_TITLE = 'Agencies & Hosts Reports';

    public function run(): int
    {
        if (! Schema::hasTable('admin_menu')) {
            return 0;
        }
        $done = 0;
        DB::transaction(function () use (&$done): void {
            $leaf = DB::table('admin_menu')->where('uri', self::URI)->orderBy('id')->first();
            // the section the agencies pages sit in (the admin may have renamed it): the parent of its first page, a top-level section
            $target = DB::table('admin_menu as leaf')->join('admin_menu as sec', 'sec.id', '=', 'leaf.parent_id')
                ->where('leaf.uri', 'agencies')->where('sec.parent_id', 0)->whereNull('sec.uri')
                ->orderBy('leaf.id')->first(['sec.id as id']);
            if ($leaf === null || $target === null || (int) $leaf->parent_id === (int) $target->id) {
                return;
            }
            if (Schema::hasColumn('admin_menu', 'arranged') && (int) ($leaf->arranged ?? 0) === 1) {
                return;
            }
            $update = [
                'parent_id' => (int) $target->id,
                'order' => (int) DB::table('admin_menu')->where('parent_id', $target->id)->max('order') + 1,
                'updated_at' => now(),
            ];
            if ($leaf->title === self::OLD_TITLE) {
                $update['title'] = self::NEW_TITLE;
            }
            DB::table('admin_menu')->where('id', $leaf->id)->update($update);
            $done++;

            if (Schema::hasTable('admin_role_menu')) {
                $have = DB::table('admin_role_menu')->where('menu_id', $target->id)->pluck('role_id')->all();
                foreach (DB::table('admin_role_menu')->where('menu_id', $leaf->id)->pluck('role_id')->all() as $role) {
                    if (! in_array($role, $have, true)) {
                        DB::table('admin_role_menu')->insert(['role_id' => $role, 'menu_id' => (int) $target->id]);
                    }
                }
            }

            $old = DB::table('admin_menu')->where('id', $leaf->parent_id)->where('parent_id', 0)->whereNull('uri')->where('title', self::OLD_TITLE)->first();
            if ($old !== null && ! DB::table('admin_menu')->where('parent_id', $old->id)->exists()) {
                if (Schema::hasTable('admin_role_menu')) {
                    DB::table('admin_role_menu')->where('menu_id', $old->id)->delete();
                }
                if (Schema::hasTable('feature_panel_rows')) {
                    DB::table('feature_panel_rows')->where('feature_slug', 'agencies')->where('kind', 'menu')->where('ref_id', $old->id)->delete();
                }
                DB::table('admin_menu')->where('id', $old->id)->delete();
                $done++;
            }
            PanelSettingsLast::apply();
        });

        return $done;
    }
}

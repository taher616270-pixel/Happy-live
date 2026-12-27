<?php

namespace Modules\AgencyApp\Database\UpgradeTasks;

use App\Contracts\FeatureUpgradeTask;
use App\Features\ModuleStatuses;
use App\Features\PanelMenuGate;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Owner 2026-11-24: the agency prizes are the ranking's (the Agency board of the ranking prizes, paid to the owner's bag), so the old tribe rewards
 * add-on (tribe_reward, a child of this feature: its periods, places and prizes, its own agency ranking, its distribution and the members' send
 * button) is removed with no copy left. A server that had it keeps three leftovers: its app_features row, the entry TribeReward in
 * modules_statuses.json for a folder that is gone, and its panel menu row (Tribe Periods) that opens a page no longer there. They are closed here,
 * once, in the upgrade that brings the removal: the row is closed, never deleted; the menu row goes with its role links and the feature's panel
 * records. Its section (Other) is not the add-on's and stays. The old tables (tribe_periods, tribe_tops, tribe_rewards, agency_rewards) are not read
 * or written: they were empty on every client and stay as they are.
 */
class RetireTheTribeRewardAddOn implements FeatureUpgradeTask
{
    public const SLUG = 'tribe_reward';

    public const MODULE = 'TribeReward';

    /** the add-on's own menu row (its panel_menu) */
    public const MENU_URIS = ['tribe_periods'];

    public function run(): int
    {
        $done = 0;
        if (Schema::hasTable('app_features')) {
            $done += DB::table('app_features')->where('slug', self::SLUG)->where('status', '!=', 0)->update(['status' => 0, 'updated_at' => now()]);
        }
        // an entry for a folder that is gone switches nothing on: it is put off (a development copy of the switch file carries it too)
        $statuses = $this->statuses();
        if ($statuses !== null && ($statuses->all()[self::MODULE] ?? false) === true) {
            $statuses->disable(self::MODULE);
            $done++;
        }

        return $done + $this->removeItsMenuRows();
    }

    /** its menu row, the links of roles to it and the feature's panel records. Answers the rows deleted */
    private function removeItsMenuRows(): int
    {
        if (! Schema::hasTable('admin_menu')) {
            return 0;
        }
        $deleted = 0;
        DB::transaction(function () use (&$deleted): void {
            $ids = DB::table('admin_menu')->whereIn('uri', self::MENU_URIS)->pluck('id')->map(fn ($id) => (int) $id)->all();
            if ($ids !== []) {
                if (Schema::hasTable('admin_role_menu')) {
                    DB::table('admin_role_menu')->whereIn('menu_id', $ids)->delete();
                }
                $deleted += DB::table('admin_menu')->whereIn('id', $ids)->delete();
            }
            if (Schema::hasTable('feature_panel_rows')) {
                DB::table('feature_panel_rows')->where('feature_slug', self::SLUG)->delete();
            }
        });
        if ($deleted > 0) {
            PanelMenuGate::forget();
        }

        return $deleted;
    }

    private function statuses(): ?ModuleStatuses
    {
        $file = (string) config('modules.activators.file.statuses-file', base_path('modules_statuses.json'));

        return is_file($file) ? new ModuleStatuses($file, base_path('Modules')) : null;
    }
}

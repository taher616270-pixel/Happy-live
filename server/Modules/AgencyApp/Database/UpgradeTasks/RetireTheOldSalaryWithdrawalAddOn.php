<?php

namespace Modules\AgencyApp\Database\UpgradeTasks;

use App\Contracts\FeatureUpgradeTask;
use App\Features\ModuleStatuses;
use App\Features\PanelMenuGate;
use App\Support\FeatureCalls;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Owner 2026-11-13: the old salary withdrawal system (the add-on salary_withdrawal, a child of this feature) is removed. A server that had it keeps
 * three leftovers: its app_features row (open), the entry SalaryWithdrawal=true in modules_statuses.json for a folder that is gone, and its two
 * panel menu rows (Withdrawal Settings, Withdrawal Methods) that open pages no longer there. They are closed here, once, in the upgrade that
 * brings the removal: the row is closed, never deleted; the menu rows go with their role links and their records, and their section
 * (Withdrawals) with them when no other row is left in it. The old tables are not read or written.
 *
 * Closing the open row is refused (the task is not recorded, so the next upgrade tries again) while the withdrawal feature says an old request is
 * not settled (`withdrawal.old_move_blockers`: an open dispute or an anomaly the move of the old requests left for the admin), and while nobody
 * answers that question (the withdrawal feature is not installed or is off): the old requests are moved by the withdrawal feature, so without it
 * nobody knows. A server with no open row (it never had the add-on) is not asked; its stale switch file entry, if any, is just put off.
 */
class RetireTheOldSalaryWithdrawalAddOn implements FeatureUpgradeTask
{
    public const SLUG = 'salary_withdrawal';

    public const MODULE = 'SalaryWithdrawal';

    public const BLOCKERS_CALL = 'withdrawal.old_move_blockers';

    /** the add-on's own menu rows (its panel_menu), and the section they were in */
    public const MENU_URIS = ['withdrawal-settings', 'withdraw-types'];

    public const MENU_SECTION = 'Withdrawals';

    public function run(): int
    {
        $rowOpen = Schema::hasTable('app_features') && DB::table('app_features')->where('slug', self::SLUG)->where('status', '!=', 0)->exists();
        $statuses = $this->statuses();
        $moduleOn = $statuses !== null && ($statuses->all()[self::MODULE] ?? false) === true;

        $done = 0;
        // the open switch is what the apps read: it is closed only once no old request is left open
        if ($rowOpen) {
            $this->refuseWhileAnOldRequestIsOpen();
            $done += DB::table('app_features')->where('slug', self::SLUG)->where('status', '!=', 0)->update(['status' => 0, 'updated_at' => now()]);
        }
        // an entry for a folder that is gone switches nothing on: it is put off whatever the old requests say (a development copy of the
        // switch file carries it too, with no row to close)
        if ($moduleOn) {
            $statuses->disable(self::MODULE);
            $done++;
        }
        $done += $this->removeItsMenuRows();

        return $done;
    }

    /** its menu rows, the links of roles to them and its menu records; its section too once nothing is left in it. Answers the rows deleted */
    private function removeItsMenuRows(): int
    {
        if (! Schema::hasTable('admin_menu')) {
            return 0;
        }
        $deleted = 0;
        DB::transaction(function () use (&$deleted): void {
            $leaves = DB::table('admin_menu')->whereIn('uri', self::MENU_URIS)->get(['id', 'parent_id']);
            $ids = $leaves->pluck('id')->map(fn ($id) => (int) $id)->all();
            if ($ids !== []) {
                if (Schema::hasTable('admin_role_menu')) {
                    DB::table('admin_role_menu')->whereIn('menu_id', $ids)->delete();
                }
                $deleted += DB::table('admin_menu')->whereIn('id', $ids)->delete();
            }
            // the section they were in, only when it is the add-on's (no uri, its title) and nothing of another feature is left in it
            $sections = DB::table('admin_menu')->whereIn('id', $leaves->pluck('parent_id')->filter()->unique()->all())
                ->whereNull('uri')->where('title', self::MENU_SECTION)->pluck('id');
            foreach ($sections as $section) {
                if (DB::table('admin_menu')->where('parent_id', $section)->exists()) {
                    continue;
                }
                if (Schema::hasTable('admin_role_menu')) {
                    DB::table('admin_role_menu')->where('menu_id', $section)->delete();
                }
                $deleted += DB::table('admin_menu')->where('id', $section)->delete();
            }
            if (Schema::hasTable('feature_panel_rows')) {
                DB::table('feature_panel_rows')->where(['feature_slug' => self::SLUG, 'kind' => 'menu'])->delete();
            }
        });
        if ($deleted > 0) {
            PanelMenuGate::forget();
        }

        return $deleted;
    }

    private function refuseWhileAnOldRequestIsOpen(): void
    {
        if (! FeatureCalls::has(self::BLOCKERS_CALL)) {
            throw new \RuntimeException('the old salary withdrawal requests are moved by the withdrawal feature, which does not answer ' . self::BLOCKERS_CALL . ' here (not installed or off): install and switch on the withdrawal feature, then run the upgrade again');
        }

        $blockers = FeatureCalls::call(self::BLOCKERS_CALL, null);
        $count = is_array($blockers) ? ($blockers['count'] ?? null) : null;
        if (! is_int($count) || $count < 0) {
            throw new \RuntimeException(self::BLOCKERS_CALL . ' answered something that is not a count: the add-on is not retired');
        }
        if ($count > 0) {
            throw new \RuntimeException("{$count} old salary withdrawal request(s) (" . ($blockers['amount'] ?? '?') . ' USD) are still open after the move to the withdrawal requests (an open dispute or an anomaly): settle them, then run the upgrade again');
        }
    }

    private function statuses(): ?ModuleStatuses
    {
        $file = (string) config('modules.activators.file.statuses-file', base_path('modules_statuses.json'));

        return is_file($file) ? new ModuleStatuses($file, base_path('Modules')) : null;
    }
}

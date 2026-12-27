<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Features\FeatureInstallRefused;
use App\Features\FeatureInstaller;
use App\Features\ModulesPath;
use App\Features\PanelSlotsApplier;
use App\Models\NotificationTemplate;
use App\Services\Notifications\NotificationTemplates;
use Illuminate\Console\Command;

/**
 * An installed feature whose feature.json grew after the install (a new menu page, permission or default setting) gets the new
 * rows here: panel slots are applied at feature:install only, so without this a shipped update never reaches a buyer who already
 * has the feature. Insert-if-missing and nothing else on a server that is already running:
 *  - no row is changed, moved or deleted (a new section goes to the end of its level; appgo:sync-menu-order puts it in place);
 *  - a new permission gets its types but is granted to no existing role: who gets it is the server owner's decision, and the
 *    report names the roles the manifest suggests;
 *  - the notifications the manifest declares (slots.notification_types) that have no row yet are planted the same way (a row an admin
 *    edited is never touched);
 *  - the migrations of the module that have not run yet are run (the same scan and guard as the install), before the rows;
 *  - no seeder or backfill runs (those stay with feature:install); the feature's slots.data.upgrade_tasks run once, after the migrations and the rows (a failing one stops that feature only: its version and the task are not recorded, the others go on and the command fails at the end);
 *  - a recorded row the manifest no longer names is only reported;
 *  - a feature that needs one that is not on disk is not touched: named alone it is refused, with --all it is skipped with a warning that says what to do, and the skip alone does not fail the run.
 * One feature that cannot be upgraded does not stop the others: the command goes on and exits with FAILURE at the end, naming
 * the ones that failed. Dry-run unless --apply.
 */
class FeatureUpgrade extends Command
{
    protected $signature = 'feature:upgrade {feature? : slug or module folder}
        {--all : every installed feature}
        {--apply : actually plant the missing rows (default is a dry-run report)}
        {--allow-downgrade : accept a module older than the version recorded as installed here (refused otherwise)}';

    /** opens the last lines of a run that left features behind (the names, then why for each); AppSync hands them on from here */
    public const NOT_UPGRADED = 'Not upgraded: ';

    protected $description = 'Plant the panel rows (menu, permissions, settings) an installed feature gained since its install; never changes data (dry-run unless --apply)';

    public function handle(): int
    {
        $wanted = $this->argument('feature');
        if (($wanted === null) === (! $this->option('all'))) {
            $this->error('Name one feature, or pass --all.');

            return self::FAILURE;
        }

        $installer = app(FeatureInstaller::class, [
            'modulesPath' => ModulesPath::get(),
            'statusesFile' => (string) config('modules.activators.file.statuses-file', base_path('modules_statuses.json')),
        ]);

        try {
            return $installer->withLock(fn () => $this->upgrade($installer, $wanted === null ? null : (string) $wanted));
        } catch (FeatureInstallRefused $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }
    }

    private function upgrade(FeatureInstaller $installer, ?string $wanted): int
    {
        $apply = (bool) $this->option('apply');
        if ($wanted === null) {
            // a feature still under test that the switch file of an old single-application server has on: closed here, its data stays
            foreach ($installer->closeUnreleased($apply) as $slug) {
                $this->warn("{$slug}  " . ($apply ? 'switched OFF' : 'would be switched OFF') . '  (no signed build yet; its tables and rows are untouched)');
            }
        }
        $installed = $installer->installed($wanted);
        if ($installed === []) {
            if ($wanted !== null) {
                $this->error("{$wanted} is not an installed feature.");

                return self::FAILURE;
            }
            $this->info('No installed feature.');

            return self::SUCCESS;
        }

        $applier = new PanelSlotsApplier();
        $planted = 0;
        $failed = [];
        $reasons = [];
        $baseChanged = [];
        $skipped = [];
        $others = null;
        foreach ($installed as $slug => $manifest) {
            try {
                // the signed build only: a module that was changed, forged or copied from another folder neither plans nor plants
                if (($why = $installer->signatureProblem($slug)) !== null) {
                    throw new FeatureInstallRefused($why);
                }
                if (! $this->option('allow-downgrade') && ($down = $installer->downgradeProblem($slug, $manifest)) !== null) {
                    throw new FeatureInstallRefused($down);
                }
                if (($why = $installer->baseProblem($slug, $manifest)) !== null) {
                    throw new FeatureInstallRefused($why);
                }
                // it needs a feature that is not on disk, so it does not load: none of its migrations or rows
                if (($why = $installer->missingRequirement($slug)) !== null) {
                    if ($wanted !== null) {
                        throw new FeatureInstallRefused($why);
                    }
                    $skipped[] = $why;
                    continue;
                }
                $requires = $installer->requiresProblems($slug, $manifest);
                foreach ($requires['warnings'] as $warning) {
                    $this->warn($warning);
                }
                if ($requires['errors'] !== []) {
                    throw new FeatureInstallRefused(implode("
", $requires['errors']));
                }
                // the migrations first: the rows and the code that follow may need the columns they add
                foreach ($installer->migrateInstalled($slug, $manifest, $apply) as $name) {
                    $this->line("{$slug}  " . ($apply ? 'migrates' : 'would migrate') . "  {$name}");
                }
                $plan = $applier->plan($manifest, $slug);
                foreach ($plan['plant'] as $row) {
                    $this->line("{$slug}  " . ($apply ? 'plants' : 'would plant') . "  {$row}");
                }
                foreach ($plan['withheld'] as $grant) {
                    $this->warn("{$slug}  suggested for a role, not granted (grant it in the role editor if wanted)  {$grant}");
                }
                foreach ($plan['renamed'] as $row) {
                    $this->line("{$slug}  " . ($apply ? 'renames' : 'would rename') . "  {$row}");
                }
                if ($apply && ($plan['plant'] !== [] || $plan['withheld'] !== [] || $plan['renamed'] !== [])) {
                    $planted += array_sum($applier->apply($manifest, $slug, true));
                }
                // a menu row the feature dropped from its feature.json goes (the owner's rule: removed from the code = deleted); the new pages above went to the end
                $others ??= $installer->installed(null);
                $pruned = $applier->prune($manifest, $slug, array_diff_key($others, [$slug => 1]), $apply);
                foreach ($pruned as $row) {
                    $this->line("{$slug}  " . ($apply ? 'deletes' : 'would delete') . "  {$row}  (no longer in feature.json)");
                }
                foreach (array_diff($plan['gone'], $pruned) as $row) {
                    $this->warn("{$slug}  recorded but no longer in feature.json (left as it is)  {$row}");
                }
                [$notifications] = NotificationTemplates::parseSlot($manifest['slots']['notification_types'] ?? [], $slug);
                $missing = array_diff(array_keys($notifications), NotificationTemplate::query()->whereIn('key', array_keys($notifications))->pluck('key')->all());
                foreach ($missing as $key) {
                    $this->line("{$slug}  " . ($apply ? 'plants' : 'would plant') . "  notification {$key}");
                }
                if ($apply) {
                    $planted += NotificationTemplates::plant($notifications, $slug);
                }
                // slots.data.upgrade_tasks: once, after the migrations and the rows; a failing one stops the whole run (the version is not recorded, the task is not)
                if ($apply) {
                    foreach (\App\Features\UpgradeTasks::run($slug, $manifest) as $task => $count) {
                        $this->line("{$slug}  ran  {$task}  ({$count})");
                    }
                } else {
                    foreach (\App\Features\UpgradeTasks::plannedFor($slug, $manifest) as $task) {
                        $this->line("{$slug}  would run  {$task}");
                    }
                }
                if ($apply) {
                    $installer->recordVersion($slug, $manifest);
                }
            } catch (\App\Features\UpgradeTaskFailed $e) {
                // this feature only: its version and the task are not recorded; the others go on, and the command fails at the end naming it
                $failed[] = $slug;
                $this->error($reasons[] = $e->getMessage());
            } catch (\App\Features\BaseTableChanged $e) {
                // the feature's migration changed base structure: it is not upgraded, and the columns are not "ensured" after it (see below)
                $failed[] = $slug;
                $baseChanged[] = $slug;
                $this->error($reasons[] = $e->getMessage());
            } catch (\Throwable $e) {
                $failed[] = $slug;
                $this->error($reasons[] = "{$slug}: " . ($e instanceof FeatureInstallRefused ? $e->getMessage() : get_class($e) . ' - ' . mb_substr($e->getMessage(), 0, 200)));
            }
        }

        // every migration of the run is done: a column an installed feature owns on user_settings that a later feature's old migration removed
        // comes back (add-only; the whole set of installed features, not only the one named, because the one that dropped it may be another)
        // A feature whose migration changed base structure (BaseTableChanged) says "restore from the backup": a column put back EMPTY now would hide what
        // that restore has to bring back, so nothing is ensured after one, and the message says so.
        try {
            if ($baseChanged !== []) {
                $this->warn('Owned user_settings columns were not checked: ' . implode(', ', $baseChanged) . ' changed existing base structure. Restore from the backup first, then run feature:upgrade again.');
            } else {
                foreach ($installer->ensureOwnedUserSettingsColumns(null, $apply) as $column) {
                    $this->line('  ' . ($apply ? 'adds the owned column' : 'would add the owned column') . "  {$column}");
                }
                foreach ($installer->ownedColumnFailures() as $column => $why) {
                    $failed[] = $column;
                    $this->error($reasons[] = "{$column}: {$why}");
                }
            }
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::error('feature:upgrade: the owned user_settings columns step failed', ['exception' => $e]);
            $failed[] = 'owned user_settings columns';
            $this->error($reasons[] = 'owned user_settings columns: ' . get_class($e) . ' (the message is in the log)');
        }
        foreach ($skipped as $why) {
            $this->warn('Skipped: ' . $why);
        }
        if ($failed !== []) {
            // said again after everything else: the first time may be hundreds of lines up
            $this->error(self::NOT_UPGRADED . implode(', ', $failed) . '. The other features were handled.');
            foreach ($reasons as $reason) {
                $this->error($reason);
            }

            return self::FAILURE;
        }
        if ($apply) {
            app(\App\Features\PostChangeRefresh::class)->afterChange($this);
        }
        $this->info($apply ? "Done: {$planted} row(s) planted. Nothing was changed or deleted." : 'Dry-run only. Nothing was changed. Re-run with --apply to plant the rows above.');

        return self::SUCCESS;
    }
}

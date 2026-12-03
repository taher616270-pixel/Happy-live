<?php

declare(strict_types=1);

namespace App\Contracts;

/**
 * What a feature does ONCE after its migrations have run, in the same feature:install or feature:upgrade --apply that ran them, for work that
 * cannot be a migration because it needs what the application registers at run time (the registry of add-ons, the gateways' packages...), and
 * a migration may not use application code. Listed in feature.json under slots.data.upgrade_tasks by full class name
 * (Modules\<Module>\Database\UpgradeTasks\<Name>).
 *
 * The base writes a row to feature_upgrade_tasks (feature slug + class) when run() returns, and never runs that class again for that feature,
 * however many times the upgrade is run. If run() throws, nothing is written, the upgrade stops with the message and the next run tries it again:
 * so it should be safe to run again after a stop half way (it is not asked to be idempotent once it has returned).
 *
 * On install the task runs before the module is switched on (like seeders and backfills); on upgrade the module is already on. Either way do not
 * rely on the feature's own provider having booted in this process.
 */
interface FeatureUpgradeTask
{
    /** @return int how many things it did (rows closed, counters rebuilt...), for the report */
    public function run(): int;
}

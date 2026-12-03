<?php

declare(strict_types=1);

namespace App\Contracts;

/**
 * What a feature does once at install to account for what already happened before it was there (awards for charges made
 * last month, ...). Listed in feature.json under slots.data.backfills by full class name and run by feature:install after the
 * feature's seeders and before the module is switched on.
 *
 * It must be IDEMPOTENT (a second run finds nothing to do) and must not rely on the feature's provider having booted: the module
 * is not enabled yet, so listeners, routes and commands of the feature do not exist in this process.
 */
interface FeatureBackfill
{
    /** @return int how many things it did (rows granted, counters rebuilt...), for the install report */
    public function run(): int;
}

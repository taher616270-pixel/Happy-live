<?php

namespace Modules\Levels\Tests\Support;

use Nwidart\Modules\Facades\Module;

/**
 * Some of the levels' tests read what OTHER features answer (the gift ledger, the VIP catalogue, the charge total): they
 * run when those features are installed and say so when they are not, so the levels alone are judged only by their own behaviour.
 */
trait RequiresFeatures
{
    protected function requireFeatures(string ...$modules): void
    {
        foreach ($modules as $module) {
            if (!(Module::has($module) && Module::isEnabled($module))) {
                $this->markTestSkipped("needs the {$module} feature installed");
            }
        }
    }
}

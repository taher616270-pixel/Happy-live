<?php

namespace Modules\Profile\Tests\Support;

use Nwidart\Modules\Facades\Module;

/**
 * Some of the profile's tests read what OTHER features answer (the VIP colour, the level ladder, the agencies): they run when
 * those features are installed and say so when they are not, so the profile alone is judged only by its own behaviour.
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

<?php

namespace Modules\GamesUtd\Tests\Support;

use Nwidart\Modules\Facades\Module;

/**
 * For tests that read what ANOTHER feature keeps: they run when that feature is installed and open, and say so when
 * it is not.
 */
trait RequiresFeatures
{
    protected function requireFeatures(string ...$modules): void
    {
        foreach ($modules as $module) {
            if (! (Module::has($module) && Module::isEnabled($module))) {
                $this->markTestSkipped("needs the {$module} feature installed");
            }
        }
    }
}

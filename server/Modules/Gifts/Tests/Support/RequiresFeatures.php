<?php

namespace Modules\Gifts\Tests\Support;

use Nwidart\Modules\Facades\Module;

/**
 * Some of this feature's tests need what OTHER features keep (the places a gift is sent at, the levels' ladder, the agencies' diamonds, the
 * wallet's columns): they run when those features are installed and say so when they are not, so the gifts alone are judged only by their
 * own behaviour.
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

<?php

namespace Modules\Mall\Tests\Support;

use Nwidart\Modules\Facades\Module;

/**
 * Some of the bag's tests read what OTHER features answer (the VIP rows, the special ID styles, the store's routes): a test class lists them in
 * `$needsFeatures` (or a test calls `requireFeatures()`) and runs when they are installed and open, and says so when they are not, so the bag
 * alone is judged by its own behaviour.
 */
trait RequiresFeatures
{
    protected function setUpRequiresFeatures(): void
    {
        $this->requireFeatures(...(property_exists($this, 'needsFeatures') ? $this->needsFeatures : []));
    }

    protected function requireFeatures(string ...$modules): void
    {
        foreach ($modules as $module) {
            if (! (Module::has($module) && Module::isEnabled($module))) {
                $this->markTestSkipped("needs the {$module} feature installed");
            }
        }
    }
}

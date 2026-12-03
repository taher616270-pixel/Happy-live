<?php

namespace Modules\Live\Tests\Support;

use Nwidart\Modules\Facades\Module;

/**
 * Some of this feature's tests read what OTHER features answer (their tables, their columns, their answers): a test class lists them in
 * `$needsFeatures` (or a test calls `requireFeatures()`) and runs when they are installed and open, and says so when they are not, so the feature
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

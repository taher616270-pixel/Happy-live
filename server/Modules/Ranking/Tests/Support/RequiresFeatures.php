<?php

namespace Modules\Ranking\Tests\Support;

use Nwidart\Modules\Facades\Module;

/**
 * A ranking test may read what ANOTHER feature owns (the agency columns and rows): a test class lists them in
 * `$needsFeatures` (or a test calls `requireFeatures()`) and runs when they are installed and open, and says so when they are not, so the ranking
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

<?php

namespace Modules\Vip\Tests\Support;

use Nwidart\Modules\Facades\Module;

/**
 * A test of the VIP that reads or writes the store's rows (packs, wares, the wear service) runs where the store is installed and open,
 * and is skipped by name where it is not: the VIP alone is judged by its own tests. `$needsFeatures` adds more features to the list,
 * and a test may call `requireFeatures()` for one more.
 *
 * A file that holds both kinds lists the store ones in `$storeTests` (method names): only those are skipped, the rest run on the VIP alone.
 */
trait RequiresTheStore
{
    protected function setUpRequiresTheStore(): void
    {
        if (property_exists($this, 'storeTests') && ! in_array($this->name(), $this->storeTests, true)) {
            return;
        }

        $this->requireFeatures('Vip', 'Mall', ...(property_exists($this, 'needsFeatures') ? $this->needsFeatures : []));
    }

    protected function requireFeatures(string ...$modules): void
    {
        foreach (array_unique($modules) as $module) {
            if (! (Module::has($module) && Module::isEnabled($module))) {
                $this->markTestSkipped("needs the {$module} feature installed");
            }
        }
    }
}

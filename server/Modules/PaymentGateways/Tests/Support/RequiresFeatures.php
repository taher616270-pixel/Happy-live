<?php

namespace Modules\PaymentGateways\Tests\Support;

use App\Features\FeatureInstaller;
use Nwidart\Modules\Facades\Module;

/**
 * Some of the gateways' tests read what OTHER features own (the charging agency's screens, the agencies' tables, the dollar wallet): a test class
 * lists them in `$needsFeatures` (or a test calls `requireFeatures()`) and runs when they are installed and on, and says so when they are not,
 * so the gateways alone are judged by their own behaviour.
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

            // a module that is on but whose feature was never installed here has none of its tables and columns (the database is the judge)
            if ((new FeatureInstaller(base_path('Modules'), (string) config('modules.activators.file.statuses-file', base_path('modules_statuses.json'))))->installed($module) === []) {
                $this->markTestSkipped("the {$module} feature is on but not installed here: feature:install {$module}");
            }
        }
    }
}

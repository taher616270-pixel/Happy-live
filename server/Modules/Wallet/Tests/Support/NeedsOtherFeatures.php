<?php

namespace Modules\Wallet\Tests\Support;

use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;

/**
 * A test that walks a screen or a table another feature owns says so and is skipped, with the reason, on a server where that feature is not
 * installed (base + wallet alone). The wallet's own tests never call this.
 */
trait NeedsOtherFeatures
{
    /**
     * @param  list<string>  $columns  'table.column' or 'table'
     * @param  list<string>  $uris  admin/ or api path prefixes a route must start with
     * @param  list<string>  $views
     */
    protected function needs(array $columns = [], array $uris = [], array $views = [], array $routeNames = []): void
    {
        foreach ($columns as $spec) {
            [$table, $column] = array_pad(explode('.', $spec, 2), 2, null);
            if (! Schema::hasTable($table) || ($column !== null && ! Schema::hasColumn($table, $column))) {
                $this->markTestSkipped("needs {$spec} (a feature that is not installed here)");
            }
        }
        foreach ($uris as $uri) {
            $found = false;
            foreach (Route::getRoutes()->getRoutes() as $route) {
                if (str_starts_with($route->uri(), ltrim($uri, '/'))) {
                    $found = true;
                    break;
                }
            }
            if (! $found) {
                $this->markTestSkipped("needs the route {$uri} (a feature that is not installed here)");
            }
        }
        foreach ($routeNames as $name) {
            if (! Route::has($name)) {
                $this->markTestSkipped("needs the route {$name} (a feature that is not installed here)");
            }
        }
        foreach ($views as $view) {
            if (! view()->exists($view)) {
                $this->markTestSkipped("needs the view {$view} (a feature that is not installed here)");
            }
        }
    }

    /** @param string ...$modules module names a test reads (e.g. 'Vip'): skipped, with the reason, where one is not an enabled module (Module::has and Module::isEnabled) */
    protected function needsFeatures(string ...$modules): void
    {
        foreach ($modules as $module) {
            if (! (\Nwidart\Modules\Facades\Module::has($module) && \Nwidart\Modules\Facades\Module::isEnabled($module))) {
                $this->markTestSkipped("needs the {$module} module enabled (Module::isEnabled)");
            }
        }
    }
}

<?php

namespace App\Providers;

use App\Features\FeatureRegistry;
use App\Features\PanelScreensRegistrar;
use App\Support\Routing\PortalScreens;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

/**
 * Defines Route::portalScreens(). In register(), not boot(): the portal route files are loaded by
 * other providers' boot(), and every register() has run by then whatever the provider order.
 */
class PortalRouteServiceProvider extends ServiceProvider
{
    public function register()
    {
        Route::macro('portalScreens', function (string $portal) {
            PortalScreens::register($portal);
        });

        // the panel_screens slot of every enabled feature joins config/portal_screens.php and the config key feature_screens.features
        (new PanelScreensRegistrar(FeatureRegistry::make()))->apply($this->app['config']);
    }
}

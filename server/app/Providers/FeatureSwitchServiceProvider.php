<?php

declare(strict_types=1);

namespace App\Providers;

use App\Services\FeatureJobPipe;
use App\Support\FeatureSwitch;
use Illuminate\Routing\Events\RouteMatched;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * A feature switched off in /admin/app-features is, for everyone, as if its code were not there (FeatureSwitch): the registries ask the
 * switch where they hand out what a feature registered, the dispatcher skips its listeners, and here its routes answer 404 and its jobs
 * are not run. Nothing is uninstalled and no data is touched.
 */
class FeatureSwitchServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        // the route is matched, its middleware has not run: a route of a closed feature is a URL nobody serves
        Event::listen(RouteMatched::class, function (RouteMatched $matched): void {
            $owner = FeatureSwitch::ownerOfRoute($matched->route);
            if ($owner !== null && ! FeatureSwitch::isOn($owner)) {
                throw new NotFoundHttpException();
            }
        });

        Bus::pipeThrough([FeatureJobPipe::class]);
    }
}

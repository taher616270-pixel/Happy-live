<?php

declare(strict_types=1);

namespace App\Services;

use Illuminate\Routing\Route;
use Illuminate\Routing\Router;

/**
 * The router: a route written in a module's file is marked with that module (action `feature_module`), whatever class answers it, so a route of
 * a feature that is switched off is a 404 even when its controller is a class of the base (the legacy redirect). The mark is made where the
 * route is declared (the file that called Route::get), it lives in the action, so it survives route:cache.
 */
class FeatureAwareRouter extends Router
{
    /** test seam: the folder whose subfolders are modules (null: base_path(Modules)) */
    public static ?string $modulesRoot = null;

    /** Binds `router` to this router as the framework builds its own: before any provider asks for it. */
    public static function bindInto(\Illuminate\Foundation\Application $app): void
    {
        $app->singleton('router', fn ($app) => new static($app['events'], $app));
    }

    public function newRoute($methods, $uri, $action)
    {
        $route = parent::newRoute($methods, $uri, $action);
        $module = $this->moduleOfDeclaration();
        if ($module !== null) {
            $route->setAction(array_merge($route->getAction(), ['feature_module' => $module]));
        }

        return $route;
    }

    /** the Modules/<Module> folder of the file that declared the route (the first frame that is not the framework), or null */
    private function moduleOfDeclaration(): ?string
    {
        $framework = strtr(base_path('vendor/laravel/framework'), chr(92), '/') . '/';
        $modules = strtr(self::$modulesRoot ?? base_path("Modules"), chr(92), "/") . "/";
        foreach (debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS, 14) as $frame) {
            $file = isset($frame['file']) ? strtr($frame['file'], chr(92), '/') : '';
            if ($file === '' || $file === strtr(__FILE__, chr(92), '/') || str_starts_with($file, $framework)) {
                continue;
            }

            return str_starts_with($file, $modules) ? (explode('/', substr($file, strlen($modules)))[0] ?: null) : null;
        }

        return null;
    }
}

<?php

namespace App\Http\Middleware;

use App\Helpers\Common;
use Closure;
use Illuminate\Http\Request;
use Nwidart\Modules\Facades\Module;
use Symfony\Component\HttpFoundation\Response;

/**
 * A route of the base that belongs to a feature whose module is not installed. `module.on:Example` answers 404 (the route is the
 * feature's and is not there); `module.on:Example,empty` answers 200 with an empty list, for a screen of the base that lists the
 * feature's items and must not break without it (the home carousel).
 */
class ModuleOn
{
    public function handle(Request $request, Closure $next, string $module, string $mode = 'missing'): Response
    {
        if (Module::has($module) && Module::isEnabled($module)) {
            return $next($request);
        }

        if ($mode === 'empty') {
            return Common::apiResponse(true, '', []);
        }

        return Common::apiResponse(false, __('Not found'), null, 404);
    }
}

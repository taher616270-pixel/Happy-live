<?php

namespace App\Http\Middleware;

use App\Features\FeatureScreens;
use App\Helpers\Common;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Closing a feature takes its panel screens off every sidebar (FeatureScreens);
 * this is the other half: their routes answer 403 in every portal.
 * It is the panel counterpart of
 * FeatureRouteGuard, which does the same for the API, and it reads the same
 * kind of registry - the config key feature_screens.features - so there is no per-controller
 * condition to remember.
 *
 * It sits in the global stack on purpose: the screens live in six route files
 * across four portals and the platform admin, each with its own middleware
 * list, and a guard that has to be attached to each of them is the guard that is
 * missing from one. The cost on any other request is one path normalisation.
 *
 * The panel itself is never closed: only paths a feature owns are refused, and
 * every portal's home, login and the feature switch screen stay reachable.
 */
class FeatureScreenGuard
{
    public function __construct(private readonly FeatureScreens $screens)
    {
    }

    public function handle(Request $request, Closure $next): Response
    {
        if ($this->namesAnArray($request)) {
            $message = __('Something went wrong');

            return $request->expectsJson() ? Common::apiResponse(false, $message, null, 422) : abort(422, $message);
        }

        if ($this->closedFeature($request) !== null) {
            $message = __('This feature has not been activated for you');

            if ($request->expectsJson()) {
                return Common::apiResponse(false, $message, null, 403);
            }

            abort(403, $message);
        }

        return $next($request);
    }

    /** The executor takes one class name in `_action` and one in `_model`; an array is the vendor's 500, answered 422 here. */
    private function namesAnArray(Request $request): bool
    {
        return str_ends_with(mb_strtolower($request->path()), '_handle_action_')
            && (is_array($request->get('_action')) || is_array($request->get('_model')));
    }

    /**
     * Four independent ways a request can reach a closed feature's screen; any
     * one is enough to refuse it.
     *
     *  - the request PATH, folded the way FeatureRouteGuard folds it;
     *  - the matched ROUTE's controller, for a portal_only screen (a portal's own generic paths cannot name a feature);
     *  - the matched ROUTE's registered uri (only once routing has run, i.e. from
     *    the 'web' group): the path fold can disagree with the router - the router
     *    binds 'ovip/..' to ovip/{ovip} - but the registered uri cannot be spelled
     *    around;
     *  - an explicit QUERY parameter that selects the feature's content
     * ;
     *  - an ACTION or MODEL the generic executor is asked to run: the screen's
     *    buttons and its generic Delete are POSTs to _handle_action_, not to a
     *    screen path.
     */
    private function closedFeature(Request $request): ?string
    {
        $route = $request->route();

        // the query string AND the merged input: a method override can make a POST
        // read one while the controller reads the other
        return $this->screens->closedFeatureForPath($request->path())
            ?? ($route !== null ? $this->screens->closedFeatureForRouteUri($route->uri()) : null)
            ?? ($route !== null ? $this->screens->closedFeatureForController($route->getControllerClass()) : null)
            ?? $this->screens->closedFeatureForQuery($request->path(), $request->query())
            ?? $this->screens->closedFeatureForQuery($request->path(), $request->input())
            ?? $this->screens->closedFeatureForAction($request->get('_action'), $request->get('_model'));
    }
}

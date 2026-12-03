<?php

namespace App\Admin\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;

/**
 * Keeps a renamed panel URI answering: a screen that moves to a new URI registers its old one here, so bookmarks, open tabs and a form
 * posted across a deploy still land.
 *
 * A class and not a closure: the panel trees may not gain a closure route (PortalRouteTablesGoldenTest, `route:cache`).
 * The destination is a route default, set where the route is registered. Register it with the ARRAY form: a bare class string would be
 * prefixed with the group's namespace (<Group namespace>\App\Admin\...):
 *
 *   Route::get('old-name/{path?}', [LegacyPanelRedirectController::class, '__invoke'])->defaults('to', '/admin/new-name')->where('path', '.*');
 *
 * GET answers 302 during the transition (a browser caches a 301 for good; switch to 301 once the old names are retired). A write answers
 * 308 (the default): a 301/302 would make the browser repeat a POST as a GET.
 * The destination is a fixed prefix of ours; only the trailing path and the query string come from the request.
 */
class LegacyPanelRedirectController extends Controller
{
    public function __invoke(Request $request): RedirectResponse
    {
        // by name, never by position: route parameters arrive in URI order ({id} before {path?}) and the defaults come last
        $route = $request->route();
        $to = (string) $route->parameter('to');
        $path = $route->parameter('path');

        // {id}-style placeholders in the destination are filled from the matched route (users/{id}/toggle-... keeps its id)
        $to = preg_replace_callback('/\{(\w+)\}/', fn (array $m) => rawurlencode((string) $route->parameter($m[1])), $to);
        $target = rtrim($to, '/');
        if ($path !== null && $path !== '') {
            // each segment is encoded: a decoded %0d%0a must never reach the Location header
            $target .= '/' . implode('/', array_map('rawurlencode', array_filter(explode('/', (string) $path), fn ($s) => $s !== '')));
        }
        if ($request->getQueryString() !== null) {
            $target .= '?' . $request->getQueryString();
        }

        return redirect($target, $request->isMethod('GET') ? 302 : (int) ($route->parameter('status') ?: 308));
    }
}

<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Switch for server-side pjax under Octane/Swoole, on by default.
 *
 * Encore\Admin\Middleware\Pjax::respond() ends in a bare exit(), which Swoole
 * turns into a Swoole\ExitException. That used to be the reason this middleware
 * stripped X-PJAX from every request, so the server answered each click with a
 * whole 0.8-1.5 MB document that jquery-pjax then had to cut the container out
 * of. RecoverPjaxExitResponse now turns that exception back into the response
 * the two call sites meant (Auth/Permission.php:93 -> 403, Grid/Model.php:435 ->
 * redirect), so the header is let through by default. No page starts its handlers
 * on the document-ready event any more (PjaxSafeInlineScriptsTest keeps it so).
 *
 * ADMIN_PJAX_SERVER=false strips the header again (and, in app/Admin/bootstrap.php, GET forms
 * reload natively), exactly as before.
 */
class DisablePjaxForOctane
{
    public function handle(Request $request, Closure $next): Response
    {
        if (function_exists('swoole_version') && ! config('admin.pjax_server', true)) {
            $request->headers->remove('X-PJAX');
        }

        return $next($request);
    }
}

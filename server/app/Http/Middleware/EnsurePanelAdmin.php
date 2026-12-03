<?php

namespace App\Http\Middleware;

use App\Errors\AppError;
use Closure;
use Encore\Admin\Facades\Admin;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * For an API route only the panel's administrators may call: a caller that is not one gets 403 JSON. The panel's own 'admin' route group
 * answers a guest with a redirect to the login page, which an API client cannot read.
 */
class EnsurePanelAdmin
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! Admin::user()) {
            return AppError::of('common.forbidden')->response();
        }

        return $next($request);
    }
}

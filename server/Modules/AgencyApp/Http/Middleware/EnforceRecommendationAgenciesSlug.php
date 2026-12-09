<?php

namespace Modules\AgencyApp\Http\Middleware;

use Closure;
use Encore\Admin\Facades\Admin;
use Illuminate\Http\Request;
use Modules\AgencyApp\Http\Controllers\web\RecommendationAgencyController;

/**
 * The permission gate of every page of /admin/recommendation-agencies. show / edit / update / create / store / destroy carry the national-id
 * images, and the resource routes carried no permission at all, so any panel employee could open them (cloud audit 10-11); the list
 * (index) is the agencies' own `agencies.browse-recommendation-agencies` (RecommendationAgencyController::BROWSE). An action this map
 * does not name is refused. A named class and not a closure in the controller's constructor: a closure makes the route table different
 * at every boot.
 */
class EnforceRecommendationAgenciesSlug
{
    private const SLUGS = [
        'index' => RecommendationAgencyController::BROWSE,
        'show' => 'show-recommendation-agencies',
        'edit' => 'edit-recommendation-agencies',
        'update' => 'edit-recommendation-agencies',
        'create' => 'create-recommendation-agencies',
        'store' => 'create-recommendation-agencies',
        'destroy' => 'delete-recommendation-agencies',
    ];

    public function handle(Request $request, Closure $next)
    {
        $slug = self::SLUGS[(string) $request->route()?->getActionMethod()] ?? null;
        $user = Admin::user();
        if ($slug === null || ! $user || (! $user->can('*') && ! $user->can($slug))) {
            abort(403);
        }

        return $next($request);
    }
}

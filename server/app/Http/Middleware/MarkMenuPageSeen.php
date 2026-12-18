<?php

namespace App\Http\Middleware;

use App\Support\MenuNewDot;
use Closure;
use Encore\Admin\Facades\Admin;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The owner opened a panel page: the menu is settled from the first one (what is planted after it is news), and the red dot of its menu row goes for this admin (App\Support\MenuNewDot). Only a signed-in admin's GET that the page
 * answered (not a refusal, not a redirect) counts.
 */
class MarkMenuPageSeen
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        if ($request->isMethod('GET') && Admin::user() && $response->getStatusCode() < 300) {
            $prefix = trim((string) config('admin.route.prefix'), '/');
            $path = trim($request->decodedPath(), '/');
            if ($prefix !== '' && ($path === $prefix || str_starts_with($path, $prefix . '/'))) {
                $path = trim(substr($path, strlen($prefix)), '/');
            }
            // nobody has seen the menu before this page: what was planted until now is the system itself, not news
            MenuNewDot::settle();
            MenuNewDot::seen($path, (int) Admin::user()->id);
        }

        return $response;
    }
}

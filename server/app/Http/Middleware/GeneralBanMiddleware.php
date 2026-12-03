<?php

namespace App\Http\Middleware;

use App\Helpers\Common;
use App\Services\BanGuard;
use Closure;
use Illuminate\Http\Request;

class GeneralBanMiddleware
{
    public function __construct(private BanGuard $banGuard)
    {
    }

    /**
     * Handle an incoming request.
     *
     * PERFORMANCE FIX: dropped the unused feature relation load (the ban logic
     * never touches it) and routed the login-ban check through the
     * cached BanGuard so the common (not-banned) request hits no DB.
     *
     * @param \Illuminate\Http\Request $request
     * @param \Closure(\Illuminate\Http\Request): (\Illuminate\Http\Response|\Illuminate\Http\RedirectResponse) $next
     * @return \Illuminate\Http\JsonResponse
     */
    public function handle(Request $request, Closure $next)
    {
        $user = $request->user();

        $ban = $this->banGuard->activeLoginBan($user, $request);

        if ($ban) {
            return $this->banGuard->loginRefusal($ban);
        }

        return $next($request);
    }
}

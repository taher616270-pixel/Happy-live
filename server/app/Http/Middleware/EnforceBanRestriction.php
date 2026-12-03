<?php

namespace App\Http\Middleware;

use App\Helpers\Common;
use App\Services\BanGuard;
use Closure;
use Illuminate\Http\Request;

/**
 * `banned:<restriction>` -- refuses an action a custom panel ban forbids,
 * with code 377 and a message in the request language.
 *
 * Only writes are refused (POST/PUT/PATCH): a restricted user can still read,
 * and still delete their own comment or like.
 */
class EnforceBanRestriction
{
    public function __construct(private BanGuard $banGuard)
    {
    }

    public function handle(Request $request, Closure $next, string $restriction)
    {
        $user = $request->user();

        if ($user && in_array($request->method(), ['POST', 'PUT', 'PATCH'], true)) {
            $ban = $this->banGuard->restriction($user, \App\Support\BanRestrictions::require($restriction));

            if ($ban) {
                return $this->banGuard->restrictionRefusal($ban);
            }
        }

        return $next($request);
    }
}

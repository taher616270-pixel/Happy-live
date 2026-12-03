<?php

namespace Modules\Moment\Http\Middleware;

use App\Http\Middleware\EnforceBanRestriction;
use App\Support\BanRestrictions;
use Closure;
use Illuminate\Http\Request;

/** The ban on sending gifts applies to a gift on a moment only when some feature registered that restriction; without one there is nothing to ban. */
class GiftSendBan
{
    public function __construct(private EnforceBanRestriction $ban) {}

    public function handle(Request $request, Closure $next)
    {
        if (! BanRestrictions::is('send_gift')) {
            return $next($request);
        }

        return $this->ban->handle($request, $next, 'send_gift');
    }
}

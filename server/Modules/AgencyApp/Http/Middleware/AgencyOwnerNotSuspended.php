<?php

declare(strict_types=1);

namespace Modules\AgencyApp\Http\Middleware;

use App\Helpers\Common;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

/**
 * `agency.owner.active`: the screens of a host agency's owner and managers (its page, its reports, its wallet log, its requests, its edit)
 * are closed while the agency is suspended (owner 11-13: the platform admin's frozen switch; its owner reaches neither its page nor its
 * wallet). Its hosts are not touched: a host's own screens carry no such middleware, and the agency keeps earning its share.
 * A user who owns or manages no suspended host agency passes.
 */
final class AgencyOwnerNotSuspended
{
    public function handle(Request $request, Closure $next): Response
    {
        $userId = (int) $request->user()?->id;
        if ($userId > 0 && self::runsASuspendedAgency($userId)) {
            return Common::apiResponse(false, __('agencyapp::api_responses.agency_suspended'), null, 403);
        }

        return $next($request);
    }

    /** whether the user owns, or manages (requestManger), a host agency that is suspended (frozen) */
    public static function runsASuspendedAgency(int $userId): bool
    {
        $managed = DB::table('agency_user_jobs')->where('user_id', $userId)->where('type', 'requestManger')->select('agency_id');

        return DB::table('agencies')
            ->where('type', 1)
            ->whereNull('deleted_at')
            ->where('is_frozen', 1)
            ->where(fn ($q) => $q->where('app_owner_id', $userId)->orWhereIn('id', $managed))
            ->exists();
    }
}

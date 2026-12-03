<?php

namespace App\Http\Middleware;

use App\Models\Ip;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

class AdminIpMiddleware
{
    /**
     * Handle an incoming request.
     *
     * @param  \Illuminate\Http\Request  $request
     * @param  \Closure(\Illuminate\Http\Request): (\Illuminate\Http\Response|\Illuminate\Http\RedirectResponse)  $next
     * @return \Illuminate\Http\Response|\Illuminate\Http\RedirectResponse
     */
    public function handle(Request $request, Closure $next)
    {
        $user = $request->user ();
        $ip = $request->ip ();
        $uid = @$user->id;

        // One upsert per (account, ip) per five minutes, not one SELECT on every request. The row only
        // says "this account was seen from this address", and an upsert of an unchanged row writes nothing
        // anyway - so the five minutes are lost nothing but the lookups. If the cache is down the upsert simply runs.
        if ($this->dueForUpsert($uid, $ip)) {
            Ip::query ()->updateOrCreate (
                [
                    'ip'=>$ip,
                    'uid'=>$uid,
                ],
                [
                    'ip'=>$ip,
                    'uid'=>$uid,
                    'user_type'=>1
                ]
            );
        }
        return $next($request);
    }

    private function dueForUpsert($uid, $ip): bool
    {
        try {
            return Cache::add('admin_ip_seen:' . ($uid ?? 'guest') . ':' . $ip, 1, now()->addMinutes(5));
        } catch (\Throwable $e) {
            return true;
        }
    }
}

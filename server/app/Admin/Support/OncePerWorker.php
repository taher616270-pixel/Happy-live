<?php

namespace App\Admin\Support;

use Closure;
use WeakMap;

/**
 * app/Admin/bootstrap.php is executed on every
 * admin request (Encore\Admin\Middleware\Bootstrap calls Admin::bootstrap()), but
 * some of what it does lands on objects that outlive the request under Octane:
 * the view factory's namespace hints and the composers on its event dispatcher.
 * Registered per request they piled up one per request - after 12 requests: 12
 * composers on admin::partials.menu and 14 'admin' view paths - until the worker
 * was recycled at max_requests, and every render ran all of them.
 *
 * The slot is keyed by the shared object itself (the view factory), not by a
 * static flag: a flag would survive into the next test application, whose fresh
 * factory has registered nothing, and a request-scoped marker would be forgotten
 * with the request.
 */
final class OncePerWorker
{
    private static ?WeakMap $done = null;

    public static function run(object $owner, string $id, Closure $registration): void
    {
        self::$done ??= new WeakMap();

        $ids = self::$done[$owner] ?? [];

        if (isset($ids[$id])) {
            return;
        }

        $ids[$id] = true;
        self::$done[$owner] = $ids;

        $registration();
    }
}

<?php

namespace App\Admin\Middleware;

use App\Admin\Support\OperationLogMasker;
use App\Http\Middleware\AdminRbacGuard;
use Encore\Admin\Auth\Database\OperationLog as OperationLogModel;
use Encore\Admin\Facades\Admin;
use Encore\Admin\Middleware\LogOperation as BaseLogOperation;
use Illuminate\Http\Request;

/**
 * Replaces encore's 'admin.log' middleware (aliased in AppServiceProvider,
 * same mechanism as PjaxOverride). Identical to the vendor handle() except
 * the logged input passes through OperationLogMasker so passwords and
 * third-party secrets are never persisted in admin_operation_log.
 */
class LogOperationOverride extends BaseLogOperation
{
    /**
     * What a read that is NOT someone looking at something is. The log is the trail of who opened what and who
     * changed what (forensics; buyers expect it), and a header is not a reason to hide a read: a request that
     * carries X-Requested-With is as much a read of that data as one that does not, so ajax GETs are logged like
     * page and pjax navigations. What is skipped is exactly this, and nothing else:
     *
     *  - HEAD and OPTIONS (nobody opened anything);
     *  - the endpoints below, which the page polls on a timer: the bell's unread count (asked on every page load),
     *    the online-users chart (every 10 seconds), the queue monitor's status (every 15 seconds), and the dashboard bundle (one read that carries
     *    the polled charts above; the page visit itself is already the logged row).
     *
     * Matched on the end of the path, so the portals' own copies (each panel's own prefix) are covered, ajax
     * or not. Add a polled endpoint here, not to the log.
     */
    private const POLLING_PATHS = [
        'notifications/count',
        'users-online-stats',
        'statistics/users-online-stats',
        'queue-monitor/status',
        'statistics/bundle',
    ];

    /**
     * Only HEAD/OPTIONS and the polling list are left out of the log (see POLLING_PATHS). Writes, a
     * state-changing GET (the RBAC guard's list), an export (it carries data out of the panel) and a grid action are
     * logged even on a polled path.
     */
    protected function shouldLogOperation(Request $request)
    {
        return parent::shouldLogOperation($request) && ! $this->isIdleRead($request);
    }

    private function isIdleRead(Request $request): bool
    {
        $method = strtoupper($request->method());

        if (! in_array($method, ['GET', 'HEAD', 'OPTIONS'], true)) {
            return false;
        }

        if ($request->has('_export_') || app(AdminRbacGuard::class)->writes($request)) {
            return false;
        }

        // HEAD / OPTIONS are not a person opening a screen
        if ($method !== 'GET') {
            return true;
        }

        $path = trim($request->decodedPath(), '/');
        foreach (self::POLLING_PATHS as $polled) {
            if ($path === $polled || str_ends_with($path, '/' . $polled)) {
                return true;
            }
        }

        return false;
    }

    public function handle(Request $request, \Closure $next)
    {
        if ($this->shouldLogOperation($request)) {
            $log = [
                'user_id' => Admin::user()->id,
                'path'    => substr($request->path(), 0, 255),
                'method'  => $request->method(),
                'ip'      => $request->getClientIp(),
                'input'   => json_encode(OperationLogMasker::mask($request->input())),
            ];

            try {
                OperationLogModel::create($log);
            } catch (\Exception $exception) {
                // pass
            }
        }

        return $next($request);
    }
}

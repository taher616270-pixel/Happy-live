<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * One line per panel page request in /tmp, start and finish, so a panel
 * 502 can be told apart from a slow page without shell access to the
 * host: a start line with no finish line is a worker that died inside
 * the request (the finish line carries status, document bytes, peak
 * memory and duration when it lives). Read back through
 * /api/health?diag=8. Panel paths only; the file is truncated when it
 * grows past 64 KB, and a failed write never fails the request.
 */
class AdminPageProbe
{
    public const FILE = '/tmp/happy-live-admin-pages.log';

    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->is('admin') && ! $request->is('admin/*')) {
            return $next($request);
        }

        $started = microtime(true);
        $this->record([
            'event' => 'start',
            'method' => $request->method(),
            'path' => '/' . $request->path(),
            'pjax' => $request->headers->has('X-PJAX'),
            'at' => date('H:i:s'),
        ]);

        try {
            $response = $next($request);
        } catch (\Throwable $e) {
            $this->record([
                'event' => 'error',
                'method' => $request->method(),
                'path' => '/' . $request->path(),
                'error' => get_class($e),
                'ms' => (int) round((microtime(true) - $started) * 1000),
                'peak_mb' => round(memory_get_peak_usage(true) / 1048576, 1),
            ]);
            throw $e;
        }

        $content = $response->getContent();
        $this->record([
            'event' => 'finish',
            'method' => $request->method(),
            'path' => '/' . $request->path(),
            'status' => $response->getStatusCode(),
            'bytes' => is_string($content) ? strlen($content) : null,
            'ms' => (int) round((microtime(true) - $started) * 1000),
            'peak_mb' => round(memory_get_peak_usage(true) / 1048576, 1),
        ]);

        return $response;
    }

    /**
     * A phase marker inside a panel request (login success path): the last
     * phase line before a missing finish names the step that hung.
     */
    public static function mark(string $phase): void
    {
        $request = request();
        (new self)->record([
            'event' => 'phase',
            'phase' => $phase,
            'method' => $request?->method(),
            'path' => $request ? '/' . $request->path() : null,
            'at' => date('H:i:s'),
        ]);
    }

    /** @param array<string, mixed> $row */
    private function record(array $row): void
    {
        try {
            if (is_file(self::FILE) && filesize(self::FILE) > 65536) {
                @file_put_contents(self::FILE, '');
            }
            @file_put_contents(self::FILE, json_encode($row) . "\n", FILE_APPEND | LOCK_EX);
        } catch (\Throwable) {
            // The probe never breaks the page it measures.
        }
    }
}

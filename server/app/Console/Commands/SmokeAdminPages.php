<?php

namespace App\Console\Commands;

use Encore\Admin\Auth\Database\Administrator;
use Encore\Admin\Facades\Admin;
use Illuminate\Console\Command;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Http\Request;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;

/**
 * Smoke-test every admin panel page for server errors.
 *
 * Why this exists: the deploy health checks probe public URLs only. Admin pages
 * sit behind admin.auth, so an unauthenticated probe gets 302 (login redirect)
 * and a page that is fatally broken inside looks identical to a healthy one.
 * Several separate 500s reached production that way.
 *
 * Requests are dispatched through the HTTP kernel IN-PROCESS rather than over
 * real HTTP: no credentials in deploy config, no CSRF/session dance, no IP
 * allowlist to satisfy, and — unlike a PHPUnit feature test — no chance a
 * database-refreshing trait ever points at a production database.
 *
 * GET only. The panel's destructive actions are POST/PUT/DELETE and are never
 * reached: resource controllers answer GET on the menu URI with their index.
 */
class SmokeAdminPages extends Command
{
    protected $signature = 'appgo:smoke-admin
        {--only= : Comma-separated URIs to probe instead of the full menu}
        {--slow=3000 : Report pages slower than this many milliseconds}';

    protected $description = 'GET every admin panel page as a super admin and report any that error';

    /**
     * Never probed. Logging out mid-run would fail every page after it.
     */
    private const SKIP_URIS = [
        'auth/logout',
    ];

    /**
     * Exception reported while handling the request currently being probed.
     * Production runs with APP_DEBUG=false, so the rendered error page only
     * says "Server Error" — the real cause is what gets logged.
     */
    private ?\Throwable $lastReported = null;

    public function handle(): int
    {
        $admin = $this->resolveSuperAdmin();
        if (!$admin) {
            $this->error('No admin user with the * permission found — cannot smoke-test.');
            return 1;
        }

        // The probe is an infrastructure check, not operator activity: keep it
        // out of the operation log instead of writing ~142 rows per deploy.
        config(['admin.operation_log.enable' => false]);

        Admin::guard()->login($admin);

        Event::listen(MessageLogged::class, function (MessageLogged $event) {
            if (($event->context['exception'] ?? null) instanceof \Throwable) {
                $this->lastReported = $event->context['exception'];
            }
        });

        $uris = $this->targetUris();
        if (empty($uris)) {
            $this->error('No admin menu URIs to probe.');
            return 1;
        }

        $this->line(sprintf('  probing %d admin pages as "%s"', count($uris), $admin->name));

        $kernel = app(Kernel::class);
        $prefix = trim(config('admin.route.prefix', 'admin'), '/');
        $slowMs = (int) $this->option('slow');

        $broken = [];
        $slow = [];

        foreach ($uris as $uri) {
            $path = '/' . trim($prefix . '/' . ltrim($uri, '/'), '/');
            $started = microtime(true);
            $this->lastReported = null;

            try {
                $response = $kernel->handle($this->buildRequest($path));
                $status = $response->getStatusCode();
                $detail = $status >= 500 ? $this->describe($this->lastReported) : ($status === 404 ? 'a registered menu page answers 404' : '');
            } catch (\Throwable $e) {
                $status = 0;
                $detail = $this->describe($e);
            }

            $elapsed = (int) ((microtime(true) - $started) * 1000);

            if ($status >= 500 || $status === 404 || $status === 0) {
                $broken[] = compact('uri', 'status', 'detail');
                $this->line(sprintf('    <fg=red>✖ %s → %s</>', $uri, $status ?: 'EXCEPTION'));
            } elseif ($elapsed >= $slowMs) {
                $slow[] = compact('uri', 'elapsed');
            }
        }

        return $this->report($broken, $slow, count($uris), $slowMs);
    }

    /**
     * Build a request that looks like a normal browser page load. Without the
     * HTML Accept header laravel-admin can answer with a JSON/pjax variant that
     * skips the view rendering — which is exactly where the fatals live.
     */
    private function buildRequest(string $path): Request
    {
        $request = Request::create($path, 'GET');
        $request->headers->set('Accept', 'text/html,application/xhtml+xml');

        return $request;
    }

    /**
     * A super admin: the panel's permission model grants everything through the
     * '*' slug, so this is the only account guaranteed to reach every menu page.
     * Without it, a page would 403 and the probe would report a false pass.
     */
    private function resolveSuperAdmin(): ?Administrator
    {
        return Administrator::whereHas('roles.permissions', function ($query) {
            $query->where('slug', '*');
        })->first()
            ?? Administrator::whereHas('permissions', function ($query) {
                $query->where('slug', '*');
            })->first();
    }

    /**
     * @return array<int, string>
     */
    private function targetUris(): array
    {
        if ($only = $this->option('only')) {
            return array_values(array_filter(array_map('trim', explode(',', $only))));
        }

        // admin_menu is the live source of truth — a static manifest would go
        // stale the moment a page is added, and stale is what we are fixing.
        $uris = DB::table('admin_menu')
            ->whereNotNull('uri')
            ->where('uri', '!=', '')
            ->orderBy('uri')
            ->pluck('uri')
            ->all();

        return array_values(array_filter(array_unique($uris), function ($uri) {
            $uri = trim($uri);

            if ($uri === '' || in_array($uri, self::SKIP_URIS, true)) {
                return false;
            }

            // External links in the menu point off-app; nothing to smoke-test.
            return !preg_match('#^(https?:)?//#', $uri);
        }));
    }

    /**
     * Message + origin of the failure, so the deploy log names the file and line
     * to fix without anyone having to go read laravel.log on the server.
     */
    private function describe(?\Throwable $e): string
    {
        if (!$e) {
            return '';
        }

        $origin = str_replace(base_path() . '/', '', $e->getFile()) . ':' . $e->getLine();

        return sprintf('%s: %s (%s)', class_basename($e), $e->getMessage(), $origin);
    }

    /**
     * @param array<int, array{uri: string, status: int, detail: string}> $broken
     * @param array<int, array{uri: string, elapsed: int}>                $slow
     */
    private function report(array $broken, array $slow, int $total, int $slowMs): int
    {
        if (!empty($slow)) {
            $this->line(sprintf('  <comment>⏱  %d page(s) slower than %dms:</comment>', count($slow), $slowMs));
            foreach ($slow as $row) {
                $this->line(sprintf('     %s (%dms)', $row['uri'], $row['elapsed']));
            }
        }

        if (empty($broken)) {
            $this->line(sprintf('  <info>✓ all %d admin pages responded without a server error</info>', $total));
            return 0;
        }

        $this->newLine();
        $this->error(sprintf('  %d of %d admin pages returned a server error:', count($broken), $total));
        foreach ($broken as $row) {
            $this->line(sprintf('     <fg=red>✖ %s → %s</>', $row['uri'], $row['status'] ?: 'EXCEPTION'));
            if ($row['detail'] !== '') {
                $this->line('       ' . $row['detail']);
            }
        }

        return 2;
    }
}

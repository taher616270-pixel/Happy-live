<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Support\DeviceSessionTokens;
use Illuminate\Console\Command;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Http\Request;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\Event;

/**
 * Smoke-test the pages the mobile app opens in a webview.
 *
 * Companion to appgo:smoke-admin, which covers the admin panel only. The entity
 * application form 500'd for every user since the initial commit and no guard
 * saw it: it is not in admin_menu, so the admin probe never touched it, and it
 * needs a bearer token, so the unauthenticated health checks got a 403 page
 * that looks perfectly healthy.
 *
 * The app does not hardcode these URLs: each feature that opens a page in a webview tells where it is (SmokeProbes), the same places the
 * app reads, and the app appends token+lang.
 *
 * GET only, against a token minted for this run and deleted afterwards.
 */
class SmokeWebviewPages extends Command
{
    protected $signature = 'appgo:smoke-webviews
        {--only= : Comma-separated paths to probe instead of the discovered set}
        {--slow=5000 : Report pages slower than this many milliseconds}';

    protected $description = 'GET the webview pages the mobile app opens and report any that error';

    private ?\Throwable $lastReported = null;

    public function handle(): int
    {
        $user = User::query()->orderBy('id')->first();
        if (!$user) {
            $this->line('  <comment>no users on this install — nothing to probe</comment>');
            return 0;
        }

        $targets = $this->targets();
        if (empty($targets)) {
            $this->line('  <comment>no webview pages configured — nothing to probe</comment>');
            return 0;
        }

        Event::listen(MessageLogged::class, function (MessageLogged $event) {
            if (($event->context['exception'] ?? null) instanceof \Throwable) {
                $this->lastReported = $event->context['exception'];
            }
        });

        // Minted for the probe and deleted in the finally below, so a failure
        // part-way through never leaves a usable token behind.
        $token = $user->createToken('appgo-smoke-webviews', DeviceSessionTokens::SERVICE_ABILITIES);

        try {
            return $this->probe($targets, $token->plainTextToken);
        } finally {
            $token->accessToken->delete();
        }
    }

    /**
     * @param array<int, string> $targets
     */
    private function probe(array $targets, string $plainTextToken): int
    {
        $this->line(sprintf('  probing %d webview page(s)', count($targets)));

        $kernel = app(Kernel::class);
        $slowMs = (int) $this->option('slow');
        $broken = [];

        foreach ($targets as $target) {
            [$path, $query] = $this->split($target);
            $query['token'] = $plainTextToken;
            $query += ['lang' => 'ar'];

            $started = microtime(true);
            $this->lastReported = null;

            try {
                $request = Request::create($path, 'GET', $query);
                $request->headers->set('Accept', 'text/html,application/xhtml+xml');
                // The header shape a real webview sends. Passing a raw q-list
                // where a single language code was expected is what made the
                // form silently fall back to English.
                $request->headers->set('Accept-Language', 'ar-EG,ar;q=0.9,en;q=0.8');

                $response = $kernel->handle($request);
                $status = $response->getStatusCode();
                $detail = $status >= 500 ? $this->describe($this->lastReported) : '';
            } catch (\Throwable $e) {
                $status = 0;
                $detail = $this->describe($e);
            }

            $elapsed = (int) ((microtime(true) - $started) * 1000);

            if ($status >= 500 || $status === 0) {
                $broken[] = ['target' => $target, 'status' => $status, 'detail' => $detail];
                $this->line(sprintf('    <fg=red>✖ %s → %s</>', $target, $status ?: 'EXCEPTION'));
            } elseif ($elapsed >= $slowMs) {
                $this->line(sprintf('    <comment>⏱ %s (%dms)</comment>', $target, $elapsed));
            }
        }

        if (empty($broken)) {
            $this->line(sprintf('  <info>✓ all %d webview page(s) responded without a server error</info>', count($targets)));
            return 0;
        }

        $this->newLine();
        $this->error(sprintf('  %d of %d webview pages returned a server error:', count($broken), count($targets)));
        foreach ($broken as $row) {
            $this->line(sprintf('     <fg=red>✖ %s → %s</>', $row['target'], $row['status'] ?: 'EXCEPTION'));
            if ($row['detail'] !== '') {
                $this->line('       ' . $row['detail']);
            }
        }

        return 2;
    }

    /**
     * Paths the app is configured to open, discovered the same way the app
     * discovers them.
     *
     * @return array<int, string>
     */
    private function targets(): array
    {
        if ($only = $this->option('only')) {
            return array_values(array_filter(array_map('trim', explode(',', $only))));
        }

        $targets = [];

        foreach (\App\Support\SmokeProbes::targets() as $url) {
            if ($path = $this->localPath($url)) {
                $targets[] = $path;
            }
        }

        return array_values(array_unique($targets));
    }

    /**
     * The local request path for a configured URL, or null when it points off
     * this install — an outage on someone else's host is not our deploy's
     * problem and must not fail it.
     */
    private function localPath(?string $url): ?string
    {
        $url = trim((string) $url);
        if ($url === '' || $url === 'url') {   // the column's literal default
            return null;
        }

        if (!preg_match('#^https?://#i', $url)) {
            return '/' . ltrim($url, '/');
        }

        $host = parse_url($url, PHP_URL_HOST);
        $appHost = parse_url((string) config('app.url'), PHP_URL_HOST);
        if (!$host || !$appHost || strcasecmp($host, $appHost) !== 0) {
            return null;
        }

        $path = parse_url($url, PHP_URL_PATH) ?: '/';
        $query = parse_url($url, PHP_URL_QUERY);

        return $path . ($query ? '?' . $query : '');
    }

    /**
     * @return array{0: string, 1: array<string, string>}
     */
    private function split(string $target): array
    {
        $path = parse_url($target, PHP_URL_PATH) ?: '/';
        $query = [];
        parse_str((string) parse_url($target, PHP_URL_QUERY), $query);

        return [$path, $query];
    }

    private function describe(?\Throwable $e): string
    {
        if (!$e) {
            return '';
        }

        $origin = str_replace(base_path() . '/', '', $e->getFile()) . ':' . $e->getLine();

        return sprintf('%s: %s (%s)', class_basename($e), $e->getMessage(), $origin);
    }
}

<?php

namespace Tests\Support;

/**
 * Two REAL PHP processes released at the same instant by a barrier file (no shared connection, so row locks are real).
 *
 *   $r = TwoProcessRace::run(base_path('tests/Support/my_worker.php'), [$id, 'a', '{barrier}'], [$id, 'b', '{barrier}'], rounds: 3);
 *   $r[0]['a']['out'] / ['lines'] / ['exit'] / ['timed_out'] / ['stderr'] ; same for ['b']. One element per round.
 *
 * - $worker: a PHP script path, or a callable ($side, $args, $barrier, $round) returning the argv to spawn. Args take {barrier}
 *   {ready} {side} {round} (also env TWO_PROCESS_RACE_BARRIER/_READY). A worker calls TwoProcessRace::arrive() right before the
 *   raced action; one that only polls the barrier file itself is released after options['settle_ms'] (default 3000).
 * - $options: timeout (s, 60; hung worker is killed, timed_out=true), settle_ms, ready (true = release once both arrived), env, base_dir,
 *   php_args. Env TWO_PROCESS_RACE_PREPEND=<file> = auto_prepend_file for both: define a MUTATED copy of the class under test
 *   there to prove the test falls, without touching the shared tree.
 * - Workers get APP_ENV and DB_* from this process's config (not .env). Output goes to files (no pipe deadlock), temp dir always
 *   removed, exit code read while polling, fatals land in stderr. MySQL; Windows and Linux.
 */
final class TwoProcessRace
{
    /**
     * @param string|callable $worker
     * @return list<array{a: array, b: array}>
     */
    public static function run($worker, array $argsA, array $argsB, int $rounds = 1, array $options = []): array
    {
        $timeout = (float) ($options['timeout'] ?? 60);
        $settle = (int) ($options['settle_ms'] ?? 3000);
        $ready = (bool) ($options['ready'] ?? false);
        $phpArgs = $options['php_args'] ?? [];
        $prepend = getenv('TWO_PROCESS_RACE_PREPEND');
        if (is_string($prepend) && $prepend !== '') {
            $phpArgs[] = '-d';
            $phpArgs[] = 'auto_prepend_file=' . $prepend;
        }

        $results = [];
        for ($round = 0; $round < $rounds; $round++) {
            $dir = ($options['base_dir'] ?? sys_get_temp_dir()) . DIRECTORY_SEPARATOR . 'two-race-' . bin2hex(random_bytes(6));
            mkdir($dir, 0777, true);
            $barrier = $dir . DIRECTORY_SEPARATOR . 'go';

            try {
                $results[] = self::round($worker, ['a' => $argsA, 'b' => $argsB], $dir, $barrier, $round, $timeout, $settle, $ready, $phpArgs, $options['env'] ?? []);
            } finally {
                self::cleanUp($dir);
            }
        }

        return $results;
    }

    /** Worker side: say "booted", then wait for the gate. Call it right before the one action being raced. */
    public static function arrive(?int $timeoutSeconds = 30): void
    {
        $barrier = (string) getenv('TWO_PROCESS_RACE_BARRIER');
        $readyFile = (string) getenv('TWO_PROCESS_RACE_READY');
        if ($readyFile !== '') {
            touch($readyFile);
        }
        $deadline = microtime(true) + $timeoutSeconds;
        while (! file_exists($barrier) && microtime(true) < $deadline) {
            usleep(200);
        }
    }

    private static function round($worker, array $args, string $dir, string $barrier, int $round, float $timeout, int $settle, bool $ready, array $phpArgs, array $extraEnv): array
    {
        $procs = [];
        $readyFiles = [];
        foreach (['a', 'b'] as $side) {
            $readyFiles[$side] = $dir . DIRECTORY_SEPARATOR . "ready-$side";
            $sub = ['{barrier}' => $barrier, '{ready}' => $readyFiles[$side], '{side}' => $side, '{round}' => (string) $round];
            $argv = array_map(fn ($a) => strtr((string) $a, $sub), $args[$side]);

            $cmd = is_callable($worker)
                ? array_values(($worker)($side, $argv, $barrier, $round))
                : array_merge([PHP_BINARY, '-d', 'display_errors=0', '-d', 'error_reporting=32767', '-d', 'log_errors=1', '-d', 'error_log='], $phpArgs, [$worker], $argv);

            $env = array_merge(getenv(), self::parentEnv(), $extraEnv, [
                'TWO_PROCESS_RACE_BARRIER' => $barrier,
                'TWO_PROCESS_RACE_READY' => $readyFiles[$side],
                'TWO_PROCESS_RACE_SIDE' => $side,
            ]);

            $proc = proc_open($cmd, [1 => ['file', "$dir/out-$side", 'w'], 2 => ['file', "$dir/err-$side", 'w']], $pipes, null, $env, ['bypass_shell' => true]);
            if (! is_resource($proc)) {
                foreach ($procs as $started) {
                    @proc_terminate($started['proc'], 9);
                    proc_close($started['proc']);
                }
                throw new \RuntimeException("TwoProcessRace: could not start worker $side");
            }
            $procs[$side] = ['proc' => $proc, 'exit' => null, 'timed_out' => false, 'start' => microtime(true), 'ms' => null];
        }

        // Both must be booted and waiting before the gate opens, or it is not a race.
        $deadline = microtime(true) + $timeout;
        $settleUntil = microtime(true) + $settle / 1000;
        while (microtime(true) < ($ready ? $deadline : $settleUntil)) {
            if ($ready && file_exists($readyFiles['a']) && file_exists($readyFiles['b'])) {
                break;
            }
            self::poll($procs);
            if (self::anyExited($procs)) {
                break; // a worker died before the gate: do not make the other wait out its timeout
            }
            usleep(10_000);
        }
        touch($barrier);

        while (! self::allExited($procs) && microtime(true) < $deadline) {
            self::poll($procs);
            usleep(10_000);
        }
        self::poll($procs);
        foreach (array_keys($procs) as $side) {
            if ($procs[$side]['exit'] === null) {
                $procs[$side]['timed_out'] = true;
                @proc_terminate($procs[$side]['proc'], 9);
            }
        }
        usleep(200_000);
        self::poll($procs);
        foreach ($procs as $p) {
            proc_close($p['proc']);
        }

        $out = [];
        foreach ($procs as $side => $p) {
            $lines = array_values(array_filter(array_map('trim', explode("\n", (string) @file_get_contents("$dir/out-$side"))), fn ($l) => $l !== ''));
            $out[$side] = [
                'out' => (string) end($lines),
                'lines' => $lines,
                'stderr' => (string) @file_get_contents("$dir/err-$side"),
                'exit' => $p['exit'],
                'timed_out' => $p['timed_out'],
                'ms' => $p['ms'],
            ];
        }

        return $out;
    }

    private static function poll(array &$procs): void
    {
        foreach ($procs as &$p) {
            if ($p['exit'] !== null) {
                continue;
            }
            $s = proc_get_status($p['proc']);
            if (! $s['running']) {
                $p['exit'] = $s['exitcode'];
                $p['ms'] = (int) round((microtime(true) - $p['start']) * 1000);
            }
        }
    }

    /** A just-killed worker may hold its output file for a moment (Windows), so retry. */
    private static function cleanUp(string $dir): void
    {
        for ($try = 0; $try < 30; $try++) {
            foreach (glob($dir . DIRECTORY_SEPARATOR . '*') ?: [] as $f) {
                @unlink($f);
            }
            if (@rmdir($dir) || ! is_dir($dir)) {
                return;
            }
            usleep(100_000);
        }
    }

    /**
     * The child must talk to the SAME database as this test process. A child inherits only the real environment, while
     * phpunit.xml / .env.testing live in this process's config, so the child would fall back to .env. Pass them explicitly.
     *
     * @return array<string, string>
     */
    private static function parentEnv(): array
    {
        if (! function_exists('app') || ! function_exists('config') || ! app()->bound('config')) {
            return [];
        }
        $default = (string) config('database.default');
        $c = (array) config("database.connections.$default");
        $env = ['APP_ENV' => (string) config('app.env'), 'DB_CONNECTION' => $default];
        foreach (['DB_DATABASE' => 'database', 'DB_HOST' => 'host', 'DB_PORT' => 'port', 'DB_USERNAME' => 'username', 'DB_PASSWORD' => 'password'] as $name => $key) {
            if (isset($c[$key])) {
                $env[$name] = (string) $c[$key];
            }
        }

        return $env;
    }

    private static function anyExited(array $procs): bool
    {
        foreach ($procs as $p) {
            if ($p['exit'] !== null) {
                return true;
            }
        }

        return false;
    }

    private static function allExited(array $procs): bool
    {
        foreach ($procs as $p) {
            if ($p['exit'] === null) {
                return false;
            }
        }

        return true;
    }
}

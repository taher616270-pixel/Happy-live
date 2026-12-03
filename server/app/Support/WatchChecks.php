<?php

declare(strict_types=1);

namespace App\Support;

use Closure;

/**
 * watch_checks: how a FEATURE adds a line to the `appgo:watch-disk` report (the scheduled "say something before it breaks"
 * command) without the command naming the feature. A feature registers a check at boot; a feature that is not installed
 * registers nothing, so the report is exactly the base's (disk, today's errors, the log folder).
 *
 *   WatchChecks::register('sweep', 'owner', fn (): array => [
 *       ['problem' => false, 'line' => 'the sweep beat 3 minutes ago'],
 *       ['problem' => true,  'line' => 'the sweep stopped 45 minutes ago'],
 *   ]);
 *
 * and the command runs them:
 *
 *   foreach (WatchChecks::run() as $row) { ... }
 *
 * Rules (the same as PanelSlots / FeatureCalls):
 *  - a check returns a list of rows {problem: bool, line: string}; a problem row is a warning and part of the one error line the
 *    command logs, a row that is not a problem is printed as a tick unless the command is quiet;
 *  - the key is registered once: another owner taking it is a LogicException at boot, the same owner again replaces quietly;
 *  - a check reads (the table, never a cache that hides the problem) and never repairs; it keeps no state, the worker lives for
 *    thousands of requests;
 *  - a closure's exception reaches the command (a broken check is a failing report that gets seen, not a thinner one).
 */
final class WatchChecks
{
    /** @var array<string,array{owner:string,fn:Closure}> */
    private static array $checks = [];

    /** @param Closure(): list<array{problem:bool,line:string}> $check */
    public static function register(string $key, string $owner, Closure $check): void
    {
        $taken = self::$checks[$key]['owner'] ?? null;
        if ($taken !== null && $taken !== $owner) {
            throw new \LogicException("watch check '{$key}' is already registered by '{$taken}' (second registration by '{$owner}')");
        }
        self::$checks[$key] = ['owner' => $owner, 'fn' => $check];
    }

    /** @return list<array{problem:bool,line:string}> the rows of every registered check, in registration order */
    public static function run(): array
    {
        $rows = [];
        foreach (self::$checks as $check) {
            foreach (($check['fn'])() as $row) {
                $rows[] = ['problem' => (bool) $row['problem'], 'line' => (string) $row['line']];
            }
        }

        return $rows;
    }

    /** test seam: empties the registry and hands back what was in it, so the test can put it back (the statics outlive a test) */
    public static function flush(): array
    {
        $was = self::$checks;
        self::$checks = [];

        return $was;
    }

    /** test seam */
    public static function restore(array $checks): void
    {
        self::$checks = $checks;
    }
}

<?php

declare(strict_types=1);

namespace App\Features;

use App\Contracts\FeatureUpgradeTask;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * slots.data.upgrade_tasks: the work a feature does once, after its migrations, recorded in feature_upgrade_tasks so it is never run again.
 *
 * Two servers (or two commands) may reach the same feature together, so a task is run under a database lock per feature (GET_LOCK, which both
 * MySQL 8 and MariaDB have), and what is pending is read AGAIN after the lock is taken. A GET_LOCK name is global to the MySQL server, so the name
 * holds the database too (lockName): two databases on one server (two clients, or two CI runs) never wait for each other's lock. A ledger row that is already there when the task is
 * recorded (a run that got in by another door) counts as done, not as a failure.
 */
final class UpgradeTasks
{
    public const TABLE = 'feature_upgrade_tasks';

    /** @return list<string> the classes the manifest names */
    public static function declared(array $manifest): array
    {
        return array_values(array_filter((array) ($manifest['slots']['data']['upgrade_tasks'] ?? []), 'is_string'));
    }

    /** @return list<string> the declared classes not recorded yet for this feature, in the order the manifest lists them */
    public static function pending(string $slug, array $manifest): array
    {
        $declared = self::declared($manifest);
        if ($declared === []) {
            return [];
        }
        if (! Schema::hasTable(self::TABLE)) {
            throw new UpgradeTaskFailed(self::TABLE . ' does not exist: run php artisan migrate first');
        }
        $done = DB::table(self::TABLE)->where('feature_slug', $slug)->pluck('task')->all();

        return array_values(array_diff($declared, $done));
    }

    /**
     * For a plan, which writes nothing and may be asked before the ledger table exists: what a run would do.
     *
     * @return list<string>
     */
    public static function plannedFor(string $slug, array $manifest): array
    {
        return Schema::hasTable(self::TABLE) ? self::pending($slug, $manifest) : self::declared($manifest);
    }

    /**
     * Runs what is pending, one at a time, recording each after it returns. Stops at the first that fails.
     *
     * @return array<string,int> class => what it reported
     */
    public static function run(string $slug, array $manifest): array
    {
        if (self::pending($slug, $manifest) === []) {
            return [];
        }

        $ran = [];
        $lock = self::lock($slug);
        try {
            // read again: another server may have run (and recorded) them while this one waited for the lock
            foreach (self::pending($slug, $manifest) as $class) {
                // and once more for each task: an earlier task of this run may have been long, and another server may have finished this one meanwhile
                if (DB::table(self::TABLE)->where(['feature_slug' => $slug, 'task' => $class])->exists()) {
                    continue;
                }
                if (! class_exists($class) || ! is_subclass_of($class, FeatureUpgradeTask::class)) {
                    throw new UpgradeTaskFailed("upgrade task {$class} of {$slug} is not a loadable App\\Contracts\\FeatureUpgradeTask");
                }
                try {
                    $count = app($class)->run();
                } catch (\Throwable $e) {
                    throw new UpgradeTaskFailed("upgrade task {$class} of {$slug} failed and was not recorded: " . mb_substr($e->getMessage(), 0, 300), 0, $e);
                }
                try {
                    DB::table(self::TABLE)->insert(['feature_slug' => $slug, 'task' => $class, 'result' => max(0, (int) $count), 'ran_at' => now()]);
                } catch (UniqueConstraintViolationException) {
                    // recorded meanwhile by a run that did not wait for the lock: it is done
                }
                $ran[$class] = (int) $count;
            }
        } finally {
            self::unlock($lock);
        }

        return $ran;
    }

    /** the GET_LOCK name of a feature in a database (the connection's own when null): at most 64 characters, the limit of MySQL and MariaDB */
    public static function lockName(string $slug, ?string $database = null): string
    {
        $database ??= (string) DB::connection()->getDatabaseName();
        $name = 'feature_upgrade:' . $database . ':' . $slug;

        return strlen($name) > 64 ? 'feature_upgrade:' . md5($database . ':' . $slug) : $name;
    }

    /** @return string|null the lock's name (null when the driver has no named locks) */
    private static function lock(string $slug): ?string
    {
        if (! in_array(DB::connection()->getDriverName(), ['mysql', 'mariadb'], true)) {
            return null;
        }
        $name = self::lockName($slug);
        $wait = max(0, (int) config('app.feature_upgrade_lock_wait', 60));
        $got = DB::selectOne('SELECT /*+ MAX_EXECUTION_TIME(' . (($wait + 10) * 1000) . ') */ GET_LOCK(?, ?) AS got', [$name, $wait]);
        if ((int) ($got->got ?? 0) !== 1) {
            throw new UpgradeTaskFailed("upgrade tasks of {$slug}: another run holds the lock {$name} (waited {$wait}s); nothing was run");
        }

        return $name;
    }

    private static function unlock(?string $name): void
    {
        if ($name !== null) {
            DB::selectOne('SELECT /*+ MAX_EXECUTION_TIME(10000) */ RELEASE_LOCK(?) AS released', [$name]);
        }
    }
}

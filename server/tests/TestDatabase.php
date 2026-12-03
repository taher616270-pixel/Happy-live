<?php

namespace Tests;

use PDO;
use RuntimeException;

/**
 * The one answer to "which database do the tests use, and is it current?".
 *
 * There used to be two answers and they disagreed. Laravel picks its env file
 * from the process-level APP_ENV, which it reads before .env is parsed, so the
 * choice depends on how the process was started rather than on anything in the
 * repository:
 *
 *   php artisan migrate         no APP_ENV exported  -> .env         -> appgo_qa_test
 *   phpunit / php artisan test  APP_ENV=testing, pinned
 *                               by phpunit.xml       -> .env.testing -> appgo_refresh_suite
 *
 * One command provisioned a schema and the other tested a different one. On
 * one occasion the tested database was 352 migrations behind: every guard whose
 * tables were missing called markTestSkipped, PHPUnit does not count a skip as
 * a failure, and the run printed "OK" and exited 0. A money suite that had not
 * executed read as green for four days.
 *
 * Neither file is wrong on its own, and .env.testing is gitignored so no fix
 * written into it survives a clone. The fix has to be tracked code that every
 * entry point passes through, which is this class: both bootstraps and the
 * schema guard test resolve the name and the pending list here, so the halves
 * agree by construction instead of by coincidence.
 */
final class TestDatabase
{
    public static function root(): string
    {
        return dirname(__DIR__);
    }

    /**
     * A value as the booting application will see it.
     *
     * PHPUnit writes its <php><server> entries into $_SERVER before the
     * bootstrap file runs (and does not put them in getenv), while an exported
     * shell variable arrives through getenv. Laravel's Env reader consults the
     * same two places ahead of any .env file, so a value set either way wins
     * there too - which is what lets a test run force both halves onto
     * one database by exporting DB_DATABASE.
     */
    public static function env(string $key): ?string
    {
        if (isset($_SERVER[$key]) && $_SERVER[$key] !== '') {
            return (string) $_SERVER[$key];
        }

        $exported = getenv($key);

        return ($exported === false || $exported === '') ? null : $exported;
    }

    /** The env file Laravel will load: .env.{APP_ENV} when it exists, else .env. */
    public static function envFile(): string
    {
        $environment = self::env('APP_ENV');

        if ($environment !== null && is_readable(self::root() . '/.env.' . $environment)) {
            return self::root() . '/.env.' . $environment;
        }

        return self::root() . '/.env';
    }

    public static function readFromFile(string $file, string $key): ?string
    {
        if (! is_readable($file)) {
            return null;
        }

        foreach (file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
            if (preg_match('/^\s*' . preg_quote($key, '/') . '\s*=\s*"?([^"\s#]*)"?/', $line, $found)) {
                return $found[1];
            }
        }

        return null;
    }

    public static function setting(string $key, ?string $default = null): ?string
    {
        $value = self::env($key) ?? self::readFromFile(self::envFile(), $key);

        return ($value === null || $value === '') ? $default : $value;
    }

    /** The database the test process is about to talk to. */
    public static function name(): ?string
    {
        return self::setting('DB_DATABASE');
    }

    /**
     * Where the database name came from. The whole incident was two sources
     * disagreeing, so a message about it that does not say which one it read
     * is not much of a message.
     */
    public static function nameSource(): string
    {
        return self::env('DB_DATABASE') !== null
            ? 'the DB_DATABASE environment variable'
            : self::envFile();
    }

    public static function driver(): string
    {
        return self::setting('DB_CONNECTION', 'mysql');
    }

    /**
     * Every migration the application would run, keyed the way Laravel records it.
     *
     * @param  string|null  $root  the checkout to read (this one unless a test names a scratch tree)
     */
    public static function migrationFiles(?string $root = null): array
    {
        $root ??= self::root();
        $paths = [$root . '/database/migrations'];

        // the statuses file the app itself will read: a scratch install names its own, with only its modules on
        $statuses = self::env('MODULES_STATUSES_FILE') ?? $root . '/modules_statuses.json';
        $modules = is_readable($statuses)
            ? (json_decode((string) file_get_contents($statuses), true) ?: [])
            : [];
        $refused = in_array(true, $modules, true) ? self::refusedModules($root, $statuses) : [];

        foreach ($modules as $module => $enabled) {
            // A disabled module never registers its provider, so its migrations
            // are not pending - counting them would fail a healthy schema.
            // A module the feature registry refuses is off too (App\Features\FeatureActivator): `artisan migrate` skips it, so
            // counting it here would make the gate demand migrations nothing can run, and stop every run with no way out.
            if ($enabled && ! isset($refused[$module])) {
                $paths[] = $root . '/Modules/' . $module . '/Database/Migrations';
            }
        }

        $names = [];

        foreach ($paths as $path) {
            foreach (glob($path . '/*.php') ?: [] as $file) {
                $names[basename($file, '.php')] = true;
            }
        }

        return array_keys($names);
    }

    /**
     * The modules the application will not start although the switch file has them on: the registry's failed() list, which is what
     * FeatureActivator turns off. Built the way FeatureRegistry::make() builds its own (the gate runs before the application exists, so no
     * container here).
     *
     * @return array<string,string> module folder => why it is refused
     */
    private static function refusedModules(string $root, string $statuses): array
    {
        $raw = self::env('FEATURES_DISABLED');
        $disabled = $raw !== null ? array_values(array_filter(array_map('trim', explode(',', $raw)))) : [];

        return (new \App\Features\FeatureRegistry($root . '/Modules', $statuses, $root . '/bootstrap/cache/features.php', $disabled))->failed();
    }

    public static function connect(): PDO
    {
        $dsn = sprintf(
            'mysql:host=%s;port=%s;dbname=%s',
            self::setting('DB_HOST', '127.0.0.1'),
            self::setting('DB_PORT', '3306'),
            (string) self::name()
        );

        return new PDO($dsn, (string) self::setting('DB_USERNAME', 'root'), (string) self::setting('DB_PASSWORD', ''), [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        ]);
    }

    /**
     * Migrations this database has not run.
     *
     * A missing `migrations` table means nothing has run at all, so everything
     * is pending - which is the honest answer for an unprovisioned schema.
     */
    public static function pendingMigrations(): array
    {
        $database = self::name();

        if ($database === null) {
            throw new RuntimeException('No DB_DATABASE resolved from ' . self::envFile() . ' or the environment.');
        }

        $connection = self::connect();

        $hasTable = $connection
            ->query("SHOW TABLES LIKE 'migrations'")
            ->fetchColumn();

        $applied = $hasTable === false
            ? []
            : $connection->query('SELECT migration FROM migrations')->fetchAll(PDO::FETCH_COLUMN);

        $pending = array_values(array_diff(self::migrationFiles(), $applied));
        sort($pending);

        return $pending;
    }

    /**
     * One line on STDERR whenever the schema gate does not run.
     *
     * It is not a failure - both stand-downs are deliberate - but it is the
     * difference between "the schema was checked" and "nothing was checked",
     * and the run prints the same OK either way.
     */
    private static function announceStandDown(string $reason): void
    {
        fwrite(STDERR, PHP_EOL
            . '  !! SCHEMA GATE OFF: ' . $reason . '.' . PHP_EOL
            . '     Nothing verified that ' . (self::name() ?? '(no database)') . ' is current, so a guard whose' . PHP_EOL
            . '     tables are missing will skip. failOnSkipped="true" still turns that red.' . PHP_EOL . PHP_EOL);
    }

    /**
     * Stop the run when the schema is behind the migrations.
     *
     * This is the earlier, readable half of the answer to the false green. The
     * later half is failOnSkipped="true" in the PHPUnit configs, which turns a
     * skip into a non-zero exit no matter how the suite was started. Both are
     * needed: without this gate a stale schema still fails, but as several
     * hundred red skips instead of one sentence naming the database and the
     * command that fixes it.
     *
     * ALLOW_STALE_TEST_SCHEMA=1 exists only for provisioning a database from
     * empty; it does not switch off failOnSkipped, so a stale run still ends
     * red. There is no combination that returns a silent green.
     *
     * @param  callable(string, string): void  $fail
     */
    public static function refuseIfSchemaIsBehind(callable $fail): void
    {
        // Standing down is announced, never silent. A gate that disappears
        // without saying so reads exactly like a gate that passed, which is
        // the whole shape of that false green.
        if (self::env('ALLOW_STALE_TEST_SCHEMA') !== null) {
            self::announceStandDown('ALLOW_STALE_TEST_SCHEMA is set');

            return;
        }

        // The gate reads the schema over PDO/MySQL. DB_CONNECTION=sqlite (the
        // two commented lines in phpunit.xml are one edit away) leaves it with
        // nothing to read, so it says so instead of vanishing.
        if (self::driver() !== 'mysql') {
            self::announceStandDown('DB_CONNECTION=' . self::driver() . ', and this gate reads MySQL only');

            return;
        }

        try {
            $pending = self::pendingMigrations();
        } catch (\Throwable $e) {
            $fail('THE TEST DATABASE CANNOT BE READ', implode(PHP_EOL, [
                '  Resolved from:  ' . self::nameSource(),
                '  Database:       ' . (self::name() ?? '(none)'),
                '',
                '  ' . $e->getMessage(),
                '',
                '  The suite cannot report on a schema it cannot see, so it stops',
                '  here rather than skipping its way to a green run.',
            ]));

            return;
        }

        if ($pending === []) {
            return;
        }

        $fail('THE TEST DATABASE IS BEHIND THE MIGRATIONS', implode(PHP_EOL, [
            '  Database:       ' . self::name(),
            '  Resolved from:  ' . self::nameSource(),
            '  Pending:        ' . count($pending) . ' migration(s)',
            '',
            '  Newest missing:',
            '    ' . implode(PHP_EOL . '    ', array_slice($pending, -5)),
            '',
            '  Tests whose tables are missing call markTestSkipped, and PHPUnit does',
            '  not count a skip as a failure, so this used to print OK and exit 0.',
            '',
            '  Bring it up to date:',
            '    DB_DATABASE=' . self::name() . ' APP_ENV=testing php artisan migrate --force',
            '',
            '  A database that was only migrated has no admin menu sections: seed it once',
            '  (menu tests skip, naming this step, until it has):',
            '    DB_DATABASE=' . self::name() . ' APP_ENV=testing php artisan db:seed --class=AdminMenuRebuildSeeder --force',
            '',
            '  Exporting DB_DATABASE is what makes artisan and phpunit agree: without',
            '  it artisan reads .env and phpunit reads .env.testing, which name',
            '  different databases.',
        ]));
    }
}

<?php

use Illuminate\Support\Str;

// Parse EthioDeploy's REDIS_URL once, without exposing credentials.
// Individual REDIS_* variables remain supported as a fallback.
$redisUrl = (string) env('REDIS_URL', '');
$redisUrlParts = $redisUrl !== '' ? parse_url($redisUrl) : false;

if ($redisUrl !== '' && $redisUrlParts === false) {
    throw new RuntimeException('REDIS_URL is not a valid URL.');
}

$redisUrlScheme = is_array($redisUrlParts) ? strtolower((string) ($redisUrlParts['scheme'] ?? 'redis')) : 'redis';
$redisUrlHost = is_array($redisUrlParts) ? (string) ($redisUrlParts['host'] ?? '') : '';
$redisUrlPort = is_array($redisUrlParts) ? (int) ($redisUrlParts['port'] ?? 6379) : 6379;
$redisUrlUser = is_array($redisUrlParts) && isset($redisUrlParts['user'])
    ? rawurldecode((string) $redisUrlParts['user'])
    : null;
$redisUrlPassword = is_array($redisUrlParts) && isset($redisUrlParts['pass'])
    ? rawurldecode((string) $redisUrlParts['pass'])
    : null;
$redisUrlDatabase = is_array($redisUrlParts)
    ? ltrim((string) ($redisUrlParts['path'] ?? ''), '/')
    : '';

if (! in_array($redisUrlScheme, ['redis', 'rediss', 'tcp', 'tls'], true)) {
    throw new RuntimeException('Unsupported REDIS_URL scheme. Use redis:// or rediss://.');
}

$redisHost = $redisUrlHost !== '' ? $redisUrlHost : (string) env('REDIS_HOST', '127.0.0.1');
$redisPort = $redisUrlHost !== '' ? $redisUrlPort : (int) env('REDIS_PORT', 6379);
$redisPassword = $redisUrlPassword ?? env('REDIS_PASSWORD');
$redisUsername = $redisUrlUser ?? env('REDIS_USERNAME');
$redisTransportHost = in_array($redisUrlScheme, ['rediss', 'tls'], true)
    ? 'tls://' . $redisHost
    : $redisHost;
$redisDefaultDatabase = $redisUrlDatabase !== '' ? $redisUrlDatabase : '0';

// MySQL SSL policy. DISABLED (the safe compatibility default for providers
// using self-signed certificates) disables certificate verification.
// VERIFY_CA / VERIFY_IDENTITY explicitly opt back into certificate validation.
// Read in config so config:cache and Octane workers use the same resolved value.
$mysqlSslMode = strtoupper((string) (env('MYSQL_SSL_MODE') ?: env('DB_SSLMODE', 'DISABLED')));
$mysqlVerifyServerCertificate = in_array($mysqlSslMode, ['VERIFY_CA', 'VERIFY_IDENTITY'], true);
$mysqlSslCa = $mysqlVerifyServerCertificate ? env('MYSQL_ATTR_SSL_CA') : null;

return [

    /*
    |--------------------------------------------------------------------------
    | Default Database Connection Name
    |--------------------------------------------------------------------------
    |
    | Here you may specify which of the database connections below you wish
    | to use as your default connection for all database work. Of course
    | you may use many connections at once using the Database library.
    |
    */

    'default' => env('DB_CONNECTION', 'mysql'),

    /*
    |--------------------------------------------------------------------------
    | Database Connections
    |--------------------------------------------------------------------------
    |
    | Here are each of the database connections setup for your application.
    | Of course, examples of configuring each database platform that is
    | supported by Laravel is shown below to make development simple.
    |
    |
    | All database work in Laravel is done through the PHP PDO facilities
    | so make sure you have the driver for your particular database of
    | choice installed on your machine before you begin development.
    |
    */

    'connections' => [

        'sqlite' => [
            'driver' => 'sqlite',
            'url' => env('DATABASE_URL'),
            'database' => env('DB_DATABASE', database_path('database.sqlite')),
            'prefix' => '',
            'foreign_key_constraints' => env('DB_FOREIGN_KEYS', true),
        ],

        'mysql' => [
            'driver' => 'mysql',
            'url' => env('DATABASE_URL'),
            'host' => env('DB_HOST', '127.0.0.1'),
            'port' => env('DB_PORT', '3306'),
            'database' => env('DB_DATABASE', 'forge'),
            'username' => env('DB_USERNAME', 'forge'),
            'password' => env('DB_PASSWORD', ''),
            'unix_socket' => env('DB_SOCKET', ''),
            'charset' => 'utf8mb4',
            'collation' => 'utf8mb4_unicode_ci',
            'prefix' => '',
            'prefix_indexes' => true,
            'strict' => true,
            'engine' => null,
            // Note: a 'pool' (min/max) key has no effect on the standard Laravel mysql driver -
            // it is ignored entirely and does not cap database connections, so it was removed to avoid misleading.
            // Under Octane/Swoole every worker opens one persistent PDO connection, so the real number of connections =
            // (OCTANE_WORKERS + OCTANE_TASK_WORKERS) x replicas. Capacity is controlled
            // by sizing the worker count against max_connections on the database server, not through this key.
            'options' => extension_loaded('pdo_mysql') ? array_filter([
                // Honor MYSQL_SSL_MODE first, then DB_SSLMODE. DISABLED avoids
                // rejecting self-signed provider certificates; verification can
                // be explicitly enabled with VERIFY_CA or VERIFY_IDENTITY.
                PDO::MYSQL_ATTR_SSL_CA => $mysqlSslCa,
                PDO::MYSQL_ATTR_SSL_VERIFY_SERVER_CERT => $mysqlVerifyServerCertificate,
                PDO::ATTR_TIMEOUT => env('DB_CONNECTION_TIMEOUT', 10),
                // ✅ Heartbeat to detect stale connections
                //
                // lock_wait_timeout controls the
                // metadata lock wait (not the row lock - that is innodb_lock_wait_timeout, which already
                // defaults to 50 seconds), and it is what ALTER TABLE waits on. MySQL's default is
                // a full year, so an ALTER stuck behind a long transaction used to lock the table
                // indefinitely for every connection. That was handled by hand in each
                // migration (SET SESSION lock_wait_timeout inside it), and any
                // migration that forgot to set it stayed exposed. The limit here is a default safety net -
                // a migration that needs longer can still raise it explicitly the same way
                // (`SET SESSION lock_wait_timeout = N`).
                // Supported on both MariaDB and MySQL (one default env value for every environment).
                //
                // max_execution_time (SELECT timeout, milliseconds) is MySQL 8 only -
                // MariaDB (the local test database) rejects it as an "Unknown system
                // variable" and every connection fails. That is why it has no default here:
                // it must be set explicitly with DB_MAX_EXECUTION_TIME_MS in .env on any
                // MySQL 8 server, and is best left unset locally and in tests.
                PDO::MYSQL_ATTR_INIT_COMMAND => trim(sprintf(
                    "SET SESSION sql_mode='STRICT_TRANS_TABLES', lock_wait_timeout=%d%s",
                    (int) env('DB_LOCK_WAIT_TIMEOUT', 50),
                    env('DB_MAX_EXECUTION_TIME_MS')
                        ? sprintf(', max_execution_time=%d', (int) env('DB_MAX_EXECUTION_TIME_MS'))
                        : ''
                )),
            ]) : [],
        ],

        'pgsql' => [
            'driver' => 'pgsql',
            'url' => env('DATABASE_URL'),
            'host' => env('DB_HOST', '127.0.0.1'),
            'port' => env('DB_PORT', '5432'),
            'database' => env('DB_DATABASE', 'forge'),
            'username' => env('DB_USERNAME', 'forge'),
            'password' => env('DB_PASSWORD', ''),
            // 'utf8' is correct and intended here: UTF8 in PostgreSQL already covers 4 bytes,
            // and 'utf8mb4' is a MySQL-specific name that PostgreSQL's client_encoding rejects.
            'charset' => 'utf8',
            'prefix' => '',
            'prefix_indexes' => true,
            'schema' => 'public',
            'sslmode' => 'prefer',
        ],

        'sqlsrv' => [
            'driver' => 'sqlsrv',
            'url' => env('DATABASE_URL'),
            'host' => env('DB_HOST', 'localhost'),
            'port' => env('DB_PORT', '1433'),
            'database' => env('DB_DATABASE', 'forge'),
            'username' => env('DB_USERNAME', 'forge'),
            'password' => env('DB_PASSWORD', ''),
            // 'utf8' is correct and intended here: the sqlsrv driver does not know 'utf8mb4'
            // (a MySQL name); encoding in SQL Server is managed through the server collation.
            'charset' => 'utf8',
            'prefix' => '',
            'prefix_indexes' => true,
        ],

    ],

    /*
    |--------------------------------------------------------------------------
    | Migration Repository Table
    |--------------------------------------------------------------------------
    |
    | This table keeps track of all the migrations that have already run for
    | your application. Using this information, we can determine which of
    | the migrations on disk haven't actually been run in the database.
    |
    */

    'migrations' => 'migrations',

    /*
    |--------------------------------------------------------------------------
    | Redis Databases
    |--------------------------------------------------------------------------
    |
    | Redis is an open source, fast, and advanced key-value store that also
    | provides a richer body of commands than a typical key-value system
    | such as APC or Memcached. Laravel makes it easy to dig right in.
    |
    */

    'redis' => [

        'client' => env('REDIS_CLIENT', 'phpredis'),

        'options' => [
            'cluster' => env('REDIS_CLUSTER', 'redis'),
            'prefix' => env('REDIS_PREFIX', Str::slug(env('APP_NAME', 'laravel'), '_').'_database_'),
        ],

        'default' => [
            'url' => null,
            'host' => $redisTransportHost,
            'username' => $redisUsername,
            'password' => $redisPassword,
            'port' => $redisPort,
            'database' => env('REDIS_DB', $redisDefaultDatabase),
            'read_timeout' => 2.0,
            'timeout' => 2.0,
            'retry_after' => 5000,
        ],

        // A blocking worker's socket read has to outlast the block itself.
        //
        // 'default' gives up on a read after 2s deliberately: a web request must
        // not hang on a sick Redis. But a queue worker asks Redis to hold
        // a BLPOP open for several seconds, so every one of those reads would
        // die at the 2s timeout and fall back to the retry loop instead of
        // picking the job up on arrival.
        //
        // Same host and database as 'default' - the lists must be the same lists.
        // Only the read timeout differs, and it has to stay above every block_for
        // in config/queue.php; QueueBlocksLongerThanItsSocketWaitsTest holds that.
        'queue' => [
            'url' => null,
            'host' => $redisTransportHost,
            'username' => $redisUsername,
            'password' => $redisPassword,
            'port' => $redisPort,
            'database' => env('REDIS_DB', $redisDefaultDatabase),
            'read_timeout' => (float) env('REDIS_QUEUE_READ_TIMEOUT', 60),
            'timeout' => 2.0,
            'retry_after' => 5000,
        ],

        'cache' => [
            'url' => null,
            'host' => $redisTransportHost,
            'username' => $redisUsername,
            'password' => $redisPassword,
            'port' => $redisPort,
            'database' => env('REDIS_CACHE_DB', '1'),
            'read_timeout' => 2.0,
            'timeout' => 2.0,
        ],

        'session' => [
            'url' => null,
            'host' => $redisTransportHost,
            'username' => $redisUsername,
            'password' => $redisPassword,
            'port' => $redisPort,
            'database' => env('REDIS_SESSION_DB', '2'),
            'read_timeout' => 2.0,
            'timeout' => 2.0,
        ],

    ],

];

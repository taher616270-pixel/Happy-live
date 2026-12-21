<?php

declare(strict_types=1);

/**
 * Runtime Redis health check for EthioDeploy. Exit 0 only when the configured
 * Redis connection answers; never prints the URL, host credentials or password.
 */

require dirname(__DIR__) . '/vendor/autoload.php';

$app = require dirname(__DIR__) . '/bootstrap/app.php';
$kernel = $app->make(\Illuminate\Contracts\Console\Kernel::class);
$kernel->bootstrap();

try {
    if (! extension_loaded('redis')) {
        config(['database.redis.client' => 'predis']);
    }

    $reply = \Illuminate\Support\Facades\Redis::connection('default')->ping();
    if ($reply === false || $reply === null) {
        throw new RuntimeException('Redis did not answer PING.');
    }

    fwrite(STDOUT, "[startup] Redis connection is healthy.\n");
    exit(0);
} catch (Throwable $e) {
    fwrite(STDERR, '[startup] Redis unavailable (' . get_class($e) . '); using safe non-Redis drivers for this boot.\n');
    exit(1);
}

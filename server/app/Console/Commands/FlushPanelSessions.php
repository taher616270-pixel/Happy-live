<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Redis;

/**
 * Signs every panel account out by deleting stored sessions (a one-off release step: sessions opened
 * before the password stamp existed have none). Never FLUSHDB/KEYS: the same redis holds locks and queues.
 */
class FlushPanelSessions extends Command
{
    protected $signature = 'panel:sessions-flush {--dry-run : Count what would be deleted, delete nothing}';
    protected $description = 'Delete panel login sessions on the configured session driver (redis: SCAN + UNLINK of admin sessions only)';

    private const ADMIN_LOGIN_MARK = 'login_admin_';

    public function handle(): int
    {
        $dry = (bool) $this->option('dry-run');
        $driver = (string) config('session.driver');

        $count = match ($driver) {
            'redis' => $this->flushRedis($dry),
            'database' => $this->flushDatabase($dry),
            'file' => $this->flushFiles($dry),
            'array' => 0,
            default => null,
        };

        if ($count === null) {
            $this->error("Session driver '{$driver}' is not supported by this command.");

            return self::FAILURE;
        }

        $verb = $dry ? 'would delete' : 'deleted';
        $this->info("Session driver {$driver}: {$verb} {$count} session(s)" . ($dry ? ' (dry run, nothing was deleted).' : '.'));
        if (! $dry) {
            Log::warning('panel sessions flushed', ['driver' => $driver, 'count' => $count]);
        }

        return self::SUCCESS;
    }

    /** SCAN the session keys (never KEYS), keep the ones that hold a panel login, UNLINK them in batches. */
    private function flushRedis(bool $dry): int
    {
        $store = (string) (config('session.store') ?: 'redis');
        $name = config('session.connection') ?: config('cache.stores.' . $store . '.connection', 'default');
        $conn = Redis::connection($name);

        $clientPrefix = (string) config('database.redis.options.prefix', '');
        $cachePrefix = (string) config('cache.prefix');
        $keyPrefix = $cachePrefix === '' ? '' : $cachePrefix . ':';

        // SCAN is not prefixed by the client, and returns full key names; commands we send back ARE prefixed.
        $pattern = $this->escapeGlob($clientPrefix . $keyPrefix) . '*';
        $cursor = '0';
        $found = 0;
        $batch = [];

        do {
            $res = $conn->scan($cursor, ['match' => $pattern, 'count' => 500]);
            if (! is_array($res)) {
                break;
            }
            [$cursor, $keys] = $res;

            foreach ((array) $keys as $full) {
                $full = (string) $full;
                $rest = $clientPrefix !== '' && str_starts_with($full, $clientPrefix) ? substr($full, strlen($clientPrefix)) : $full;
                $id = substr($rest, strlen($keyPrefix));
                // A session id is 40 alphanumerics; the cache holds plenty else under the same prefix.
                if (! preg_match('/^[A-Za-z0-9]{40}$/', $id)) {
                    continue;
                }
                $value = $conn->get($rest);
                if (! is_string($value) || ! str_contains($value, self::ADMIN_LOGIN_MARK)) {
                    continue;
                }

                $found++;
                $batch[] = $rest;
                if (! $dry && count($batch) >= 200) {
                    $conn->unlink(...$batch);
                    $batch = [];
                }
            }
        } while ((string) $cursor !== '0');

        if (! $dry && $batch) {
            $conn->unlink(...$batch);
        }

        return $found;
    }

    private function flushDatabase(bool $dry): int
    {
        $query = DB::connection(config('session.connection'))->table((string) config('session.table', 'sessions'));

        return $dry ? (int) $query->count() : (int) $query->delete();
    }

    private function flushFiles(bool $dry): int
    {
        $count = 0;
        foreach (glob(rtrim((string) config('session.files'), '/' . chr(92)) . DIRECTORY_SEPARATOR . '*') ?: [] as $file) {
            if (! is_file($file) || basename($file) === '.gitignore') {
                continue;
            }
            if ($dry || @unlink($file)) {
                $count++;
            }
        }

        return $count;
    }

    private function escapeGlob(string $s): string
    {
        return addcslashes($s, "*?[]\\");
    }
}

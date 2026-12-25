<?php

declare(strict_types=1);

namespace App\Features;

/**
 * Remembers FirstPartyCatalogue::contentHash() of a module folder between processes, so a boot does not read 11k files again.
 *
 * What is trusted is only a hash that THIS code computed from the folder in full, while the folder looked exactly as it looks now:
 * the memo key is a cheap fingerprint of the tree (path, type, size, mtime, ctime and inode of every entry, from lstat: no file is opened). Any
 * file added, removed, resized, rewritten, replaced by a link, or touched changes the fingerprint and the folder is hashed in full again.
 * The memo file (bootstrap/cache/module-hashes.json, JSON: it is never executed) is signed with HMAC-SHA256 under APP_KEY. That protects ONLY against a
 * memo that comes from outside (a tarball, a backup, another machine's cache). It does NOT protect against whoever can write into bootstrap/cache and read
 * .env: that one can also write the module and sign its own memo. That is the same threat model as bootstrap/cache/features.php, which has always been
 * trusted at boot with no check at all. Without an APP_KEY there is no memo.
 *
 * Everything that runs a module's code (feature:install/upgrade, migrations, UpgradeTasks, ALTERs, panel slots) hashes in full: see
 * FirstPartyCatalogue::problemInFull(). Only the boot scan of FeatureRegistry reads the memo.
 *
 * Known limit, by design of every stat-based check: a rewrite that keeps size, mtime, ctime and inode (possible only with a clock set back
 * on a Linux server, or on a Windows dev laptop where ctime is the creation time) is not seen until the next `feature:cache` / feature:install,
 * which always hash in full (see withoutMemo()).
 */
final class ModuleHashMemo
{
    // 2: the voice-rooms overlay hash (binaries read from deploy payloads);
    // a memo frozen from the un-materialized folder must not be trusted.
    private const VERSION = 2;

    /** @var array<string,array{fp:string,hash:string}>|null */
    private static ?array $entries = null;

    private static bool $dirty = false;

    private static bool $flushRegistered = false;

    private static int $bypass = 0;

    /** the memo file; null = bootstrap/cache/module-hashes.json of this checkout */
    private static ?string $file = null;

    private static ?string $key = null;

    private const RACY_SECONDS = 3;

    /** for tests: the clock of the racy check */
    private static ?int $now = null;

    /** for tests: replaces lstat() of the walk, and runs right after the content was read */
    private static ?\Closure $lstat = null;

    private static ?\Closure $afterHash = null;

    public static function hashOf(string $dir): string
    {
        $key = self::key();
        $fp = null;
        $name = null;
        if ($key !== '') {
            $real = realpath($dir);
            $racy = false;
            $fp = $real === false ? null : self::fingerprint($real, $racy);
            if ($fp !== null && $racy) {
                $fp = null;   // a tree written in the last seconds is hashed in full and not remembered
            }
            if ($fp !== null) {
                $name = str_replace('\\', '/', (string) $real);
                $hit = self::$bypass === 0 ? (self::load($key)[$name] ?? null) : null;   // a full pass never reads the memo, it rewrites it
                if ($hit !== null && hash_equals($hit['fp'], $fp)) {
                    return $hit['hash'];
                }
            }
        }
        // the fingerprint above was taken BEFORE the content is read: a change while hashing shows up as a different fingerprint next time
        $hash = FirstPartyCatalogue::contentHash($dir);
        if (self::$afterHash !== null) {
            (self::$afterHash)();
        }
        if ($fp !== null && $name !== null) {
            self::load($key);
            self::$entries[$name] = ['fp' => $fp, 'hash' => $hash];
            self::$dirty = true;
            if (! self::$flushRegistered) {
                self::$flushRegistered = true;
                register_shutdown_function([self::class, 'flush']);
            }
        }

        return $hash;
    }

    /** runs $fn with every folder hashed in full (feature:cache, installs): the memo is not trusted, and is rewritten from the result */
    public static function withoutMemo(callable $fn): mixed
    {
        self::$bypass++;
        try {
            return $fn();
        } finally {
            self::$bypass--;
        }
    }

    /**
     * Cheap fingerprint of a folder, or null when the tree must be looked at by the full hash instead (a link, a path that leaves the folder, an
     * unreadable folder, something that is neither a file nor a folder): the full hash then refuses it with its own message.
     */
    public static function fingerprint(string $root, ?bool &$racy = null): ?string
    {
        $root = rtrim(str_replace('\\', '/', $root), '/');
        $lines = [];
        $newest = 0;
        if (! self::walk($root, '', $root, $lines, $newest)) {
            return null;
        }
        // "racy" like git: something changed in the last seconds, so another write of the same size could still share its mtime and ctime
        $racy = $newest >= (self::$now ?? time()) - self::RACY_SECONDS;
        sort($lines, SORT_STRING);

        return hash('sha256', implode("\n", $lines));
    }

    /** @param string[] $lines */
    private static function walk(string $root, string $rel, string $abs, array &$lines, int &$newest): bool
    {
        $names = @scandir($abs, SCANDIR_SORT_NONE);
        if ($names === false) {
            return false;
        }
        foreach ($names as $n) {
            if ($n === '.' || $n === '..') {
                continue;
            }
            $path = $abs . '/' . $n;
            $r = $rel === '' ? $n : $rel . '/' . $n;
            $st = self::$lstat !== null ? (self::$lstat)($path) : @lstat($path);
            if ($st === false) {
                return false;
            }
            $type = $st['mode'] & 0170000;
            if ($type === 0040000) {
                // a Windows junction is a directory to lstat: only its real path tells that it leaves the folder
                $real = realpath($path);
                if ($real === false || ! str_starts_with(str_replace('\\', '/', $real) . '/', $root . '/')) {
                    return false;
                }
                $newest = max($newest, $st['mtime'], $st['ctime']);
                $lines[] = serialize(['d', $r, $st['mode'], $st['mtime'], $st['ctime'], $st['ino']]);
                if (! self::walk($root, $r, $path, $lines, $newest)) {
                    return false;
                }
            } elseif ($type === 0100000) {
                $newest = max($newest, $st['mtime'], $st['ctime']);
                // serialize() is length-prefixed: no file name (a newline or a '|' in it included) can make one entry read as two
                $lines[] = serialize(['f', $r, $st['mode'], $st['size'], $st['mtime'], $st['ctime'], $st['ino']]);
            } else {
                return false;
            }
        }

        return true;
    }

    /** writes the memo when this process learned something (also run at shutdown); a read-only checkout just keeps hashing */
    public static function flush(): void
    {
        $key = self::key();
        if (! self::$dirty || self::$entries === null || $key === '') {
            return;
        }
        $file = self::file();
        $body = json_encode(self::$entries, JSON_UNESCAPED_SLASHES);
        if ($body === false) {
            return;
        }
        $doc = json_encode(['v' => self::VERSION, 'mac' => hash_hmac('sha256', $body, $key), 'body' => $body], JSON_UNESCAPED_SLASHES);
        $tmp = $file . '.' . bin2hex(random_bytes(4)) . '.tmp';
        if ($doc === false || @file_put_contents($tmp, $doc) === false) {
            @unlink($tmp);

            return;
        }
        if (! @rename($tmp, $file)) {
            @unlink($tmp);

            return;
        }
        self::$dirty = false;
    }

    /** @return array<string,array{fp:string,hash:string}> */
    private static function load(string $key): array
    {
        if (self::$entries !== null) {
            return self::$entries;
        }
        self::$entries = [];
        $raw = @file_get_contents(self::file());
        $doc = $raw === false ? null : json_decode($raw, true, 8);
        if (! is_array($doc) || ($doc['v'] ?? null) !== self::VERSION || ! is_string($doc['mac'] ?? null) || ! is_string($doc['body'] ?? null)
            || ! hash_equals(hash_hmac('sha256', $doc['body'], $key), $doc['mac'])) {
            return self::$entries;
        }
        $entries = json_decode($doc['body'], true, 8);
        if (! is_array($entries)) {
            return self::$entries;
        }
        foreach ($entries as $name => $e) {
            if (is_string($name) && is_array($e) && is_string($e['fp'] ?? null) && is_string($e['hash'] ?? null)) {
                self::$entries[$name] = ['fp' => $e['fp'], 'hash' => $e['hash']];
            }
        }

        return self::$entries;
    }

    private static function file(): string
    {
        return self::$file ?? dirname(__DIR__, 2) . '/bootstrap/cache/module-hashes.json';
    }

    private static function key(): string
    {
        if (self::$key !== null) {
            return self::$key;
        }
        try {
            $k = function_exists('config') ? config('app.key') : null;
        } catch (\Throwable) {
            $k = null;
        }
        $k = is_string($k) ? $k : '';
        if ($k === '') {
            return '';   // the application is not ready yet: this call hashes in full and nothing is remembered
        }

        return self::$key = $k;
    }

    /** for tests: a stand-in for lstat() (false = it failed) and a function run right after the content of a folder was hashed */
    public static function hooksForTests(?\Closure $lstat, ?\Closure $afterHash): void
    {
        self::$lstat = $lstat;
        self::$afterHash = $afterHash;
    }

    /** for tests: where the memo lives and under which key ('' = no memo); null/null = the defaults. Forgets what was loaded. */
    public static function useForTests(?string $file, ?string $key, ?int $now = null): void
    {
        self::$now = $now;
        self::$lstat = null;
        self::$afterHash = null;
        self::$file = $file;
        self::$key = $key;
        self::$entries = null;
        self::$dirty = false;
        self::$bypass = 0;
    }
}

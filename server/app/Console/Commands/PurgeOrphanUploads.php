<?php

namespace App\Console\Commands;

use App\Services\Media\MediaFileService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use League\Flysystem\StorageAttributes;

/**
 * Removes the files nothing points at any more. A file the admin replaces keeps its old copy for a while (a phone may still be downloading
 * it); this is what clears it afterwards.
 *
 * Safe by construction:
 *  - it only LISTS unless --apply is given;
 *  - it works from an ALLOW-LIST: only inside the folders the panel's uploads write to (PANEL_FOLDERS and the features' own 'media.dir'
 *    folders), and only a file whose name is one the upload code generates (a hash, a uuid prefix, or "<column>_<12 random>"). Anything
 *    else on the disk is never looked at: coin.png, user_diamond.png and the other fixed names the code reads (CoinImageMirror::MIRRORS) are
 *    outside it twice over;
 *  - a file is removed only when it is older than --days (default 7) and its NAME shows up in no text, varchar or json cell of any table
 *    (settings included), whatever surrounds it: a url, a json value, a url-encoded query value;
 *  - the references are read again right before the deletes, and the age of each file once more;
 *  - one run at a time (a lock); if any table cannot be read the run stops and deletes nothing.
 */
class PurgeOrphanUploads extends Command
{
    protected $signature = 'purge:orphan-uploads {--apply : delete the files (without it nothing is deleted: dry run)} {--days=7 : only files older than this many days (a whole number, 1 or more)} {--dir=* : only these upload folders (default: all of them)} {--dry-run : the default, accepted for clarity}';

    protected $description = 'List (or with --apply delete) panel uploads that no row or setting points at and that are older than a week';

    /** the folders the panel's own uploads are written to under a new name every time */
    public const PANEL_FOLDERS = [
        'images', 'brand-loader', 'login-video', 'app-icons', 'notification-email-logos',
        'Agencies', 'Store', 'VIP', 'coin', 'usd', 'admin_users',
    ];

    /** the names the upload code generates: a 32-hex hash, a uuid prefix, or a column slug and 12 random characters */
    public const UNIQUE_NAME = '~^(?:[0-9a-f]{32}|[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}_.+|.+_[A-Za-z0-9]{12})(?:\.[A-Za-z0-9]{1,8})?$~';

    private const SKIP_TABLES = ['sessions', 'cache', 'cache_locks'];

    private const TEXT_TYPES = ['char', 'varchar', 'tinytext', 'text', 'mediumtext', 'longtext', 'json'];

    private const INT_TYPES = ['int', 'bigint', 'mediumint', 'smallint'];

    private const BATCH = 1000;

    public function handle(): int
    {
        if ($this->option('apply') && $this->option('dry-run')) {
            $this->error('--apply and --dry-run together: pick one');

            return self::FAILURE;
        }
        $days = (string) $this->option('days');
        if (! ctype_digit($days) || (int) $days < 1) {
            $this->error('--days must be a whole number of 1 or more (got "' . $days . '")');

            return self::FAILURE;
        }
        $disk = Storage::disk(MediaFileService::webDisk());
        $dirs = $this->folders($disk);
        if ($dirs === null) {
            return self::FAILURE;
        }

        $lock = Cache::lock('purge-orphan-uploads', 3 * 3600);
        if (! $lock->get()) {
            $this->error('Another purge:orphan-uploads run is in progress; nothing done');

            return self::FAILURE;
        }
        try {
            return $this->purge($disk, $dirs, (int) $days, (bool) $this->option('apply'));
        } finally {
            $lock->release();
        }
    }

    private function purge($disk, array $dirs, int $days, bool $apply): int
    {
        $cutoff = now()->subDays($days)->getTimestamp();
        try {
            $candidates = $this->candidates($disk, $dirs, $cutoff);
            $referenced = $this->referenced($candidates);
            $orphans = array_diff_key($candidates, $referenced);

            if ($apply && $orphans !== []) {
                // the references again, right before the deletes: a row saved during the run keeps its file
                $orphans = array_diff_key($orphans, $this->referenced($orphans));
            }
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::error('purge:orphan-uploads stopped before deleting anything', ['exception' => $e]);
            $this->error('Stopped, nothing deleted: ' . get_class($e) . ' (the message is in the log)');

            return self::FAILURE;
        }

        $count = 0;
        $deleted = 0;
        $bytes = 0;
        foreach ($orphans as $files) {
            foreach ($files as $path => $size) {
                if ($disk->lastModified($path) > $cutoff) {
                    continue;
                }
                $count++;
                $bytes += $size;
                $this->line(($apply ? 'delete ' : 'orphan ') . $path);
                if ($apply && $disk->delete($path)) {
                    $deleted++;
                }
            }
        }

        $this->info(($apply ? "deleted {$deleted} of {$count}" : "dry run: {$count} orphan files") . ' (' . $bytes . ' bytes); older than ' . $days . ' day(s), referenced by no cell');

        return self::SUCCESS;
    }

    /** @return list<string>|null the folders to look in; null (after saying why) when one asked for is not an upload folder of the panel */
    private function folders($disk): ?array
    {
        $allowed = array_values(array_unique(array_merge(
            self::PANEL_FOLDERS,
            array_values(array_filter(array_column(\App\Admin\Support\PanelSlots::all('media.dir'), 'dir'), 'is_string'))
        )));
        $asked = array_values(array_filter((array) $this->option('dir'), 'strlen'));
        $out = [];
        foreach ($asked as $dir) {
            $clean = trim(str_replace(chr(92), '/', $dir), '/');
            if (str_contains($clean, '..') || str_starts_with($dir, '/') || ! in_array($clean, $allowed, true)) {
                $this->error('--dir=' . $dir . ' is not one of the panel upload folders (' . implode(', ', $allowed) . ')');

                return null;
            }
            $out[] = $clean;
        }
        $out = $out === [] ? $allowed : $out;

        foreach ($out as $dir) {
            if (is_link(rtrim((string) $disk->path($dir), '/'))) {
                $this->error('The upload folder ' . $dir . ' is a symbolic link; it is not followed, nothing done');

                return null;
            }
        }

        return $out;
    }

    /** @return array<string, array<string, int>> file name => [path => bytes] of the files old enough, with a generated name, in the allowed folders, that are not a fixed name the code reads */
    private function candidates($disk, array $dirs, int $cutoff): array
    {
        $fixed = $this->fixedPaths();
        $found = [];
        foreach ($dirs as $dir) {
            /** @var StorageAttributes $item */
            foreach ($disk->getDriver()->listContents($dir, true) as $item) {
                if (! $item->isFile()) {
                    continue;
                }
                $path = $item->path();
                $name = basename($path);
                if (in_array($path, $fixed, true) || str_contains($path, '..') || $name[0] === '.' || ! preg_match(self::UNIQUE_NAME, $name)) {
                    continue;
                }
                if (($item->lastModified() ?? PHP_INT_MAX) > $cutoff || is_link((string) $disk->path($path))) {
                    continue;
                }
                $found[$name][$path] = (int) ($item->fileSize() ?? 0);
            }
        }

        return $found;
    }

    /** @return list<string> the paths the code reads by a fixed name: the mirrors of the coin and diamond pictures */
    private function fixedPaths(): array
    {
        if (! class_exists(\Modules\Wallet\Support\CoinImageMirror::class)) {
            return [];
        }

        return array_merge(...array_values(\Modules\Wallet\Support\CoinImageMirror::MIRRORS));
    }

    /**
     * @param  array<string, mixed>  $wanted  file names to look for
     * @return array<string, true> those of them that show up in any text cell of any table
     */
    private function referenced(array $wanted): array
    {
        $found = [];
        if ($wanted === []) {
            return $found;
        }

        $textColumns = [];
        $hasId = [];
        $rows = DB::select(
            'select table_name as t, column_name as c, data_type as d from information_schema.columns where table_schema = database() and (data_type in (' . implode(',', array_fill(0, count(self::TEXT_TYPES), '?')) . ") or column_name = 'id') order by table_name",
            self::TEXT_TYPES
        );
        foreach ($rows as $row) {
            if ($row->c === 'id' && in_array(strtolower((string) $row->d), self::INT_TYPES, true)) {
                $hasId[$row->t] = true;
            } elseif (in_array(strtolower((string) $row->d), self::TEXT_TYPES, true)) {
                $textColumns[$row->t][] = $row->c;
            }
        }

        foreach ($textColumns as $table => $columns) {
            if (in_array($table, self::SKIP_TABLES, true)) {
                continue;
            }
            if (isset($hasId[$table])) {
                $last = 0;
                while (true) {
                    $batch = DB::table($table)->select(array_merge(['id'], $columns))->where('id', '>', $last)->orderBy('id')->limit(self::BATCH)->get();
                    if ($batch->isEmpty()) {
                        break;
                    }
                    foreach ($batch as $row) {
                        $last = $row->id;
                        $this->scan($row, $wanted, $found);
                    }
                    if (count($found) === count($wanted)) {
                        return $found;
                    }
                }
            } else {
                $pdo = DB::connection()->getPdo();
                $pdo->setAttribute(\PDO::MYSQL_ATTR_USE_BUFFERED_QUERY, false);
                try {
                    foreach (DB::table($table)->select($columns)->cursor() as $row) {
                        $this->scan($row, $wanted, $found);
                    }
                } finally {
                    $pdo->setAttribute(\PDO::MYSQL_ATTR_USE_BUFFERED_QUERY, true);
                }
            }
        }

        return $found;
    }

    private function scan(object $row, array $wanted, array &$found): void
    {
        foreach ((array) $row as $column => $value) {
            if ($column === 'id' || ! is_string($value) || $value === '') {
                continue;
            }
            foreach (self::views($value) as $view) {
                foreach (preg_split('~[^A-Za-z0-9._-]+~', $view, -1, PREG_SPLIT_NO_EMPTY) ?: [] as $token) {
                    if (isset($wanted[$token])) {
                        $found[$token] = true;
                    }
                }
            }
        }
    }

    /** @return list<string> the value as it is, url-decoded, and with json \uXXXX escapes decoded: a name hides in any of them */
    private static function views(string $value): array
    {
        $views = [$value];
        if (str_contains($value, '%')) {
            $views[] = rawurldecode($value);
        }
        if (stripos($value, '\\u') !== false) {
            $views[] = (string) preg_replace_callback('~\\\\u([0-9a-fA-F]{4})~', fn ($m) => mb_chr(hexdec($m[1]), 'UTF-8'), $value);
        }

        return $views;
    }
}

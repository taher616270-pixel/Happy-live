<?php

/*
 * Migration inventory guard.
 *
 * inventory.json maps every migration NAME (file name without .php, the value stored in the `migrations` table) to the
 * sha256 of its content after CRLF -> LF. It covers database/migrations and Modules/<X>/Database/Migrations, so a
 * migration may MOVE between those folders (same name, same bytes) but can never vanish, change, or appear unrecorded.
 *
 * The inventory changes only through an explicit command:   php tools/migrations/inventory.php --write
 * Read-only check (exit 1 on any problem):                   php tools/migrations/inventory.php
 *
 * Storage is split by owner: tools/migrations/inventory.json holds the migrations that sit in database/migrations (the base), and
 * every module that has migrations holds its own in Modules/<X>/Database/migrations.inventory.json. A check reads them all as one
 * list (a migration that moves between the two keeps its name and its hash, so it is still the same entry).
 */

final class MigrationInventory
{
    public const DIRS = ['database/migrations', 'Modules/*/Database/Migrations'];

    /** @return array<string, array<string, string>> name => [relative path => sha256] */
    public static function scan(string $root): array
    {
        $root = rtrim(str_replace('\\', '/', $root), '/');
        $dirs = [];
        foreach (self::DIRS as $pattern) {
            foreach (glob($root . '/' . $pattern, GLOB_ONLYDIR) ?: [] as $dir) {
                $dirs[] = $dir;
            }
        }
        $found = [];
        foreach ($dirs as $dir) {
            $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS));
            foreach ($it as $file) {
                if (! $file->isFile() || strtolower($file->getExtension()) !== 'php') {
                    continue;
                }
                $path = str_replace('\\', '/', $file->getPathname());
                $rel = substr($path, strlen($root) + 1);
                // database/migrations/support/ holds the code the migrations load (BaseMigrationReplay), not migrations
                if (str_starts_with($rel, 'database/migrations/support/')) {
                    continue;
                }
                $found[$file->getBasename('.php')][$rel] = self::hash($path);
            }
        }
        ksort($found);
        foreach ($found as &$paths) {
            ksort($paths);
        }

        return $found;
    }

    public static function hash(string $path): string
    {
        return hash('sha256', str_replace("\r\n", "\n", (string) file_get_contents($path)));
    }

    /** Build the inventory document. Refuses two copies of one name whose bytes differ. */
    public static function build(string $root): array
    {
        $migrations = [];
        $dups = [];
        foreach (self::scan($root) as $name => $paths) {
            if (count(array_unique($paths)) > 1) {
                throw new RuntimeException("Migration name '$name' exists in several places with DIFFERENT content: " . implode(', ', array_keys($paths)));
            }
            $migrations[$name] = reset($paths);
            if (count($paths) > 1) {
                $dups[$name] = array_keys($paths);
            }
        }

        return [
            'normalization' => 'sha256 of file content after CRLF -> LF; key = file name without .php',
            'known_duplicates' => $dups,
            'migrations' => $migrations,
        ];
    }

    /** @return list<string> human readable problems; empty = tree matches the inventory */
    public static function compare(string $root, array $inventory): array
    {
        $recorded = $inventory['migrations'] ?? [];
        $known = $inventory['known_duplicates'] ?? [];
        $scan = self::scan($root);
        $problems = [];

        foreach ($recorded as $name => $sha) {
            if (! isset($scan[$name])) {
                $problems[] = "MISSING: migration '$name' is in the inventory but no longer exists in any migrations folder";
            }
        }
        foreach ($scan as $name => $paths) {
            if (! isset($recorded[$name])) {
                $problems[] = "NEW: migration '$name' (" . implode(', ', array_keys($paths)) . ') is not in tools/migrations/inventory.json - run `php tools/migrations/inventory.php --write` on purpose';
                continue;
            }
            foreach ($paths as $rel => $sha) {
                if ($sha !== $recorded[$name]) {
                    $problems[] = "CHANGED: migration '$name' at $rel has different content than the inventory (never edit a migration that already ran)";
                }
            }
            if (count($paths) > 1) {
                $allowed = $known[$name] ?? [];
                $extra = array_diff(array_keys($paths), $allowed);
                if ($extra) {
                    $problems[] = "DUPLICATE: migration '$name' exists in several places (" . implode(', ', array_keys($paths)) . ') and not all are a known duplicate';
                }
            }
        }

        return $problems;
    }

    /** Modules/<X>/Database/migrations.inventory.json */
    public static function moduleInventoryPath(string $root, string $module): string
    {
        return rtrim($root, '/\\') . '/Modules/' . $module . '/Database/migrations.inventory.json';
    }

    /** The base inventory file and every module inventory file read as one document. */
    public static function load(string $root): array
    {
        $doc = json_decode((string) @file_get_contents(self::inventoryPath($root)), true) ?: [];
        $doc['migrations'] = $doc['migrations'] ?? [];
        foreach (glob(rtrim($root, '/\\') . '/Modules/*/Database/migrations.inventory.json') ?: [] as $file) {
            $part = json_decode((string) file_get_contents($file), true) ?: [];
            foreach ((array) ($part['migrations'] ?? []) as $name => $sha) {
                $doc['migrations'][$name] = $sha;
            }
        }
        ksort($doc['migrations']);

        return $doc;
    }

    /**
     * Writes the document split by owner and removes the module files that no longer hold a migration.
     *
     * @return array{base:int,modules:array<string,int>}
     */
    public static function write(string $root, array $doc): array
    {
        $root = rtrim(str_replace('\\', '/', $root), '/');
        $scan = self::scan($root);
        $base = [];
        $modules = [];
        foreach ($doc['migrations'] as $name => $sha) {
            $module = null;
            $inBase = false;
            foreach (array_keys($scan[$name] ?? []) as $rel) {
                if (str_starts_with($rel, 'database/migrations/')) {
                    $inBase = true;
                } elseif ($module === null && preg_match('#^Modules/([^/]+)/Database/Migrations/#', $rel, $m)) {
                    $module = $m[1];
                }
            }
            if ($inBase || $module === null) {
                $base[$name] = $sha;
            } else {
                $modules[$module][$name] = $sha;
            }
        }
        $head = ['normalization' => $doc['normalization']];
        file_put_contents(self::inventoryPath($root), self::encode($head + ['known_duplicates' => $doc['known_duplicates']] + ['migrations' => $base]));
        foreach (glob($root . '/Modules/*/Database/migrations.inventory.json') ?: [] as $file) {
            preg_match('#/Modules/([^/]+)/#', $file, $m);
            if (! isset($modules[$m[1]])) {
                unlink($file);
            }
        }
        $counts = [];
        foreach ($modules as $module => $names) {
            ksort($names);
            file_put_contents(self::moduleInventoryPath($root, $module), self::encode($head + ['migrations' => $names]));
            $counts[$module] = count($names);
        }

        return ['base' => count($base), 'modules' => $counts];
    }

    /** @return list<string> slugs of the signed modules whose content no longer matches their signature.json */
    public static function staleSignatures(string $root): array
    {
        require_once $root . '/app/Features/ReleaseSignature.php';
        require_once $root . '/app/Features/FirstPartyCatalogue.php';
        $stale = [];
        foreach (glob($root . '/Modules/*/signature.json') ?: [] as $file) {
            $doc = json_decode((string) file_get_contents($file), true);
            if (is_array($doc) && ($doc['sha256'] ?? null) !== \App\Features\FirstPartyCatalogue::contentHash(dirname($file))) {
                $stale[] = (string) ($doc['slug'] ?? basename(dirname($file)));
            }
        }
        sort($stale);

        return $stale;
    }

    public static function inventoryPath(string $root): string
    {
        return rtrim($root, '/\\') . '/tools/migrations/inventory.json';
    }

    public static function encode(array $inventory): string
    {
        return json_encode($inventory, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . "\n";
    }
}

if (PHP_SAPI === 'cli' && isset($argv[0]) && realpath($argv[0]) === __FILE__) {
    $root = dirname(__DIR__, 2);
    $file = MigrationInventory::inventoryPath($root);
    if (in_array('--write', $argv, true)) {
        $doc = MigrationInventory::build($root);
        $counts = MigrationInventory::write($root, $doc);
        // a module's inventory file is part of its signed content: say which signed modules this write left stale, so they are signed in the same change
        $stale = MigrationInventory::staleSignatures($root);
        fwrite(STDOUT, 'inventory written: ' . count($doc['migrations']) . ' migrations (' . $counts['base'] . ' in the base, ' . array_sum($counts['modules']) . ' in ' . count($counts['modules']) . ' modules), ' . count($doc['known_duplicates']) . " known duplicates\n");
        if ($stale !== []) {
            fwrite(STDERR, 'RESIGN NEEDED: ' . implode(', ', $stale) . " (bump version + CHANGELOG, then php artisan feature:catalogue <slug> --sign)
");
            exit(3);
        }
        exit(0);
    }
    $problems = MigrationInventory::compare($root, MigrationInventory::load($root));
    foreach ($problems as $p) {
        fwrite(STDERR, $p . "\n");
    }
    fwrite(STDOUT, $problems ? count($problems) . " problem(s)\n" : "inventory OK\n");
    exit($problems ? 1 : 0);
}

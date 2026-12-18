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
 * Read-only check of one module (exit 1 on its own problems; the others are printed, not counted): php tools/migrations/inventory.php --module=<X>
 *
 * Storage is split by owner: tools/migrations/inventory.json holds the migrations that sit in database/migrations (the base), and
 * every module that has migrations holds its own in Modules/<X>/Database/migrations.inventory.json. A check reads them all as one
 * list (a migration that moves between the two keeps its name and its hash, so it is still the same entry).
 *
 * Replays: Modules/<X>/Database/Replays/<base migration>.php is run by a wrapper migration of X (BaseMigrationReplay), so editing it is
 * editing a migration that ran. Its hash sits in a `replays` map of X's own inventory file, next to `migrations` (whose hashes stay as
 * they are). This check is opt-in per module: a module whose file has no `replays` key is not checked yet (the check says so; the
 * release signer refuses such a module, so the map comes with its next release), and one
 * module is recorded, replays included, without rewriting any other module's file:  php tools/migrations/inventory.php --write --module=<X>
 * A full --write keeps every module's choice: it refreshes the `replays` map of the modules that have one and adds it to none.
 *
 * Both writes add what was never recorded and refuse, before writing anything, a recorded migration or replay whose bytes changed (it ran:
 * a change is a new migration). An edit meant on purpose is named by its file path:  --accept-edit=<path> (repeatable, e.g.
 * --accept-edit=Modules/X/Database/Replays/<name>.php: a name alone would accept every copy of it); the accepted paths are printed.
 *
 * Comments only: a file whose comments were reworded after it was released keeps its released hash, and its path goes to the `comment_edits` map of
 * the same inventory file (path => sha256 of its code, App\Features\MigrationCode). The check passes while the code is the released one, token by token:
 *   php tools/migrations/inventory.php --comments-only=<path> --was=<a copy of the released file>
 * The copy must have the recorded hash. Any other change of the file is CHANGED, as before.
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

    /** $sha, or the released hash when the file at $rel differs from it in its comments alone (its path is in `comment_edits`) */
    private static function releasedHash(string $root, string $rel, string $sha, mixed $recorded, array $commentEdits): string
    {
        if (! is_string($recorded) || $sha === $recorded || ! isset($commentEdits[$rel])) {
            return $sha;
        }
        self::loadMigrationCode();

        return \App\Features\MigrationCode::isReleased((string) file_get_contents(rtrim($root, '/\\') . '/' . $rel), $recorded, $commentEdits[$rel]) ? $recorded : $sha;
    }

    private static function loadMigrationCode(): void
    {
        class_exists(\App\Features\MigrationCode::class) || require_once dirname(__DIR__, 2) . '/app/Features/MigrationCode.php';
    }

    /**
     * Records that $rel differs from the released file $was in its comments alone. Refused when $was is not the released file, or the code is another.
     */
    public static function recordCommentEdit(string $root, string $rel, string $was): void
    {
        $root = rtrim(str_replace('\\', '/', $root), '/');
        $name = basename($rel, '.php');
        $module = preg_match('#^Modules/([^/]+)/#', $rel, $m) === 1 ? $m[1] : null;
        $file = $module === null ? self::inventoryPath($root) : self::moduleInventoryPath($root, $module);
        $doc = json_decode((string) @file_get_contents($file), true);
        $recorded = is_array($doc) ? ($doc[str_contains($rel, '/Database/Replays/') ? 'replays' : 'migrations'][$name] ?? null) : null;
        if (! is_string($recorded) || ! is_file("$root/$rel")) {
            throw new RuntimeException("$rel is not recorded in its inventory file, or is not there");
        }
        if (! is_file($was) || self::hash($was) !== $recorded) {
            throw new RuntimeException("--was is not the released file of $rel: its hash is not the recorded one");
        }
        self::loadMigrationCode();
        $code = \App\Features\MigrationCode::hash((string) file_get_contents($was));
        if ($code === null || $code !== \App\Features\MigrationCode::hash((string) file_get_contents("$root/$rel"))) {
            throw new RuntimeException("the code of $rel is not the released one: only its comments may change (a change is a new migration)");
        }
        $doc['comment_edits'] = (array) ($doc['comment_edits'] ?? []) + [$rel => $code];
        ksort($doc['comment_edits']);
        file_put_contents($file, self::encode($doc));
    }

    /** Build the inventory document. Refuses two copies of one name whose bytes differ. */
    public static function build(string $root): array
    {
        $was = self::load($root);
        $migrations = [];
        $dups = [];
        foreach (self::scan($root) as $name => $paths) {
            foreach ($paths as $rel => $sha) {
                $paths[$rel] = self::releasedHash($root, $rel, $sha, $was['migrations'][$name] ?? null, $was['comment_edits']);
            }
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
        $commentEdits = $inventory['comment_edits'] ?? [];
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
                if (self::releasedHash($root, $rel, $sha, $recorded[$name], $commentEdits) !== $recorded[$name]) {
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

        $onDisk = self::scanReplays($root);
        foreach ($inventory['replays'] ?? [] as $module => $replays) {
            $file = "Modules/$module/Database/migrations.inventory.json";
            if (! is_array($replays)) {
                $problems[] = "UNREADABLE: the `replays` entry of $file is not a map of replay name => sha256";

                continue;
            }
            foreach ($replays as $name => $sha) {
                if (! isset($onDisk[$module][$name])) {
                    $problems[] = "MISSING: replay '$name' is in the replays of $file but Modules/$module/Database/Replays/$name.php no longer exists";
                }
            }
            foreach ($onDisk[$module] ?? [] as $name => $sha) {
                if (! isset($replays[$name])) {
                    $problems[] = "NEW: replay Modules/$module/Database/Replays/$name.php is not in the replays of $file - run `php tools/migrations/inventory.php --write --module=$module` on purpose";
                } elseif (self::releasedHash($root, "Modules/$module/Database/Replays/$name.php", $sha, $replays[$name], $commentEdits) !== $replays[$name]) {
                    $problems[] = "CHANGED: replay Modules/$module/Database/Replays/$name.php has different content than the replays of $file (a replay runs inside a migration that already ran: never edit it)";
                }
            }
        }

        return $problems;
    }

    /**
     * The problems of compare() that are Modules/<X>'s own: they name a path of X (a duplicate counts for every module it names), or they are a
     * MISSING migration that X's own inventory file records. Everything else (the base's, another module's) is not X's.
     *
     * @param list<string> $problems
     * @return list<string>
     */
    public static function problemsOfModule(string $root, string $module, array $problems): array
    {
        $own = json_decode((string) @file_get_contents(self::moduleInventoryPath($root, $module)), true);
        $recordedHere = is_array($own) && is_array($own['migrations'] ?? null) ? array_keys($own['migrations']) : [];

        return array_values(array_filter($problems, fn (string $p): bool => str_contains($p, "Modules/$module/")
            || (preg_match("/^MISSING: migration '([^']+)'/", $p, $m) === 1 && in_array($m[1], $recordedHere, true))));
    }

    /** @return list<string> modules whose replays are not checked yet: they hold Database/Replays files and their inventory has no `replays` map */
    public static function uncheckedReplays(string $root, array $inventory): array
    {
        return array_values(array_diff(array_keys(self::scanReplays($root)), array_keys($inventory['replays'] ?? [])));
    }

    /** @return array<string, array<string, string>> module => [replay name => sha256] of Modules/<X>/Database/Replays/*.php (BaseMigrationReplay reads that folder flat) */
    public static function scanReplays(string $root): array
    {
        $root = rtrim(str_replace('\\', '/', $root), '/');
        $found = [];
        foreach (glob($root . '/Modules/*/Database/Replays/*.php') ?: [] as $file) {
            $file = str_replace('\\', '/', $file);
            if (is_file($file) && preg_match('#/Modules/([^/]+)/Database/Replays/[^/]+$#', $file, $m)) {
                $found[$m[1]][basename($file, '.php')] = self::hash($file);
            }
        }
        ksort($found);
        foreach ($found as &$replays) {
            ksort($replays);
        }

        return $found;
    }

    /**
     * module => its recorded `replays` map, for the modules whose inventory file has that key (a value that is not a map is kept as it is,
     * so the check can refuse it); a module without the key is absent: its replays are not checked yet
     *
     * @return array<string, mixed>
     */
    public static function loadReplays(string $root): array
    {
        $out = [];
        foreach (glob(rtrim($root, '/\\') . '/Modules/*/Database/migrations.inventory.json') ?: [] as $file) {
            $part = json_decode((string) file_get_contents($file), true);
            if (is_array($part) && array_key_exists('replays', $part) && preg_match('#[/\\\\]Modules[/\\\\]([^/\\\\]+)[/\\\\]Database[/\\\\]#', $file, $m)) {
                $out[$m[1]] = $part['replays'];
            }
        }
        ksort($out);

        return $out;
    }

    /** the module that owns a migration found at $paths (relative path => sha256), or null for the base (in database/migrations, or nowhere) */
    private static function ownerOf(array $paths): ?string
    {
        $module = null;
        foreach (array_keys($paths) as $rel) {
            if (str_starts_with($rel, 'database/migrations/')) {
                return null;
            }
            if ($module === null && preg_match('#^Modules/([^/]+)/Database/Migrations/#', $rel, $m)) {
                $module = $m[1];
            }
        }

        return $module;
    }

    /** the content of one module's inventory file: its migrations, and its replays when $withReplays */
    private static function moduleDocument(string $normalization, array $migrations, ?array $replays, array $commentEdits = []): array
    {
        ksort($migrations);
        $doc = ['normalization' => $normalization, 'migrations' => $migrations];
        if ($replays !== null) {
            ksort($replays);
            $doc['replays'] = $replays === [] ? new \stdClass() : $replays;
        }

        return $commentEdits === [] ? $doc : $doc + ['comment_edits' => $commentEdits];
    }

    /**
     * Records ONE module: its migrations and its replays (the module opts in to the replay check by this), and no other file is written.
     * A module left with neither has its inventory file removed. A recorded file whose bytes changed refuses the write unless its
     * path is in $acceptEdit (refuseEdits).
     *
     * @param  list<string>  $acceptEdit
     * @return array{migrations:int,replays:int,accepted:list<string>}
     */
    public static function writeModule(string $root, array $doc, string $module, array $acceptEdit = []): array
    {
        $root = rtrim(str_replace('\\', '/', $root), '/');
        $scan = self::scan($root);
        $migrations = [];
        foreach ($doc['migrations'] as $name => $sha) {
            if (self::ownerOf($scan[$name] ?? []) === $module) {
                $migrations[$name] = $sha;
            }
        }
        $recorded = self::load($root);
        $replays = self::releasedReplays($root, $recorded)[$module] ?? [];
        $accepted = self::refuseEdits(self::editsOf($recorded, $scan, $migrations, [$module => $replays]), $acceptEdit, "Modules/$module is not written");

        // a module with no replay gets no `replays` key, unless it had one (it stays opted in)
        $keep = $replays !== [] || array_key_exists($module, $recorded['replays']);
        $file = self::moduleInventoryPath($root, $module);
        if ($migrations === [] && $replays === []) {
            if (is_file($file)) {
                unlink($file);
            }
        } else {
            file_put_contents($file, self::encode(self::moduleDocument($doc['normalization'], $migrations, $keep ? $replays : null, self::commentEditsOf($root, $recorded, $module))));
        }

        return ['migrations' => count($migrations), 'replays' => count($replays), 'accepted' => $accepted];
    }

    /** scanReplays(), where a replay that differs in its comments alone has its released hash */
    private static function releasedReplays(string $root, array $recorded): array
    {
        $out = self::scanReplays($root);
        foreach ($out as $module => $replays) {
            foreach ($replays as $name => $sha) {
                $was = $recorded['replays'][$module] ?? null;
                $out[$module][$name] = self::releasedHash($root, "Modules/$module/Database/Replays/$name.php", $sha, is_array($was) ? ($was[$name] ?? null) : null, $recorded['comment_edits']);
            }
        }

        return $out;
    }

    /** the `comment_edits` of one inventory file that still name a file of it ($module null: the base) */
    private static function commentEditsOf(string $root, array $recorded, ?string $module): array
    {
        return array_filter($recorded['comment_edits'], fn (string $rel): bool => str_starts_with($rel, $module === null ? 'database/migrations/' : "Modules/$module/Database/") && is_file("$root/$rel"), ARRAY_FILTER_USE_KEY);
    }

    /**
     * The recorded files whose bytes changed: every migration of $migrations (name => sha256 now) recorded with another hash, and every
     * replay of $replays (module => name => sha256 now) recorded with another hash in that module's `replays` map.
     *
     * One entry per FILE (a path): 32 replay names exist in several modules, so accepting a name would accept every copy.
     *
     * @return list<array{0:string,1:string}> [relative path, what differs]
     */
    private static function editsOf(array $recorded, array $scan, array $migrations, array $replays): array
    {
        $edits = [];
        foreach ($migrations as $name => $sha) {
            if (isset($recorded['migrations'][$name]) && $recorded['migrations'][$name] !== $sha) {
                foreach (array_keys($scan[$name] ?? []) as $rel) {
                    $edits[] = [$rel, "$rel differs from its recorded hash"];
                }
            }
        }
        foreach ($replays as $module => $now) {
            $was = $recorded['replays'][$module] ?? [];
            foreach ($now as $name => $sha) {
                if (is_array($was) && isset($was[$name]) && $was[$name] !== $sha) {
                    $edits[] = ["Modules/$module/Database/Replays/$name.php", "Modules/$module/Database/Replays/$name.php differs from its recorded hash"];
                }
            }
        }

        return $edits;
    }

    /**
     * Only what was never recorded is added: a recorded migration or replay whose bytes changed is an edit of something that ran, and recording
     * its new hash would let the release sign it (games_utd 2.2.0, 12-07). Nothing is written then, unless each such file is named on purpose
     * (--accept-edit=<path>, one per file).
     *
     * @param  list<array{0:string,1:string}>  $edits
     * @param  list<string>  $accept  relative paths
     * @return list<string> the paths accepted
     */
    private static function refuseEdits(array $edits, array $accept, string $what): array
    {
        $refused = [];
        $accepted = [];
        foreach ($edits as [$path, $why]) {
            if (in_array($path, $accept, true)) {
                $accepted[$path] = $path;
            } else {
                $refused[] = $why;
            }
        }
        if ($refused !== []) {
            throw new RuntimeException("$what: a migration that already ran is never edited, a change is a new migration (an edit meant on purpose is named with --accept-edit=<path>, one per file).\n- " . implode("\n- ", $refused));
        }

        return array_values($accepted);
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
        $edits = array_filter((array) ($doc['comment_edits'] ?? []), fn ($rel): bool => str_starts_with((string) $rel, 'database/migrations/'), ARRAY_FILTER_USE_KEY);
        foreach (glob(rtrim($root, '/\\') . '/Modules/*/Database/migrations.inventory.json') ?: [] as $file) {
            $part = json_decode((string) file_get_contents($file), true) ?: [];
            foreach ((array) ($part['migrations'] ?? []) as $name => $sha) {
                $doc['migrations'][$name] = $sha;
            }
            // an inventory file speaks for its own folder only
            $own = 'Modules/' . basename(dirname($file, 2)) . '/Database/';
            $edits += array_filter((array) ($part['comment_edits'] ?? []), fn ($rel): bool => str_starts_with((string) $rel, $own), ARRAY_FILTER_USE_KEY);
        }
        $doc['comment_edits'] = $edits;
        ksort($doc['migrations']);
        $doc['replays'] = self::loadReplays($root);

        return $doc;
    }

    /**
     * Writes the document split by owner and removes the module files that no longer hold a migration. A recorded migration or replay whose
     * bytes changed refuses the whole write, before any file is written, unless its path is in $acceptEdit.
     *
     * @param  list<string>  $acceptEdit
     * @return array{base:int,modules:array<string,int>,accepted:list<string>}
     */
    public static function write(string $root, array $doc, array $acceptEdit = []): array
    {
        $root = rtrim(str_replace('\\', '/', $root), '/');
        $scan = self::scan($root);
        $base = [];
        $modules = [];
        foreach ($doc['migrations'] as $name => $sha) {
            $module = self::ownerOf($scan[$name] ?? []);
            if ($module === null) {
                $base[$name] = $sha;
            } else {
                $modules[$module][$name] = $sha;
            }
        }
        // the modules that opted in to the replay check keep it, with the replays on disk now; no other module gets the key
        $optedIn = self::loadReplays($root);
        $recorded = self::load($root);
        $replays = self::releasedReplays($root, $recorded);
        foreach (array_keys($optedIn) as $module) {
            if (($replays[$module] ?? []) !== []) {
                $modules[$module] ??= [];
            }
        }
        $accepted = self::refuseEdits(self::editsOf($recorded, $scan, $doc['migrations'], array_intersect_key($replays, $optedIn)), $acceptEdit, 'The inventory is not written');
        $head = ['normalization' => $doc['normalization']];
        file_put_contents(self::inventoryPath($root), self::encode($head + ['known_duplicates' => $doc['known_duplicates']] + ['migrations' => $base] + array_filter(['comment_edits' => self::commentEditsOf($root, $recorded, null)])));
        foreach (glob($root . '/Modules/*/Database/migrations.inventory.json') ?: [] as $file) {
            preg_match('#/Modules/([^/]+)/#', $file, $m);
            if (! isset($modules[$m[1]])) {
                unlink($file);
            }
        }
        $counts = [];
        foreach ($modules as $module => $names) {
            $content = self::moduleDocument($doc['normalization'], $names, array_key_exists($module, $optedIn) ? $replays[$module] ?? [] : null, self::commentEditsOf($root, $recorded, $module));
            file_put_contents(self::moduleInventoryPath($root, $module), self::encode($content));
            $counts[$module] = count($names);
        }

        return ['base' => count($base), 'modules' => $counts, 'accepted' => $accepted];
    }

    /** @return list<string> slugs of the signed modules (or of $module alone) whose content no longer matches their signature.json */
    public static function staleSignatures(string $root, ?string $module = null): array
    {
        require_once $root . '/app/Features/ReleaseSignature.php';
        require_once $root . '/app/Features/FirstPartyCatalogue.php';
        $stale = [];
        foreach (glob($root . '/Modules/' . ($module ?? '*') . '/signature.json') ?: [] as $file) {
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
    $only = null;
    $acceptEdit = [];
    $options = getopt('', ['comments-only:', 'was:']);
    if (isset($options['comments-only']) || isset($options['was'])) {
        $path = str_replace('\\', '/', (string) (is_string($options['comments-only'] ?? null) ? $options['comments-only'] : ''));
        if (preg_match('#^(database/migrations|Modules/[A-Za-z0-9_]+/Database/(Migrations|Replays))/([A-Za-z0-9_]+/)*\d{4}_\d{2}_\d{2}_\d{6}_\w+\.php\z#', $path) !== 1 || ! is_string($options['was'] ?? null)) {
            fwrite(STDERR, "use --comments-only=<one migration or replay file> --was=<a copy of the released file>\n");
            exit(2);
        }
        try {
            MigrationInventory::recordCommentEdit($root, $path, $options['was']);
        } catch (RuntimeException $e) {
            fwrite(STDERR, $e->getMessage() . "\n");
            exit(1);
        }
        fwrite(STDOUT, "comments only: $path has the released code; its released hash stays\n");
        exit(0);
    }
    foreach ($argv as $arg) {
        if (str_starts_with($arg, '--accept-edit=')) {
            $path = str_replace('\\', '/', substr($arg, strlen('--accept-edit=')));
            if (preg_match('#^(database/migrations|Modules/[A-Za-z0-9_]+/Database/(Migrations|Replays))/([A-Za-z0-9_]+/)*\d{4}_\d{2}_\d{2}_\d{6}_\w+\.php\z#', $path) !== 1) {
                fwrite(STDERR, "--accept-edit=$path is not the path of a migration or replay file (e.g. Modules/X/Database/Replays/<name>.php): name each edited file on purpose, one by one\n");
                exit(2);
            }
            $acceptEdit[] = $path;
        }
        if (str_starts_with($arg, '--module=')) {
            $only = substr($arg, strlen('--module='));
            if (preg_match('/^[A-Za-z0-9_]+$/', $only) !== 1 || ! is_dir("$root/Modules/$only")) {
                fwrite(STDERR, "--module=$only is not a folder of Modules/\n");
                exit(2);
            }
        }
    }
    if ($only !== null && in_array('--write', $argv, true)) {
        try {
            $counts = MigrationInventory::writeModule($root, MigrationInventory::build($root), $only, $acceptEdit);
        } catch (RuntimeException $e) {
            fwrite(STDERR, $e->getMessage() . "\n");
            exit(1);
        }
        foreach ($counts['accepted'] as $path) {
            fwrite(STDOUT, "accepted edit (its new hash recorded on purpose): $path\n");
        }
        $stale = MigrationInventory::staleSignatures($root, $only);
        fwrite(STDOUT, "inventory of Modules/$only written: {$counts['migrations']} migrations, {$counts['replays']} replays (no other file written)\n");
        if ($stale !== []) {
            fwrite(STDERR, 'RESIGN NEEDED: ' . implode(', ', $stale) . " (bump version + CHANGELOG, then php artisan feature:catalogue <slug> --sign)\n");
            exit(3);
        }
        exit(0);
    }
    if ($only !== null) {
        // the check of one module (the feature run, ci-feature.sh): every inventory file is read as always, but only the module's own
        // problems fail; the others (a required feature's, the base's) are printed as findings, so a feature is not red for another one
        $inventory = MigrationInventory::load($root);
        $problems = MigrationInventory::compare($root, $inventory);
        $own = MigrationInventory::problemsOfModule($root, $only, $problems);
        foreach ($own as $p) {
            fwrite(STDERR, $p . "\n");
        }
        foreach (array_diff($problems, $own) as $p) {
            fwrite(STDOUT, "DEPENDENCY FINDING (not Modules/$only): $p\n");
        }
        if (in_array($only, MigrationInventory::uncheckedReplays($root, $inventory), true)) {
            fwrite(STDOUT, "replays of Modules/$only not checked yet (no `replays` map in its inventory): the release signer refuses this; record them with `php tools/migrations/inventory.php --write --module=$only`\n");
        }
        fwrite(STDOUT, $own ? count($own) . " problem(s) of Modules/$only\n" : "inventory of Modules/$only OK\n");
        exit($own ? 1 : 0);
    }
    if (in_array('--write', $argv, true)) {
        $doc = MigrationInventory::build($root);
        try {
            $counts = MigrationInventory::write($root, $doc, $acceptEdit);
        } catch (RuntimeException $e) {
            fwrite(STDERR, $e->getMessage() . "\n");
            exit(1);
        }
        foreach ($counts['accepted'] as $path) {
            fwrite(STDOUT, "accepted edit (its new hash recorded on purpose): $path\n");
        }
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
    $inventory = MigrationInventory::load($root);
    $problems = MigrationInventory::compare($root, $inventory);
    foreach ($problems as $p) {
        fwrite(STDERR, $p . "\n");
    }
    $unchecked = MigrationInventory::uncheckedReplays($root, $inventory);
    if ($unchecked !== []) {
        // not a problem yet: each module records its replays with its next release (--write --module=<X>)
        fwrite(STDOUT, 'replays not checked yet (no `replays` map in the inventory): ' . count($unchecked) . ' module(s): ' . implode(', ', $unchecked) . "\n");
    }
    fwrite(STDOUT, $problems ? count($problems) . " problem(s)\n" : "inventory OK\n");
    exit($problems ? 1 : 0);
}

<?php

declare(strict_types=1);

namespace App\Features;

use Symfony\Component\Process\Process;

/**
 * Moves the migrations of one feature from database/migrations into Modules/<X>/Database/Migrations.
 *
 * The migrations table is keyed by the migration NAME, so a move that keeps the name and the bytes leaves every
 * database's "Ran" row valid. Everything that could break that is refused BEFORE the first file moves:
 *  - the name is missing, or is already in the destination, or in any other module (the same name in two places);
 *  - the file is not a plain file we can read;
 *  - tools/migrations/inventory.json exists and the file's hash (CRLF-normalised) is not the recorded one.
 * A name that already sits, with the same content, in THIS module's folder is a duplicate: the database/ copy is removed
 * instead of moved (the migrations row is keyed by name, so it stays valid).
 * After each move the bytes are compared with the bytes before; one mismatch puts every moved file back.
 */
final class MigrationMover
{
    private readonly string $basePath;

    public function __construct(string $basePath)
    {
        // base_path() uses backslashes on Windows; every path below is built and compared with forward slashes
        $this->basePath = rtrim(str_replace('\\', '/', $basePath), '/');
    }

    /**
     * @param string[] $names  migration names, with or without .php
     * @param string[] $tables every migration in database/migrations that creates or alters one of these tables
     * @return array{module:?string,moves:array<string,array{from:string,to:string,sha256:string,duplicate:bool}>,errors:string[]}
     */
    public function plan(string $feature, array $names, array $tables): array
    {
        $errors = [];
        $moves = [];

        $module = $this->resolveModule($feature);
        if ($module === null) {
            return ['module' => null, 'moves' => [], 'errors' => ["No module folder or feature.json slug matches '{$feature}' under Modules/ (create the module folder first)."]];
        }

        $names = array_map(fn (string $n) => preg_replace('/\.php$/', '', trim($n)), $names);
        foreach ($this->namesForTables($tables) as $n) {
            $names[] = $n;
        }
        $names = array_values(array_unique(array_filter($names, fn ($n) => $n !== '')));
        sort($names, SORT_STRING);

        if ($names === []) {
            $errors[] = 'Nothing selected: pass --migration=<name> (repeatable) and/or --table=<table> (repeatable).';
        }

        $inventory = $this->inventory();
        $destDir = $this->basePath . '/Modules/' . $module . '/Database/Migrations';

        foreach ($names as $name) {
            if (! preg_match('/^[0-9A-Za-z_]+$/', $name)) {
                $errors[] = "'{$name}' is not a migration name.";

                continue;
            }
            $from = $this->basePath . '/database/migrations/' . $name . '.php';
            $to = $destDir . '/' . $name . '.php';

            if (! is_file($from)) {
                $errors[] = "{$name}: not found in database/migrations.";

                continue;
            }
            if (is_link($from)) {
                $errors[] = "{$name}: is a symlink, refusing.";

                continue;
            }
            $elsewhere = $this->otherLocations($name, $from);
            $dup = false;
            if ($elsewhere === ['Modules/' . $module . '/Database/Migrations/' . $name . '.php'] && is_file($to) && $this->sameContent($from, $to)) {
                // the module already holds this very file: the database/ copy is a duplicate, not something to move
                $dup = true;
                $elsewhere = [];
            }
            if ($elsewhere !== []) {
                $errors[] = "{$name}: the same name also exists in " . implode(', ', $elsewhere) . ' (two files with one name).';

                continue;
            }
            $bytes = (string) file_get_contents($from);
            if ($inventory !== null) {
                $norm = hash('sha256', str_replace("\r\n", "\n", $bytes));
                if (! isset($inventory[$name])) {
                    $errors[] = "{$name}: not in tools/migrations/inventory.json (a migration the inventory does not know).";

                    continue;
                }
                if (! hash_equals(strtolower((string) $inventory[$name]), $norm)) {
                    $errors[] = "{$name}: content differs from tools/migrations/inventory.json (the file changed since the inventory).";

                    continue;
                }
            }
            $moves[$name] = ['from' => $from, 'to' => $to, 'sha256' => hash('sha256', $bytes), 'duplicate' => $dup];
        }

        return ['module' => $module, 'moves' => $errors === [] ? $moves : [], 'errors' => $errors];
    }

    /**
     * @param array{module:?string,moves:array<string,array{from:string,to:string,sha256:string,duplicate?:bool}>,errors:string[]} $plan
     * @return string[] the names moved
     */
    public function apply(array $plan): array
    {
        if ($plan['errors'] !== [] || $plan['module'] === null) {
            throw new FeatureInstallRefused("Refusing to move:\n- " . implode("\n- ", $plan['errors']));
        }
        $done = [];
        try {
            foreach ($plan['moves'] as $name => $m) {
                // re-check at the last moment: the plan may be minutes old
                if (! is_file($m['from']) || hash_file('sha256', $m['from']) !== $m['sha256']) {
                    throw new FeatureInstallRefused("{$name}: the source changed after the plan was made.");
                }
                if (($m['duplicate'] ?? false) === true) {
                    if (! is_file($m['to']) || ! $this->sameContent($m['from'], $m['to'])) {
                        throw new FeatureInstallRefused("{$name}: the module copy changed after the plan was made.");
                    }
                    $this->remove($m['from']);
                    $done[$name] = $m;

                    continue;
                }
                if (file_exists($m['to'])) {
                    throw new FeatureInstallRefused("{$name}: the destination appeared after the plan was made.");
                }
                if (! is_dir(dirname($m['to'])) && ! mkdir(dirname($m['to']), 0777, true) && ! is_dir(dirname($m['to']))) {
                    throw new FeatureInstallRefused('Cannot create ' . dirname($m['to']));
                }
                $this->move($m['from'], $m['to']);
                $done[$name] = $m;
            }
        } catch (\Throwable $e) {
            foreach (array_reverse($done, true) as $m) {
                if (($m['duplicate'] ?? false) === true) {
                    if (is_file($m['to']) && ! file_exists($m['from'])) {
                        copy($m['to'], $m['from']);
                        $this->stage($m['from']);
                    }
                } elseif (is_file($m['to']) && ! file_exists($m['from'])) {
                    $this->move($m['to'], $m['from']);
                }
            }
            throw $e;
        }

        return array_keys($done);
    }

    /** the Modules/ folder name for a folder name (any case) or a feature.json slug */
    private function resolveModule(string $feature): ?string
    {
        $dirs = glob($this->basePath . '/Modules/*', GLOB_ONLYDIR) ?: [];
        foreach ($dirs as $d) {
            if (strcasecmp(basename($d), $feature) === 0) {
                return basename($d);
            }
        }
        foreach ($dirs as $d) {
            $f = $d . '/feature.json';
            if (is_file($f) && (json_decode((string) file_get_contents($f), true)['slug'] ?? null) === $feature) {
                return basename($d);
            }
        }

        return null;
    }

    /**
     * @param string[] $tables
     * @return string[]
     */
    private function namesForTables(array $tables): array
    {
        $out = [];
        $tables = array_map('strtolower', array_filter($tables, fn ($t) => $t !== ''));
        if ($tables === []) {
            return [];
        }
        foreach (glob($this->basePath . '/database/migrations/*.php') ?: [] as $f) {
            $src = MigrationScanner::upSource((string) file_get_contents($f));
            if (preg_match_all('/Schema::(?:connection\([^)]*\)->)?(?:create|table|dropIfExists|drop)\(\s*([\'"])([\w]+)\1/', $src, $mm)
                && array_intersect($tables, array_map('strtolower', $mm[2])) !== []) {
                $out[] = basename($f, '.php');
            }
        }

        return $out;
    }

    /** @return string[] places (relative) where a file with this name already exists, other than $from */
    private function otherLocations(string $name, string $from): array
    {
        $found = [];
        foreach (glob($this->basePath . '/Modules/*/Database/Migrations/' . $name . '.php') ?: [] as $f) {
            $found[] = str_replace($this->basePath . '/', '', str_replace('\\', '/', $f));
        }
        foreach (glob($this->basePath . '/database/migrations/' . $name . '.php') ?: [] as $f) {
            if (realpath($f) !== realpath($from)) {
                $found[] = 'database/migrations';
            }
        }

        return $found;
    }

    /** @return array<string,string>|null name => sha256, null when there is no inventory yet */
    private function inventory(): ?array
    {
        $f = $this->basePath . '/tools/migrations/inventory.json';
        if (! is_file($f)) {
            return null;
        }
        $j = json_decode((string) file_get_contents($f), true);
        if (! is_array($j)) {
            throw new FeatureInstallRefused('tools/migrations/inventory.json is not valid JSON: refusing to move anything.');
        }
        $j = is_array($j['migrations'] ?? null) ? $j['migrations'] : $j;
        $out = [];
        foreach ($j as $k => $v) {
            $h = is_array($v) ? ($v['sha256'] ?? null) : $v;
            if (is_string($h)) {
                $out[preg_replace('/\.php$/', '', basename((string) $k))] = $h;
            }
        }

        return $out;
    }

    private function sameContent(string $a, string $b): bool
    {
        $n = fn (string $f) => hash('sha256', str_replace("\r\n", "\n", (string) file_get_contents($f)));

        return $n($a) === $n($b);
    }

    private function remove(string $file): void
    {
        if (file_exists($this->basePath . '/.git') && $this->tracked($file)) {
            $p = new Process(['git', 'rm', '-q', '-f', '--', $file], $this->basePath);
            $p->run();
            if (! $p->isSuccessful()) {
                throw new FeatureInstallRefused('git rm failed: ' . trim($p->getErrorOutput()));
            }

            return;
        }
        if (! unlink($file)) {
            throw new FeatureInstallRefused("Cannot remove {$file}");
        }
    }

    private function stage(string $file): void
    {
        if (file_exists($this->basePath . '/.git')) {
            (new Process(['git', 'add', '--', $file], $this->basePath))->run();
        }
    }

    private function move(string $from, string $to): void
    {
        if (file_exists($this->basePath . '/.git') && $this->tracked($from)) {
            $p = new Process(['git', 'mv', '--', $from, $to], $this->basePath);
            $p->run();
            if (! $p->isSuccessful()) {
                throw new FeatureInstallRefused('git mv failed: ' . trim($p->getErrorOutput()));
            }

            return;
        }
        if (! rename($from, $to)) {
            throw new FeatureInstallRefused("Cannot move {$from}");
        }
    }

    private function tracked(string $file): bool
    {
        $p = new Process(['git', 'ls-files', '--error-unmatch', '--', $file], $this->basePath);
        $p->run();

        return $p->isSuccessful();
    }
}

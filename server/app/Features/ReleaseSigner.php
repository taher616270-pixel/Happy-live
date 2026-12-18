<?php

declare(strict_types=1);

namespace App\Features;

/**
 * Signs a module as the released build of its version (feature:catalogue <slug> --sign). Everything that must be true of a release
 * is checked here, so the command and the tests share one rule:
 *  - the manifest passes the validator and carries a major.minor.patch version;
 *  - the module's CHANGELOG.md is valid and has the dated block of exactly that version;
 *  - a version that was already released is never signed with other content or another changelog block (the ledger refuses);
 *  - every migration the module ships is recorded, with the hash of its bytes, in its Database/migrations.inventory.json (and every
 *    Database/Replays file too, in its `replays` map, which a module with replays must have);
 *  - the app side is clean: the Flutter repo's ui_kit guard runs live on the app checkout given (AppKitGuard), and the commit it
 *    checked is returned so the signing names it. No app checkout, no signature.
 */
final class ReleaseSigner
{
    /**
     * @return array{catalogue:FirstPartyCatalogue,dir:string,version:string,hash:string,app_commit:string,app_repo:string} the catalogue with the release written into it (the command writes the entry into the module's signature.json)
     *
     * @throws \RuntimeException with the reason, in words the person signing can act on
     */
    public static function sign(FirstPartyCatalogue $catalogue, string $modules, string $slug, ?string $appRepo = null, ?callable $appRunner = null, ?string $publicKey = null, ?callable $isTracked = null): array
    {
        $dir = self::moduleFolderOf($modules, $slug);
        if ($dir === null) {
            throw new ReleaseRefused("No Modules/*/feature.json with slug '{$slug}'.");
        }
        $path = "{$modules}/{$dir}";
        self::refuseOverTamperedLedger($catalogue, $path, $slug, $dir, $publicKey ?? ReleaseSignature::publicKey(), $isTracked ?? self::gitTracks(...));
        $m = json_decode((string) file_get_contents("{$path}/feature.json"), true);

        // everything except the name rule itself must already pass
        $violations = (new FeatureValidator($path, FirstPartyCatalogue::none()))->validate(is_array($m) ? $m : []);
        if ($violations !== []) {
            throw new ReleaseRefused(implode("\n", array_map(fn (array $x) => "[{$x['code']}] {$x['path']}: {$x['message']}", $violations)));
        }

        if ($appRepo === null || trim($appRepo) === '') {
            throw new ReleaseRefused("{$slug} cannot be signed without the app side checked: give --app-repo=<path of the app repository> (or APP_REPO_PATH).");
        }
        $app = AppKitGuard::check($appRepo, $slug, $appRunner);

        $version = is_array($m) ? ($m['version'] ?? null) : null;
        if (! is_string($version) || preg_match(Changelog::SEMVER, $version) !== 1) {
            throw new ReleaseRefused("feature.json of {$dir} needs a version like 1.0.0 (major.minor.patch).");
        }
        if (in_array($version, self::handoverVersions(dirname($modules))[$dir] ?? [], true)) {
            throw new ReleaseRefused("{$slug} {$version} is a handover version (tests/baselines/handover-versions.json): it was released outside this repository with other content, so a market release with this number would never reach those servers. Raise the version above it.");
        }
        self::refuseUnrecordedMigrations($path, $dir, $slug, $version);

        $file = "{$path}/CHANGELOG.md";
        if (! is_file($file)) {
            throw new ReleaseRefused("{$slug} {$version} cannot be signed: Modules/{$dir}/CHANGELOG.md does not exist.");
        }
        $markdown = (string) file_get_contents($file);
        $problems = Changelog::problems($markdown, allowUnreleased: false);   // never: an Unreleased block has no version and no date to sign
        if ($problems !== []) {
            throw new ReleaseRefused("{$slug} {$version} cannot be signed: CHANGELOG.md: {$problems[0]}.");
        }
        $block = Changelog::release($markdown, $version);
        if ($block === null) {
            throw new ReleaseRefused("{$slug} {$version} cannot be signed: CHANGELOG.md has no '## [{$version}] - YYYY-MM-DD' block.");
        }

        // the blocks of the versions already signed: as they were signed, or a change the module declares
        $entry = $catalogue->entry($slug);
        try {
            $old = ChangelogAmendments::check($entry['changelog'] ?? [], $markdown, ChangelogAmendments::read($path), $version);
        } catch (\RuntimeException $e) {
            throw new ReleaseRefused("{$slug} {$version} cannot be signed: Modules/{$dir}/{$e->getMessage()}.");
        }
        if ($old['problems'] !== []) {
            throw new ReleaseRefused("{$slug} {$version} cannot be signed: released CHANGELOG blocks changed and are not declared: " . implode('; ', $old['problems'])
                . '. Put the old text back, or declare the change and review it: ' . ChangelogAmendments::command($dir));
        }

        try {
            $hash = FirstPartyCatalogue::contentHash($path);
        } catch (\RuntimeException) {
            throw new ReleaseRefused("module folder {$dir} cannot be hashed (missing, unreadable, or it contains a symlink).");
        }

        return [
            'catalogue' => ($entry === null ? $catalogue : $catalogue->withChangelog($slug, $old['ledger']))->with($slug, $dir, $hash, $version, Changelog::blockHash($block)),
            'dir' => $dir,
            'version' => $version,
            'hash' => $hash,
            'app_commit' => $app['commit'],
            'app_repo' => $app['repo'],
        ];
    }

    /**
     * What a DEV build of $slug rests on (the dev channel: the team's playground, never a release): the same checks as a release except the ones
     * that make a number final. The CHANGELOG may open with [Unreleased], there is no release ledger and no catalogue to append to, and the
     * build counter is the only thing that moves. A module without a CHANGELOG, an invalid manifest or an app side that is not clean is refused
     * exactly as for a release. The caller signs it (ReleaseSignature::signDev) with the DEV key and writes signature.dev.json.
     *
     * @return array{dir:string,base_version:string,hash:string,build:int,app_commit:string,app_repo:string}
     *
     * @throws ReleaseRefused
     */
    public static function signDev(string $modules, string $slug, ?string $appRepo = null, ?callable $appRunner = null, ?string $devPublicKey = null): array
    {
        $dir = self::moduleFolderOf($modules, $slug);
        if ($dir === null) {
            throw new ReleaseRefused("No Modules/*/feature.json with slug '{$slug}'.");
        }
        $path = "{$modules}/{$dir}";
        $m = json_decode((string) file_get_contents("{$path}/feature.json"), true);
        $violations = (new FeatureValidator($path, FirstPartyCatalogue::none()))->validate(is_array($m) ? $m : []);
        if ($violations !== []) {
            throw new ReleaseRefused(implode("\n", array_map(fn (array $x) => "[{$x['code']}] {$x['path']}: {$x['message']}", $violations)));
        }
        if ($appRepo === null || trim($appRepo) === '') {
            throw new ReleaseRefused("{$slug} cannot be dev-signed without the app side checked: give --app-repo=<path of the app repository> (or APP_REPO_PATH).");
        }
        $app = AppKitGuard::check($appRepo, $slug, $appRunner);

        $version = is_array($m) ? ($m['version'] ?? null) : null;
        if (! is_string($version) || preg_match(Changelog::SEMVER, $version) !== 1) {
            throw new ReleaseRefused("feature.json of {$dir} needs a version like 1.0.0 (major.minor.patch): the version the dev build grows from.");
        }
        $file = "{$path}/CHANGELOG.md";
        if (! is_file($file)) {
            throw new ReleaseRefused("{$slug} cannot be dev-signed: Modules/{$dir}/CHANGELOG.md does not exist.");
        }
        $problems = Changelog::problems((string) file_get_contents($file), allowUnreleased: true);
        if ($problems !== []) {
            throw new ReleaseRefused("{$slug} cannot be dev-signed: CHANGELOG.md: {$problems[0]}.");
        }
        try {
            $hash = FirstPartyCatalogue::contentHash($path);
        } catch (\RuntimeException) {
            throw new ReleaseRefused("module folder {$dir} cannot be hashed (missing, unreadable, or it contains a symlink).");
        }

        // the counter moves with the content only: the same content signed again keeps its build (no churn in git), a changed one is the next
        $build = 1;
        $devFile = "{$path}/" . ReleaseSignature::DEV_FILE;
        $devKey = $devPublicKey ?? ReleaseSignature::devPublicKey();
        $last = is_file($devFile) ? json_decode((string) file_get_contents($devFile), true, 16) : null;
        if (is_array($last) && ReleaseSignature::devProblem($last, $devKey, $dir) === null) {
            $build = ($last['sha256'] === $hash && $last['base_version'] === $version && $last['slug'] === $slug) ? (int) $last['build'] : (int) $last['build'] + 1;
        }

        return ['dir' => $dir, 'base_version' => $version, 'hash' => $hash, 'build' => $build, 'app_commit' => $app['commit'], 'app_repo' => $app['repo']];
    }

    /**
     * What a LOCAL build of $slug rests on (the server owner's own change to a module we released; ReleaseSignature::signLocal signs it with the
     * owner's key into signature.local.json). Only a fork of a version we released in this very folder: the folder carries our signature.json
     * and it verifies, and feature.json still names a version of its release ledger (the version stays ours, so a market update compares as it
     * should). The manifest must pass the validator. No CHANGELOG or app guard: those are our release discipline, not the owner's.
     *
     * @return array{dir:string,base_version:string,hash:string,build:int}
     *
     * @throws ReleaseRefused
     */
    public static function signLocal(FirstPartyCatalogue $catalogue, string $modules, string $slug, ?string $localPublicKey): array
    {
        $dir = self::moduleFolderOf($modules, $slug);
        if ($dir === null) {
            throw new ReleaseRefused("No Modules/*/feature.json with slug '{$slug}'.");
        }
        $path = "{$modules}/{$dir}";
        $e = $catalogue->entry($slug);
        if ($e === null || $e['sha256'] === null || $e['module'] !== $dir || $e['releases'] === []) {
            throw new ReleaseRefused("{$slug} cannot be signed locally: Modules/{$dir} does not carry a release of ours that verifies (signature.json). A local signature only stands for a change to a module we released; a feature of your own needs no signature, under a name of your own.");
        }
        $m = json_decode((string) file_get_contents("{$path}/feature.json"), true);
        $violations = (new FeatureValidator($path, FirstPartyCatalogue::none()))->validate(is_array($m) ? $m : []);
        if ($violations !== []) {
            throw new ReleaseRefused(implode("\n", array_map(fn (array $x) => "[{$x['code']}] {$x['path']}: {$x['message']}", $violations)));
        }
        $version = is_array($m) ? ($m['version'] ?? null) : null;
        if (! is_string($version) || ! isset($e['releases'][$version])) {
            throw new ReleaseRefused("{$slug} cannot be signed locally: feature.json says version " . (is_string($version) ? $version : '?') . ', which we never released (released: ' . implode(', ', array_keys($e['releases'])) . '). Keep the version of the release you changed; the next market update brings its own.');
        }
        try {
            $hash = FirstPartyCatalogue::contentHash($path);
        } catch (\RuntimeException) {
            throw new ReleaseRefused("module folder {$dir} cannot be hashed (missing, unreadable, or it contains a symlink).");
        }
        if (hash_equals($e['sha256'], $hash)) {
            throw new ReleaseRefused("{$slug}: Modules/{$dir} is exactly our release {$version}; there is nothing to sign locally.");
        }
        $build = 1;
        $file = "{$path}/" . ReleaseSignature::LOCAL_FILE;
        $last = is_file($file) ? json_decode((string) file_get_contents($file), true, 16) : null;
        if (is_array($last) && ReleaseSignature::localProblem($last, $localPublicKey, $dir) === null) {
            $build = ($last['sha256'] === $hash && $last['base_version'] === $version && $last['slug'] === $slug) ? (int) $last['build'] : (int) $last['build'] + 1;
        }

        return ['dir' => $dir, 'base_version' => $version, 'hash' => $hash, 'build' => $build];
    }

    /**
     * A signature.json that is committed and does not verify is a ledger somebody edited or a signature of another key. The catalogue
     * leaves such a file out, so signing over it would start a fresh append-only ledger and the released versions it listed would vanish
     * without a trace. Refuse: put the committed file back (git checkout) or take the decision to drop it by deleting it on purpose.
     *
     * @param callable(string):bool $isTracked whether git tracks the file (a file git has never seen is not a ledger worth keeping)
     */
    private static function refuseOverTamperedLedger(FirstPartyCatalogue $catalogue, string $path, string $slug, string $dir, string $publicKey, callable $isTracked): void
    {
        $file = "{$path}/" . ReleaseSignature::FILE;
        if (! is_file($file) || ($catalogue->entry($slug) !== null && $catalogue->entry($slug)['module'] === $dir)) {
            return;
        }
        $why = ReleaseSignature::problem(json_decode((string) file_get_contents($file), true, 16), $publicKey, $dir);
        if ($why !== null && $isTracked($file)) {
            throw new ReleaseRefused("Modules/{$dir}/" . ReleaseSignature::FILE . " is committed in git and does not verify ({$why}): signing over it would erase the release ledger it holds. Restore it with git checkout, or delete the file on purpose if the history is to be dropped.");
        }
    }

    /**
     * A migration that ran on a server is never edited, and one that is not recorded can be edited unseen: every migration the release ships
     * must sit in the module's Database/migrations.inventory.json with the sha256 of its bytes after CRLF -> LF (the rule of
     * tools/migrations/inventory.php, which writes that file). The inventory check itself is a base test a module branch does not run, so the
     * release is where it holds. Every file that is missing from the inventory or differs from it is named.
     */
    private static function refuseUnrecordedMigrations(string $path, string $dir, string $slug, string $version): void
    {
        $base = rtrim(str_replace('\\', '/', $path), '/');
        $files = [];
        if (is_dir("{$base}/Database/Migrations")) {
            foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator("{$base}/Database/Migrations", \FilesystemIterator::SKIP_DOTS)) as $file) {
                if ($file->isFile() && strtolower($file->getExtension()) === 'php') {
                    $files[] = substr(str_replace('\\', '/', $file->getPathname()), strlen($base) + 1);
                }
            }
        }
        // BaseMigrationReplay reads Database/Replays flat: a replay runs inside a wrapper migration, so it is checked like one
        $replays = array_values(array_filter(array_map(fn (string $f) => substr(str_replace('\\', '/', $f), strlen($base) + 1), glob("{$base}/Database/Replays/*.php") ?: []), fn (string $rel) => is_file("{$base}/{$rel}")));
        $inventoryFile = "{$base}/Database/migrations.inventory.json";
        if ($files === [] && $replays === []) {
            return;
        }
        sort($files);
        sort($replays);

        $inventory = "Modules/{$dir}/Database/migrations.inventory.json";
        $doc = json_decode((string) @file_get_contents($inventoryFile), true);
        if (! is_array($doc) || ! is_array($doc['migrations'] ?? null)) {
            throw new ReleaseRefused("{$slug} {$version} cannot be signed: the module has migrations or replays and {$inventory} is missing or unreadable. Record them with `php tools/migrations/inventory.php --write --module={$dir}`.");
        }

        $doc['comment_edits'] = is_array($doc['comment_edits'] ?? null) ? $doc['comment_edits'] : [];   // files whose comments alone changed (MigrationCode)
        $problems = [];
        $unrecorded = false;   // only a file the inventory never saw is fixed by recording it; an edited one needs a new migration
        $edited = '(a migration that already ran is never edited: a change is a new migration)';
        foreach ($files as $rel) {
            $recorded = $doc['migrations'][basename($rel, '.php')] ?? null;
            if (! is_string($recorded)) {
                $problems[] = "Modules/{$dir}/{$rel} is not recorded in {$inventory}";
                $unrecorded = true;
            } elseif (! MigrationCode::isReleased((string) file_get_contents("{$base}/{$rel}"), $recorded, $doc['comment_edits']["Modules/{$dir}/{$rel}"] ?? null)) {
                $problems[] = "Modules/{$dir}/{$rel} differs from the hash recorded in {$inventory} {$edited}";
            }
        }
        // a release requires the `replays` map of a module that holds replays (the base check is opt-in, the signer is not: deleting the key
        // must not switch the check off)
        if ($replays !== [] && ! array_key_exists('replays', $doc)) {
            $problems[] = "Modules/{$dir}/Database/Replays holds " . count($replays) . " replay(s) and {$inventory} has no `replays` map";
            $unrecorded = true;
        } elseif (array_key_exists('replays', $doc)) {
            if (! is_array($doc['replays'])) {
                $problems[] = "the `replays` entry of {$inventory} is not a map of replay name => sha256";
                $unrecorded = true;
            } else {
                foreach ($replays as $rel) {
                    $recorded = $doc['replays'][basename($rel, '.php')] ?? null;
                    if (! is_string($recorded)) {
                        $problems[] = "Modules/{$dir}/{$rel} is not recorded in the replays of {$inventory}";
                        $unrecorded = true;
                    } elseif (! MigrationCode::isReleased((string) file_get_contents("{$base}/{$rel}"), $recorded, $doc['comment_edits']["Modules/{$dir}/{$rel}"] ?? null)) {
                        $problems[] = "Modules/{$dir}/{$rel} differs from the hash recorded in the replays of {$inventory} {$edited}";
                    }
                }
            }
        }
        if ($problems !== []) {
            throw new ReleaseRefused("{$slug} {$version} cannot be signed:\n- " . implode("\n- ", $problems) . ($unrecorded ? "\nRecord what is missing with `php tools/migrations/inventory.php --write --module={$dir}` (this module alone)." : ''));
        }
    }

    private static function gitTracks(string $file): bool
    {
        $p = @proc_open(['git', '-C', dirname($file), 'ls-files', '--error-unmatch', '--', basename($file)], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
        if (! is_resource($p)) {
            return false;
        }
        stream_get_contents($pipes[1]);
        stream_get_contents($pipes[2]);

        return proc_close($p) === 0;
    }

    /** test seam: the reserved handover versions read instead of <repo>/tests/baselines/handover-versions.json */
    public static ?string $handoverFile = null;

    /**
     * module folder => versions released outside this repository (the handover builds, one per client): never signed here. A file that is
     * there and cannot be read refuses every release (fail closed); no file means nothing is reserved.
     *
     * @return array<string,list<string>>
     */
    public static function handoverVersions(string $repo): array
    {
        $file = self::$handoverFile ?? "{$repo}/tests/baselines/handover-versions.json";
        if (! is_file($file)) {
            return [];
        }
        $doc = json_decode((string) file_get_contents($file), true);
        if (! is_array($doc) || ! is_array($doc['versions'] ?? null)) {
            throw new ReleaseRefused("{$file} cannot be read: no release is signed until it is valid JSON with a `versions` map.");
        }
        $out = [];
        foreach ($doc['versions'] as $dir => $versions) {
            $out[(string) $dir] = array_values(array_filter((array) $versions, 'is_string'));
        }

        return $out;
    }

    /**
     * The `superseded` list of handover-versions.json: releases signed here under a number the handover also took, that never reached a
     * client and were replaced by a later release of ours ({module, version, by, reason}). Empty when the file or the list is absent.
     *
     * @return list<mixed>
     */
    public static function handoverSuperseded(string $repo): array
    {
        $file = self::$handoverFile ?? "{$repo}/tests/baselines/handover-versions.json";
        $doc = is_file($file) ? json_decode((string) file_get_contents($file), true) : null;

        return is_array($doc) && is_array($doc['superseded'] ?? null) ? array_values($doc['superseded']) : [];
    }

    /**
     * A reserved handover number in our own release ledger is a release of other content under the same number, unless it is listed under
     * `superseded` for this module and the release that replaced it is signed in the same ledger and is higher. The signer still refuses to
     * sign any reserved number; this only says which ledger lines are known and replaced.
     *
     * @param  array<string,mixed>  $releases  the ledger of the module's signature.json (version => hash)
     * @param  list<string>  $reserved  the module's handover numbers
     * @param  list<mixed>  $superseded  handoverSuperseded()
     * @return list<string> one line per reserved number the ledger holds without a valid replacement
     */
    public static function handoverInLedger(string $dir, array $releases, array $reserved, array $superseded): array
    {
        $problems = [];
        foreach ($reserved as $v) {
            if (! array_key_exists($v, $releases)) {
                continue;
            }
            $by = null;
            foreach ($superseded as $s) {
                if (is_array($s) && ($s['module'] ?? null) === $dir && ($s['version'] ?? null) === $v && is_string($s['by'] ?? null) && trim((string) ($s['reason'] ?? '')) !== '') {
                    $by = $s['by'];
                }
            }
            if ($by === null) {
                $problems[] = "Modules/{$dir} {$v} is in our release ledger: it was released here with other content than the handover build (list it under `superseded` only if it never reached a client and a signed, higher release replaced it)";
            } elseif (! array_key_exists($by, $releases)) {
                $problems[] = "Modules/{$dir} {$v} is superseded by {$by}, which is not in our release ledger";
            } elseif (version_compare($by, $v, '>') !== true) {
                $problems[] = "Modules/{$dir} {$v} is superseded by {$by}, which is not higher";
            }
        }

        return $problems;
    }

    public static function moduleFolderOf(string $modules, string $slug): ?string
    {
        foreach (is_dir($modules) ? (scandir($modules) ?: []) : [] as $d) {
            $f = "{$modules}/{$d}/feature.json";
            if ($d !== '.' && $d !== '..' && is_file($f)) {
                $m = json_decode((string) file_get_contents($f), true);
                if (is_array($m) && ($m['slug'] ?? null) === $slug) {
                    return $d;
                }
            }
        }

        return null;
    }
}

<?php

declare(strict_types=1);

namespace App\Features;

use JsonException;

/**
/**
 * F2b - the signed first-party modules of this checkout.
 *
 * A first-party module carries Modules/<X>/signature.json (the folder, the sha256 of the whole folder's content with every file's
 * line endings normalised, the version, the release ledger, and an Ed25519 signature; ReleaseSignature). The base holds only the
 * PUBLIC key (app/Features/signing.pub); the private key is kept outside the repository, so a module nobody here signed cannot verify,
 * and nothing can be checked against a list that someone edited. A slug a signed module holds may only be installed from that signed
 * folder: an outside feature that takes the slug is refused by `feature:validate` and `feature:install`; so is the real one after anyone
 * changes a byte of it without re-signing (`php artisan feature:catalogue <slug> --sign`), and a signature.json that does not verify
 * refuses its own slug. A base without Modules/ has an empty catalogue: nothing is first-party there.
 *
 * A signature.json that does not verify refuses ITS OWN FOLDER only: a copy of a real signature.json dropped into another folder
 * (or a forged one) cannot hold the real module back. Only a slug that no verified module holds stays refused by the bad file.
 *
 * Reserved names: app/Features/reserved-slugs.json (the slugs and the app switches of every first-party module, signed with the same key,
 * written by `feature:catalogue --reserve`) travels with the base, so a base without Modules/ still refuses an unsigned feature that takes
 * one of those names. A name is free only for the verified module that owns it.
 */
final class FirstPartyCatalogue
{
    /** @var array<string,array{module:?string,sha256:?string,releases:array<string,string>,changelog:array<string,string>}> */
    private array $entries;

    /** @param array<string,array{module:?string,sha256:?string,releases?:array<string,string>,changelog?:array<string,string>}> $entries */
    public function __construct(array $entries)
    {
        foreach ($entries as $slug => $e) {
            $entries[$slug] = ['module' => $e['module'], 'sha256' => $e['sha256'], 'releases' => $e['releases'] ?? [], 'changelog' => $e['changelog'] ?? []];
        }
        $this->entries = $entries;
    }

    /** names this base refused: a signature.json that is not ours, or a slug signed by two folders (slug => why) */
    private array $refused = [];

    /** @var array<string,string> folder => why its signature.json is not ours */
    private array $refusedFolders = [];

    /** @var array<string,true> the reserved slugs (reserved-slugs.json, verified) */
    private array $reservedSlugs = [];

    /** @var array<string,string> reserved app switch => the slug that owns it */
    private array $reservedSwitches = [];

    /** why reserved-slugs.json cannot be trusted (present but not ours), or null */
    private ?string $reservedBroken = null;

    /** the channel this catalogue was read for: only the dev channel looks at a signature.dev.json */
    private string $channel = FeatureChannel::RELEASE;

    /** @var array<string,array{sha256:string,build:int,base_version:string}> folder => the verified dev build document (dev channel only) */
    private array $devBuilds = [];

    /** @var array<string,array{sha256:string,build:int,base_version:string,slug:string}> folder => the verified local fork (signature.local.json by the server owner's key, of a version we released there) */
    private array $localBuilds = [];

    private static ?self $default = null;

    /** the signed modules of this checkout (Modules/<X>/signature.json verified against app/Features/signing.pub); read once per process */
    public static function default(): self
    {
        return self::$default ??= self::fromModules(dirname(__DIR__, 2) . '/Modules', ReleaseSignature::publicKey(), ReservedSlugs::FILE);
    }

    /** forget the cached catalogue (after a signature.json was written) */
    public static function forget(): void
    {
        self::$default = null;
    }

    /**
     * The catalogue of the modules under $modulesDir that carry a signature.json by $publicKey. A signature.json that does not verify
     * (forged, edited, signed for another folder) puts its slug on the refused list instead of in the catalogue: nothing installs under it.
     */
    public static function fromModules(string $modulesDir, string $publicKey, ?string $reservedFile = null, ?string $channel = null): self
    {
        $channel = FeatureChannel::normalize($channel ?? FeatureChannel::current());
        $entries = [];
        $refused = [];
        $refusedFolders = [];
        $badNames = [];
        foreach (glob(rtrim($modulesDir, '/\\') . '/*/' . ReleaseSignature::FILE) ?: [] as $file) {
            $folder = basename(dirname($file));
            $doc = json_decode((string) file_get_contents($file), true, 16);
            $feature = json_decode((string) @file_get_contents(dirname($file) . '/feature.json'), true);
            $names = array_values(array_unique(array_filter([
                is_array($doc) && is_string($doc['slug'] ?? null) ? $doc['slug'] : null,
                is_array($feature) && is_string($feature['slug'] ?? null) ? $feature['slug'] : null,
            ])));
            $why = ReleaseSignature::problem($doc, $publicKey, $folder);
            if ($why !== null) {
                $refusedFolders[$folder] = "Modules/{$folder}/" . ReleaseSignature::FILE . " is not ours: {$why}.";
                foreach ($names as $n) {
                    $badNames[$n] ??= "'{$n}' is a first-party catalogue name and Modules/{$folder}/" . ReleaseSignature::FILE . " is not ours: {$why}.";
                }
                continue;
            }
            $slug = $doc['slug'];
            if (isset($entries[$slug])) {
                $refused[$slug] = "'{$slug}' is signed by two folders ('{$entries[$slug]['module']}' and '{$folder}'): refusing both.";
                continue;
            }
            $entries[$slug] = ['module' => $folder, 'sha256' => $doc['sha256'], 'releases' => $doc['releases'], 'changelog' => $doc['changelog']];
        }
        foreach ($refused as $slug => $_) {
            unset($entries[$slug]);
        }
        // a bad signature.json refused its own folder above; its names stay refused only where no verified module holds them
        foreach ($badNames as $n => $why) {
            if (! isset($entries[$n])) {
                $refused[$n] ??= $why;
            }
        }
        $devBuilds = [];
        if ($channel === FeatureChannel::DEV) {
            $devKey = ReleaseSignature::devPublicKey();
            foreach (glob(rtrim($modulesDir, '/\\') . '/*/' . ReleaseSignature::DEV_FILE) ?: [] as $file) {
                $folder = basename(dirname($file));
                $doc = json_decode((string) file_get_contents($file), true, 16);
                if (ReleaseSignature::devProblem($doc, $devKey, $folder) !== null) {
                    continue;   // a dev build that does not verify is nothing: the release signature (or none) decides
                }
                $devBuilds[$folder] = ['sha256' => $doc['sha256'], 'build' => $doc['build'], 'base_version' => $doc['base_version'], 'slug' => $doc['slug']];
                // a module that has no release signature yet is a catalogue name through its dev build
                $feature = json_decode((string) @file_get_contents(dirname($file) . '/feature.json'), true);
                $slug = $doc['slug'];
                if (! isset($entries[$slug]) && ! isset($refused[$slug]) && ! isset($badNames[$slug]) && is_array($feature) && ($feature['slug'] ?? null) === $slug && ! is_file(dirname($file) . '/' . ReleaseSignature::FILE)) {
                    $entries[$slug] = ['module' => $folder, 'sha256' => $doc['sha256'], 'releases' => [], 'changelog' => []];
                }
            }
        }
        $localBuilds = [];
        $localKey = ReleaseSignature::localPublicKey();
        if ($localKey !== null) {
            foreach (glob(rtrim($modulesDir, '/\\') . '/*/' . ReleaseSignature::LOCAL_FILE) ?: [] as $file) {
                $folder = basename(dirname($file));
                $doc = json_decode((string) file_get_contents($file), true, 16);
                if (ReleaseSignature::localProblem($doc, $localKey, $folder) !== null) {
                    continue;   // a local file that does not verify is nothing: our release signature (or none) decides
                }
                // only a fork of a version WE released in this very folder: a local key never makes a first-party name, never moves one to another folder
                $e = $entries[$doc['slug']] ?? null;
                if ($e === null || $e['module'] !== $folder || ! isset($e['releases'][$doc['base_version']])) {
                    continue;
                }
                $localBuilds[$folder] = ['sha256' => $doc['sha256'], 'build' => $doc['build'], 'base_version' => $doc['base_version'], 'slug' => $doc['slug']];
            }
        }
        ksort($entries, SORT_STRING);
        $c = new self($entries);
        $c->channel = $channel;
        $c->devBuilds = $devBuilds;
        $c->localBuilds = $localBuilds;
        $c->refused = $refused;
        $c->refusedFolders = $refusedFolders;
        if ($reservedFile !== null) {
            $r = ReservedSlugs::read($reservedFile, $publicKey);
            $c->reservedSlugs = $r['slugs'];
            $c->reservedSwitches = $r['switches'];
            $c->reservedBroken = $r['problem'];
        }

        return $c;
    }

    /** the app_switch a module folder declares in feature.json (null when it has none, or the file is unreadable) */
    private static function appSwitchOf(string $moduleDir): ?string
    {
        $m = json_decode((string) @file_get_contents($moduleDir . '/feature.json'), true);

        return is_array($m) && is_string($m['app_switch'] ?? null) ? $m['app_switch'] : null;
    }

    /** an empty catalogue: nothing is first-party (unit tests of the other rules; never used by the commands) */
    public static function none(): self
    {
        return new self([]);
    }

    /** @return string[] */
    public function names(): array
    {
        return array_keys($this->entries);
    }

    public function has(string $slug): bool
    {
        return isset($this->entries[$slug]) || isset($this->refused[$slug]);
    }

    /** @return array{module:?string,sha256:?string,releases:array<string,string>,changelog:array<string,string>}|null */
    /** true when $slug is a first-party name that has no signed build yet (a feature still under test): it may not be switched on from a server's switch file */
    public function isUnreleased(string $slug): bool
    {
        $e = $this->entries[$slug] ?? null;
        if ($e === null) {
            return $this->reservedBroken === null && isset($this->reservedSlugs[$slug]);
        }

        return $e['sha256'] === null;
    }

    public function entry(string $slug): ?array
    {
        return $this->entries[$slug] ?? null;
    }

    /** the channel this catalogue was read for (release unless the server is on the dev channel) */
    public function channel(): string
    {
        return $this->channel;
    }

    /** the dev build number the module of $slug is accepted by on the dev channel, or null (release channel, or no valid dev build of this slug) */
    public function devBuild(string $slug): ?int
    {
        foreach ($this->devBuilds as $b) {
            if ($b['slug'] === $slug) {
                return $b['build'];
            }
        }

        return null;
    }

    /** the local fork of $slug this server trusts (signature.local.json by the owner's key, of a version we released), or null */
    public function localBuild(string $slug): ?array
    {
        foreach ($this->localBuilds as $b) {
            if ($b['slug'] === $slug) {
                return $b;
            }
        }

        return null;
    }

    /** true when $moduleDir is accepted as the owner's local fork of $slug and NOT as our release (its content is not the one we signed) */
    public function isLocalFork(string $slug, string $moduleDir): bool
    {
        $e = $this->entries[$slug] ?? null;
        try {
            $actual = ModuleHashMemo::hashOf($moduleDir);
        } catch (\RuntimeException) {
            return false;
        }

        return $e !== null && $e['sha256'] !== null && ! hash_equals($e['sha256'], $actual) && $this->isLocalBuildOf($slug, basename($moduleDir), $actual);
    }

    /**
     * true when $moduleDir is OUR build of $slug: the content we released (or the team's dev build, on the dev channel), every file hashed in full.
     * The exemptions that exist because we reviewed that content (legacy migrations skipped by the destructive scan, owner-moved drops, grandfathered
     * tables, retired columns, legacy panel names) are for this answer only. A local fork loads (problem() is null) but is not ours: it is checked
     * like any module from outside.
     */
    public function isOurRelease(string $slug, string $moduleDir): bool
    {
        $e = $this->entries[$slug] ?? null;
        if ($e === null || $e['sha256'] === null) {
            return false;
        }

        return ModuleHashMemo::withoutMemo(fn () => $this->problem($slug, $moduleDir) === null && ! $this->isLocalFork($slug, $moduleDir));
    }

    private function isLocalBuildOf(string $slug, string $folder, string $actual): bool
    {
        $b = $this->localBuilds[$folder] ?? null;

        return $b !== null && $b['slug'] === $slug && ($this->entries[$slug]['module'] ?? null) === $folder && hash_equals($b['sha256'], $actual);
    }

    /** @return array<string,string> every version that was released => the sha256 of the module as it was released; append-only */
    public function releases(string $slug): array
    {
        return $this->entries[$slug]['releases'] ?? [];
    }

    /** the newest version in the release ledger, or null when nothing was released */
    public function latestVersion(string $slug): ?string
    {
        $versions = array_keys($this->releases($slug));
        usort($versions, 'version_compare');

        return $versions === [] ? null : end($versions);
    }

    /**
     * Why $moduleDir may NOT carry the slug $slug, or null when the slug is not a catalogue name or the module is
     * exactly the signed one.
     */
    public function problem(string $slug, string $moduleDir): ?string
    {
        if (isset($this->refusedFolders[basename($moduleDir)])) {
            return $this->refusedFolders[basename($moduleDir)];
        }
        if (isset($this->refused[$slug])) {
            return $this->refused[$slug];
        }
        $e = $this->entries[$slug] ?? null;
        $switch = self::appSwitchOf($moduleDir);
        if ($switch !== null && isset($this->reservedSwitches[$switch]) && $this->reservedSwitches[$switch] !== $slug) {
            return "app_switch '{$switch}' is reserved for the first-party feature '{$this->reservedSwitches[$switch]}': '{$slug}' may not take it.";
        }
        if ($e === null) {
            if ($this->reservedBroken !== null) {
                return 'the reserved first-party names cannot be trusted: ' . $this->reservedBroken;
            }
            if (isset($this->reservedSlugs[$slug])) {
                return "'{$slug}' is a reserved first-party name and the signed build of it is not in this checkout: an unsigned module cannot take it.";
            }

            return null;
        }
        if ($e['sha256'] === null) {
            return "'{$slug}' is a first-party catalogue name and no signed build of it exists yet: it cannot be installed from this folder.";
        }
        if (basename($moduleDir) !== $e['module']) {
            return "'{$slug}' is a first-party catalogue name: it may only come from the signed module folder '{$e['module']}', not '" . basename($moduleDir) . "'.";
        }
        try {
            $actual = ModuleHashMemo::hashOf($moduleDir);
        } catch (\RuntimeException $x) {
            return "'{$slug}' is a first-party catalogue name and its content cannot be verified: " . $x->getMessage();
        }
        if ($this->channel === FeatureChannel::DEV && isset($this->devBuilds[basename($moduleDir)]) && $this->devBuilds[basename($moduleDir)]['slug'] === $slug && hash_equals($this->devBuilds[basename($moduleDir)]['sha256'], $actual)) {
            return null;   // the dev build of this very content, signed by the team key (the dev channel only)
        }
        if ($this->isLocalBuildOf($slug, basename($moduleDir), $actual)) {
            return null;   // the server owner's fork of our release, this very content, signed by the owner's key
        }
        if (! hash_equals($e['sha256'], $actual)) {
            return "'{$slug}' is a first-party catalogue name but the module content does not match the signed hash (changed after signing, or not our build).";
        }

        return null;
    }

    /**
     * problem() with every file of the folder hashed in full: the memo is not read. The gate of anything that runs the module's code, its
     * migrations, its UpgradeTasks or an ALTER of its tables goes through this one.
     */
    public function problemInFull(string $slug, string $moduleDir): ?string
    {
        return ModuleHashMemo::withoutMemo(fn () => $this->problem($slug, $moduleDir));
    }

    /**
     * Records the signed build of $slug. With a $version the build is also written into the release ledger; a version that was
     * already released with another content is refused (a released version never changes: bump the version in feature.json).
     */
    public function with(string $slug, string $module, string $sha256, ?string $version = null, ?string $changelogHash = null): self
    {
        $copy = clone $this;
        $releases = $copy->entries[$slug]['releases'] ?? [];
        $notes = $copy->entries[$slug]['changelog'] ?? [];
        if ($version !== null) {
            if ($changelogHash !== null) {
                if (isset($notes[$version]) && $notes[$version] !== $changelogHash) {
                    throw new \RuntimeException("'{$slug}' {$version}: the CHANGELOG.md block of a released version cannot be edited. Fix it in the next version's block.");
                }
                $notes[$version] = $changelogHash;
                uksort($notes, 'version_compare');
            }
            if (isset($releases[$version]) && $releases[$version] !== $sha256) {
                throw new \RuntimeException("'{$slug}' {$version} was already released with other content: the module changed after its release. Raise the version in feature.json (and write its CHANGELOG.md block), then sign again.");
            }
            $releases[$version] = $sha256;
            uksort($releases, 'version_compare');
        }
        $copy->entries[$slug] = ['module' => $module, 'sha256' => $sha256, 'releases' => $releases, 'changelog' => $notes];
        ksort($copy->entries, SORT_STRING);

        return $copy;
    }

    /** the same catalogue with the ledger of $slug's CHANGELOG blocks as ChangelogAmendments::check() answered it (a declared change, an old block that never had a hash) */
    public function withChangelog(string $slug, array $notes): self
    {
        $copy = clone $this;
        $copy->entries[$slug]['changelog'] = $notes;

        return $copy;
    }

    /**
     * What the deploy leaves out of a module folder: the module-relative part of SRC_EXCLUDE_RE in the deploy tool
     * (tests, markdown, logs, compose files, Caddyfile; case-insensitive like its grep -i). A signed hash has to be the
     * hash of what a server really receives, so these files never count. deploy/ is not shipped, hence the copy here;
     * tests/Feature/Features/CatalogueHashIgnoresWhatTheDeployDropsTest keeps the two in step.
     */
    public const NOT_SHIPPED = '~^[Tt]ests?/|\.md$|\.log$|(^|/)compose[^/]*\.ya?ml$|(^|/)Caddyfile$~i';

    /**
     * sha256 over every file of the folder the deploy ships (see NOT_SHIPPED; relative path, length and content, sorted by path). Line endings are
     * normalised so a Windows checkout and a Linux checkout agree. A symlink anywhere in the folder, or a folder
     * that cannot be read, is an error: a link can point outside the folder that was reviewed.
     */
    public static function contentHash(string $dir): string
    {
        $root = realpath($dir);
        if ($root === false || ! is_dir($root)) {
            throw new \RuntimeException("module folder {$dir} does not exist");
        }
        $root = rtrim(str_replace('\\', '/', $root), '/');
        $files = [];
        $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS), \RecursiveIteratorIterator::SELF_FIRST);
        foreach ($it as $f) {
            /** @var \SplFileInfo $f */
            self::assertInside($f, $root);
            if (! $f->isFile()) {
                continue;
            }
            $rel = substr(str_replace('\\', '/', $f->getPathname()), strlen($root) + 1);
            if (preg_match(self::NOT_SHIPPED, $rel) === 1 || $rel === ReleaseSignature::FILE || $rel === ReleaseSignature::DEV_FILE || $rel === ReleaseSignature::LOCAL_FILE) {
                continue;
            }
            $files[$rel] = $f->getPathname();
        }
        ksort($files, SORT_STRING);
        $ctx = hash_init('sha256');
        foreach ($files as $rel => $path) {
            $body = file_get_contents($path);
            if ($body === false) {
                throw new \RuntimeException("cannot read {$rel}");
            }
            if (! str_contains($body, "\0")) {
                $body = str_replace("\r\n", "\n", $body);
            }
            hash_update($ctx, $rel . "\0" . strlen($body) . "\0" . $body . "\0");
        }

        return hash_final($ctx);
    }

    /** a link, or anything whose real path leaves the folder (a Windows junction is not isLink()), stops the hash */
    public static function assertInside(\SplFileInfo $f, string $root): void
    {
        if ($f->isLink()) {
            throw new \RuntimeException('symlink inside the module: ' . $f->getPathname());
        }
        $real = realpath($f->getPathname());
        if ($real === false || ! str_starts_with(str_replace('\\', '/', $real) . '/', $root . '/')) {
            throw new \RuntimeException('entry resolves outside the module: ' . $f->getPathname());
        }
    }
}

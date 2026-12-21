<?php

declare(strict_types=1);

namespace App\Features;

/**
 * Signs a module as the released build of its version (feature:catalogue <slug> --sign). Everything that must be true of a release
 * is checked here, so the command and the tests share one rule:
 *  - the manifest passes the validator and carries a major.minor.patch version;
 *  - the module's CHANGELOG.md is valid and has the dated block of exactly that version;
 *  - a version that was already released is never signed with other content or another changelog block (the ledger refuses);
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

        try {
            $hash = FirstPartyCatalogue::contentHash($path);
        } catch (\RuntimeException) {
            throw new ReleaseRefused("module folder {$dir} cannot be hashed (missing, unreadable, or it contains a symlink).");
        }

        return [
            'catalogue' => $catalogue->with($slug, $dir, $hash, $version, Changelog::blockHash($block)),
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

<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Features\Changelog;
use App\Features\FeatureChannel;
use App\Features\FirstPartyCatalogue;
use App\Features\ReleaseRefused;
use App\Features\ReleaseSignature;
use App\Features\ReleaseSigner;
use App\Features\ReservedSlugs;
use Illuminate\Console\Command;

/**
 * F2b: the signed first-party modules: each carries Modules/<X>/signature.json (hash, version, release ledger, Ed25519 signature; the base holds only the public key).
 *   feature:catalogue                 check every signed entry against the module on disk (exit 1 when one is stale); prints the version
 *   feature:catalogue <slug>          show that entry
 *   feature:catalogue <slug> --sign   write the module's signature.json (folder + content hash + version + ledger), signed with the key FEATURE_SIGNING_KEY names (--sign-release is the same)
 *   feature:catalogue <slug> --sign-dev            write signature.dev.json: the dev build of the module (no ledger, [Unreleased] allowed), signed with the DEV key FEATURE_DEV_SIGNING_KEY names; only a server on FEATURES_CHANNEL=dev trusts it
 *   feature:catalogue --sign-dev --all-changed     the dev build of every catalogue module whose folder is not accepted by the dev channel as it stands (changed since its last signature)
 *   feature:catalogue <slug> --sign-local          write signature.local.json: the server owner's own change to a module we released, signed with the owner's key FEATURE_LOCAL_SIGNING_KEY names (app/Features/signing-local.pub, made by feature:local-key)
 *                                                  one feature at a time, by name: a local signature says "I read this change", so nothing signs every changed folder at once
 *   feature:catalogue --reserve       write app/Features/reserved-slugs.json: the slugs and app switches of every verified signed module (kept: names already in it), signed with the same key; it ships with the base
 *   feature:catalogue --json          the catalogue.json the market reads: version, release date, changelog and hash of every signed module
 * Reads and writes files only; it never touches the database.
 *
 * A version is released once: signing the same version with other content is refused (raise `version` in feature.json and write
 * its block in the module's CHANGELOG.md first), and a version without a dated CHANGELOG.md block cannot be signed.
 */
class FeatureCatalogue extends Command
{
    /** test seam: the app guard's runner (appRepo, slug) => [exit, stdout], instead of running python on the app checkout */
    public static ?\Closure $appRunner = null;

    protected $signature = 'feature:catalogue {slug? : a catalogue name} {--sign : record the module on disk as the signed build of this name} {--sign-release : the same as --sign, named for the channel} {--sign-dev : write signature.dev.json, the dev build of the module, signed with the dev key (the dev channel only trusts it)} {--sign-local : write signature.local.json, the change of the server owner to a module we released, signed with the key of the owner} {--all-changed : with --sign-dev and no slug: every catalogue module (or dev-signed module) the dev channel does not accept as it stands} {--app-repo= : the app repository checkout the ui_kit guard runs on when signing (or APP_REPO_PATH)} {--reserve : write reserved-slugs.json, the signed list of first-party slugs and app switches that travels with the base} {--json : print catalogue.json (version, release date, changelog, hash of every signed module)}';

    protected $description = 'Check or sign the first-party catalogue names (content hash and version of each shipped feature module); --json prints what the market shows';

    public function handle(): int
    {
        $modules = base_path('Modules');
        $catalogue = FirstPartyCatalogue::fromModules($modules, ReleaseSignature::publicKey());
        $slug = $this->argument('slug');

        if ($this->option('reserve')) {
            return $this->reserve($catalogue, $modules);
        }

        if ($this->option('json')) {
            $this->line((string) json_encode($this->document($catalogue, $modules), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));

            return self::SUCCESS;
        }

        $dev = (bool) $this->option('sign-dev');
        $local = (bool) $this->option('sign-local');
        $release = (bool) $this->option('sign') || (bool) $this->option('sign-release');
        if ((int) $dev + (int) $local + (int) $release > 1) {
            $this->error('--sign/--sign-release, --sign-dev and --sign-local are different signatures: give one.');

            return self::FAILURE;
        }
        if ($this->option('all-changed') && ! $dev) {
            $this->error($local
                ? '--all-changed does not go with --sign-local: name the feature (feature:catalogue <slug> --sign-local) once you have read what changed in it.'
                : '--all-changed goes with --sign-dev.');

            return self::FAILURE;
        }
        if ($dev) {
            return $this->signDev($modules, $slug === null ? null : (string) $slug);
        }
        if ($local) {
            return $this->signLocal($catalogue, $modules, $slug === null ? null : (string) $slug);
        }

        if ($slug === null) {
            $stale = 0;
            foreach ($catalogue->names() as $name) {
                $e = $catalogue->entry($name);
                if ($e['sha256'] === null) {
                    $this->line("reserved  {$name}");
                    continue;
                }
                $why = $catalogue->problemInFull($name, "{$modules}/{$e['module']}");
                $version = $this->versionOf("{$modules}/{$e['module']}") ?? '?';
                if ($why === null && $catalogue->isLocalFork($name, "{$modules}/{$e['module']}")) {
                    $this->line("<fg=yellow>local</>     {$name}  {$version}  - your change to our release {$catalogue->localBuild($name)['base_version']} (local build {$catalogue->localBuild($name)['build']}); a market update replaces it");
                    continue;
                }
                $this->line(($why === null ? 'signed    ' : '<fg=red>STALE</>     ') . $name . "  {$version}" . ($why === null ? '' : "  - {$why}"));
                $stale += $why === null ? 0 : 1;
            }

            return $stale > 0 ? self::FAILURE : self::SUCCESS;
        }
        // a new feature has no signature yet: its first --sign is what makes it a name, and the signer holds the key
        if (! $catalogue->has($slug) && ! $release) {
            $this->error("'{$slug}' is not a catalogue name.");

            return self::FAILURE;
        }
        if (! $release) {
            $e = $catalogue->entry($slug);
            $e['latest_release'] = $catalogue->latestVersion($slug);
            $this->line(json_encode($e, JSON_UNESCAPED_SLASHES));

            return self::SUCCESS;
        }

        try {
            $signed = ReleaseSigner::sign($catalogue, $modules, $slug, (string) ($this->option('app-repo') ?: (getenv('APP_REPO_PATH') ?: '')), self::$appRunner);
        } catch (ReleaseRefused $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }
        try {
            $e = $signed['catalogue']->entry($slug);
            $doc = ReleaseSignature::sign($slug, $signed['dir'], $signed['version'], $signed['hash'], $e['releases'], $e['changelog'], ReleaseSignature::secretKeyFromEnv(ReleaseSignature::publicKey()));
        } catch (ReleaseRefused $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }
        file_put_contents("{$modules}/{$signed['dir']}/" . ReleaseSignature::FILE, json_encode($doc, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n");
        FirstPartyCatalogue::forget();
        $this->info("signed {$slug} {$signed['version']}: module {$signed['dir']}, sha256 {$signed['hash']}, app kit clean at app commit {$signed['app_commit']} ({$signed['app_repo']}) - commit Modules/{$signed['dir']}/signature.json with the module, after review.");

        return self::SUCCESS;
    }

    private function signDev(string $modules, ?string $slug): int
    {
        $all = (bool) $this->option('all-changed');
        if (($slug === null) === ! $all) {
            $this->error('Name one feature, or pass --all-changed (not both).');

            return self::FAILURE;
        }
        $appRepo = (string) ($this->option('app-repo') ?: (getenv('APP_REPO_PATH') ?: ''));
        try {
            $devPublic = ReleaseSignature::devPublicKey();
            $secret = ReleaseSignature::devSecretKeyFromEnv($devPublic);
            $slugs = $slug !== null ? [$slug] : $this->changedSlugs($modules);
        } catch (ReleaseRefused $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }
        if ($slugs === []) {
            $this->info('Nothing changed: every catalogue module is accepted by the dev channel as it stands.');

            return self::SUCCESS;
        }
        $failed = 0;
        foreach ($slugs as $name) {
            try {
                $signed = ReleaseSigner::signDev($modules, $name, $appRepo, self::$appRunner, $devPublic);
                $doc = ReleaseSignature::signDev($name, $signed['dir'], $signed['base_version'], $signed['hash'], $signed['build'], $secret);
            } catch (ReleaseRefused $e) {
                $this->error("{$name}: " . $e->getMessage());
                $failed++;
                continue;
            }
            file_put_contents("{$modules}/{$signed['dir']}/" . ReleaseSignature::DEV_FILE, json_encode($doc, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "
");
            FirstPartyCatalogue::forget();
            $this->info("dev-signed {$name} {$signed['base_version']}-dev.{$signed['build']}: module {$signed['dir']}, sha256 {$signed['hash']}, app kit clean at app commit {$signed['app_commit']}. Only a server on FEATURES_CHANNEL=dev trusts it.");
        }

        return $failed > 0 ? self::FAILURE : self::SUCCESS;
    }

    /** the owner's local build of ONE feature, named: never a batch of whatever changed (a planted file would be signed unseen) */
    private function signLocal(FirstPartyCatalogue $catalogue, string $modules, ?string $slug): int
    {
        if ($slug === null) {
            $this->error('Name the feature: feature:catalogue <slug> --sign-local.');

            return self::FAILURE;
        }
        try {
            $localPublic = ReleaseSignature::localPublicKey();
            $secret = ReleaseSignature::localSecretKeyFromEnv($localPublic);
        } catch (ReleaseRefused $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }
        $slugs = [$slug];
        $failed = 0;
        foreach ($slugs as $name) {
            try {
                $signed = ReleaseSigner::signLocal($catalogue, $modules, $name, $localPublic);
                $doc = ReleaseSignature::signLocal($name, $signed['dir'], $signed['base_version'], $signed['hash'], $signed['build'], $secret);
            } catch (ReleaseRefused $e) {
                $this->error("{$name}: " . $e->getMessage());
                $failed++;
                continue;
            }
            file_put_contents("{$modules}/{$signed['dir']}/" . ReleaseSignature::LOCAL_FILE, json_encode($doc, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n");
            FirstPartyCatalogue::forget();
            $this->info("locally signed {$name} (your change to our release {$signed['base_version']}, local build {$signed['build']}): module {$signed['dir']}, sha256 {$signed['hash']}. Run feature:cache, then reload the workers.");
        }

        return $failed > 0 ? self::FAILURE : self::SUCCESS;
    }

    /**
     * @return list<string> the slugs whose module the dev channel does not accept as it stands: a catalogue name whose folder changed since its
     *                      signature, and a module that carries a dev build the dev channel no longer accepts (changed since it was dev-signed)
     */
    private function changedSlugs(string $modules): array
    {
        $dev = FirstPartyCatalogue::fromModules($modules, ReleaseSignature::publicKey(), ReservedSlugs::FILE, FeatureChannel::DEV);
        $out = [];
        foreach ($dev->names() as $name) {
            $e = $dev->entry($name);
            if ($e['sha256'] !== null && is_string($e['module'] ?? null) && $dev->problemInFull($name, "{$modules}/{$e['module']}") !== null) {
                $out[$name] = true;
            }
        }
        // a signature.dev.json that is there but is not a dev build the dev key signed (junk, a forged one, another key's) makes its module NOTHING here: the file alone
        // is no reason to sign. A name the catalogue does not hold, or a dev file that no longer verifies, is signed by NAME (feature:catalogue <slug> --sign-dev).
        $slugs = array_keys($out);
        sort($slugs);

        return $slugs;
    }

    /**
     * @param ?string $file the list to read and write (test seam; the base's own file by default)
     * @param ?string $pub  the public key the list must verify against (test seam; the base's own by default)
     */
    private function reserve(FirstPartyCatalogue $catalogue, string $modules, ?string $file = null, ?string $pub = null): int
    {
        $file ??= ReservedSlugs::FILE;
        $pub ??= ReleaseSignature::publicKey();
        $kept = ReservedSlugs::read($file, $pub);
        // A list that is there and does not verify (edited by hand, or not ours) reads as EMPTY: going on would write a list of the names in the tree
        // alone and lose every name it held (the retired and the unsigned ones too), so a first-party name would be free to an outside feature. Stop,
        // and say how to get the last good list back.
        if ($kept['problem'] !== null) {
            $this->error($kept['problem'] . ': nothing was written, because only the names in the tree would be kept and the others would be lost. Restore the last version of ' . basename($file) . ' that verified (git show <commit>:app/Features/' . basename($file) . ') and run --reserve again.');

            return self::FAILURE;
        }
        $slugs = array_keys($kept['slugs']);
        $switches = $kept['switches'];
        foreach ($catalogue->names() as $name) {
            $e = $catalogue->entry($name);
            if ($e['sha256'] === null) {
                continue;
            }
            $slugs[] = $name;
            $m = json_decode((string) @file_get_contents("{$modules}/{$e['module']}/feature.json"), true);
            $switch = is_array($m) && is_string($m['app_switch'] ?? null) ? $m['app_switch'] : $name;
            $switches[$switch] = $name;
        }
        try {
            $doc = ReservedSlugs::sign($slugs, $switches, ReleaseSignature::secretKeyFromEnv($pub));
        } catch (ReleaseRefused $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }
        file_put_contents($file, json_encode($doc, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "
");
        FirstPartyCatalogue::forget();
        $this->info('reserved ' . count($doc['slugs']) . ' slugs and ' . count((array) $doc['app_switches']) . ' app switches in app/Features/reserved-slugs.json - commit it.');

        return self::SUCCESS;
    }

    /** the catalogue.json document: what the market reads, from this one source */
    private function document(FirstPartyCatalogue $catalogue, string $modules): array
    {
        $features = [];
        foreach ($catalogue->names() as $name) {
            $e = $catalogue->entry($name);
            if ($e['sha256'] === null) {
                continue;   // reserved: nothing released yet
            }
            $dir = "{$modules}/{$e['module']}";
            $manifest = is_file("{$dir}/feature.json") ? json_decode((string) file_get_contents("{$dir}/feature.json"), true) : null;
            $changelog = is_file("{$dir}/CHANGELOG.md") ? Changelog::releases((string) file_get_contents("{$dir}/CHANGELOG.md")) : [];
            $version = is_array($manifest) && is_string($manifest['version'] ?? null) ? $manifest['version'] : null;
            $releasedAt = null;
            foreach ($changelog as $r) {
                if ($r['version'] === $version) {
                    $releasedAt = $r['date'];
                }
            }
            $features[] = [
                'slug' => $name,
                'kind' => is_array($manifest) && is_string($manifest['kind'] ?? null) ? $manifest['kind'] : 'feature',
                'parent' => is_array($manifest) && is_string($manifest['parent'] ?? null) ? $manifest['parent'] : null,
                'name_key' => is_array($manifest) ? ($manifest['name']['key'] ?? null) : null,
                'version' => $version,
                'released_at' => $releasedAt,
                'sha256' => $e['sha256'],
                'releases' => $e['releases'],
                'changelog' => $changelog,
            ];
        }

        return ['version' => 1, 'features' => $features];
    }

    private function versionOf(string $dir): ?string
    {
        $m = is_file("{$dir}/feature.json") ? json_decode((string) file_get_contents("{$dir}/feature.json"), true) : null;

        return is_array($m) && is_string($m['version'] ?? null) ? $m['version'] : null;
    }
}

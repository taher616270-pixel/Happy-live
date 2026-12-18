<?php

/**
 * Exports the base alone, as the tree that is published (the GitHub copy): the committed files of HEAD without Modules/ (so no signed
 * module and an empty first-party catalogue: each module carries its own signature.json) but WITH app/Features/reserved-slugs.json, the
 * signed list of the slugs and app switches first-party modules hold: the base alone still refuses an unsigned feature that takes one of
 * those names. The export stops when that file is missing or does not verify against app/Features/signing.pub.
 * docs/API.md regenerated from the routes the base alone registers, and VERSION a clean release number.
 *
 *   php tools/export-base.php <target-dir> [--release=1.0.0] [--no-composer]
 *
 * <target-dir> must not exist or must be empty. Nothing in the source tree is touched; only committed files are exported.
 * docs/API.md is always regenerated (the committed one describes the features and is never shipped): the tool runs
 *        `composer install` in the target when it has no vendor/, boots the application on a throw-away SQLite file with a throw-away
 *        .env, then removes the .env, the SQLite file and the vendor/ it installed. A failure exits non-zero.
 * VERSION is written as the release number (--release, default 1.0.0): no commit hash, no date.
 *        PanelFragmentCache reads the file as part of its cache key, so a new release number refreshes the cached panel markup.
 *
 * composer.lock: it still lists the packages the features' composer.json files asked for (the merge plugin includes Modules/<X>/composer.json),
 *        so the export re-resolves it with Modules/ gone: only those packages are removed, nothing else is upgraded (`composer update
 *        wikimedia/composer-merge-plugin --no-install --no-scripts`). --no-composer skips it (the lock then stays as committed).
 *
 * The step that needs a booted application runs last, so a failure leaves a complete tree minus docs/API.md (and exits non-zero).
 */

declare(strict_types=1);

$root = dirname(__DIR__);
$args = array_slice($argv, 1);
$release = '1.0.0';
foreach ($args as $a) {
    if (str_starts_with($a, '--release=')) {
        $release = substr($a, 10);
    }
}
if (! preg_match('/^\d+\.\d+\.\d+$/', $release)) {
    fwrite(STDERR, "--release must look like 1.0.0\n");
    exit(1);
}
$withComposer = ! in_array('--no-composer', $args, true);
$args = array_values(array_filter($args, fn ($a) => ! in_array($a, ['--no-composer'], true) && ! str_starts_with($a, '--release=')));
$target = $args[0] ?? null;
if ($target === null || $target === '') {
    fwrite(STDERR, "usage: php tools/export-base.php <target-dir> [--release=1.0.0] [--no-composer]\n");
    exit(1);
}
if (is_dir($target) && (scandir($target) ?: []) !== ['.', '..']) {
    fwrite(STDERR, "target {$target} is not empty\n");
    exit(1);
}
if (! is_dir($target) && ! mkdir($target, 0777, true)) {
    fwrite(STDERR, "cannot create {$target}\n");
    exit(1);
}

/** git archive | tar -x, the bytes copied as they are (no shell pipe: a Windows shell would change them) */
$git = proc_open(['git', '-C', $root, 'archive', '--format=tar', 'HEAD'], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $gp);
$tar = proc_open(['tar', '-x', '-C', $target], [0 => ['pipe', 'r'], 2 => ['pipe', 'w']], $tp);
if (! is_resource($git) || ! is_resource($tar)) {
    fwrite(STDERR, "cannot start git/tar\n");
    exit(1);
}
while (! feof($gp[1])) {
    $chunk = fread($gp[1], 1 << 20);
    if ($chunk === false || $chunk === '') {
        continue;
    }
    fwrite($tp[0], $chunk);
}
fclose($tp[0]);
$gitErr = stream_get_contents($gp[2]);
$tarErr = stream_get_contents($tp[2]);
if (proc_close($git) !== 0 || proc_close($tar) !== 0) {
    fwrite(STDERR, "export failed: {$gitErr}{$tarErr}\n");
    exit(1);
}

function removeTree(string $dir): void
{
    if (! is_dir($dir)) {
        return;
    }
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST) as $f) {
        $f->isDir() && ! $f->isLink() ? rmdir($f->getPathname()) : unlink($f->getPathname());
    }
    rmdir($dir);
}

removeTree("{$target}/Modules");

// The tests that cannot mean anything in a base alone stay in the repository: a test class that carries one of the groups of
// tests/baselines/base-export-excluded-groups.json (#[Group('monorepo')] or #[Group('needs-features')] on the class) is not shipped, and the shipped
// phpunit.xml excludes the groups, so a test METHOD that carries one (its file stays) is not run either.
$excluded = json_decode((string) file_get_contents("{$target}/tests/baselines/base-export-excluded-groups.json"), true)['groups'] ?? [];
if (! is_array($excluded) || $excluded === []) {
    fwrite(STDERR, "tests/baselines/base-export-excluded-groups.json names no group\n");
    exit(1);
}
require_once __DIR__ . '/lib/base-test-groups.php';
$dropped = 0;
foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator("{$target}/tests", FilesystemIterator::SKIP_DOTS)) as $f) {
    if (! $f->isFile() || $f->getExtension() !== 'php') {
        continue;
    }
    if (base_test_class_has_group((string) file_get_contents($f->getPathname()), $excluded)) {
        unlink($f->getPathname());
        $dropped++;
    }
}
$phpunitXml = (string) file_get_contents("{$target}/phpunit.xml");
$groupsXml = "    <groups>\n        <exclude>\n" . implode('', array_map(fn ($g) => "            <group>{$g}</group>\n", $excluded)) . "        </exclude>\n    </groups>\n";
if (substr_count($phpunitXml, "    </testsuites>\n") !== 1) {
    fwrite(STDERR, "phpunit.xml has no single </testsuites> to put the excluded groups after\n");
    exit(1);
}
file_put_contents("{$target}/phpunit.xml", str_replace("    </testsuites>\n", "    </testsuites>\n" . $groupsXml, $phpunitXml));
echo "dropped {$dropped} test files of the groups " . implode(', ', $excluded) . "\n";
// the reserved first-party names ship with the base (reserved-slugs.json): a base that lost them would let an outside feature take 'wallet'
$reservedFile = "{$target}/app/Features/reserved-slugs.json";
$reservedDoc = is_file($reservedFile) ? json_decode((string) file_get_contents($reservedFile), true) : null;
$pubRaw = base64_decode(trim((string) @file_get_contents("{$target}/app/Features/signing.pub")), true);
$sig = is_array($reservedDoc) && is_string($reservedDoc['signature'] ?? null) ? base64_decode($reservedDoc['signature'], true) : false;
$reservedPayload = is_array($reservedDoc) ? "appgo-reserved-slugs-v1
" . json_encode(['slugs' => $reservedDoc['slugs'] ?? null, 'app_switches' => (object) ($reservedDoc['app_switches'] ?? [])], JSON_UNESCAPED_SLASHES) : '';
if ($pubRaw === false || $sig === false || strlen($sig) !== SODIUM_CRYPTO_SIGN_BYTES || ! sodium_crypto_sign_verify_detached($sig, $reservedPayload, $pubRaw)) {
    fwrite(STDERR, "app/Features/reserved-slugs.json is missing from the export or does not verify: run php artisan feature:catalogue --reserve and commit it
");
    exit(1);
}
// a server owner's local signing key or a local signature never ships in our base (a local key there could sign changes to every buyer's modules)
require_once __DIR__ . '/lib/local-signing-leftovers.php';
if (($leftovers = local_signing_leftovers($target)) !== []) {
    fwrite(STDERR, "the export carries local signing files, which never ship in our base: " . implode(', ', $leftovers) . "\n");
    exit(1);
}
@unlink("{$target}/docs/API.md");
file_put_contents("{$target}/VERSION", $release . "\n");
// BUILD_SHA names the commit the archive was cut from: two copies of one release cannot be told apart by VERSION alone.
$sha = trim((string) shell_exec('git -C ' . escapeshellarg($root) . ' rev-parse HEAD 2>&1'));
if (preg_match('/^[0-9a-f]{40}$/', $sha) === 1) {
    file_put_contents("{$target}/BUILD_SHA", $sha . "\n");
}

// The source .gitignore keeps the features' published copies out of git (/public/js/*, /public/images/*) while what the base owns there is
// tracked by `git add -f`. The export has no features, so every file in those folders is the base's: drop the two lines, or a
// `git init && git add -A` on the export silently loses the panel's scripts and images.
$ignore = "{$target}/.gitignore";
$lines = preg_split('/\R/', (string) file_get_contents($ignore));
$kept = array_values(array_filter($lines, fn ($l) => ! in_array(trim($l), ['/public/js/*', '/public/images/*'], true)));
file_put_contents($ignore, implode("\n", $kept));

// VERSION is a plain release number here: the source's `export-subst` stamp (commit hash + date) and the comment that explains it go.
$attrs = "{$target}/.gitattributes";
$attrLines = preg_split('/\R/', (string) file_get_contents($attrs));
$attrKept = [];
$skipping = false;
foreach ($attrLines as $l) {
    if (str_starts_with($l, '# Deploy provenance:')) {
        $skipping = true;
    }
    if ($skipping) {
        if (trim($l) === 'VERSION export-subst') {
            $skipping = false;
        }
        continue;
    }
    $attrKept[] = $l;
}
file_put_contents($attrs, implode("\n", $attrKept));
if ($withComposer) {
    passthru('composer update wikimedia/composer-merge-plugin --no-install --no-scripts --no-interaction --working-dir=' . escapeshellarg($target), $composerCode);
    if ($composerCode !== 0) {
        fwrite(STDERR, "composer could not re-resolve the lock in {$target} (exit {$composerCode})
");
        exit(3);
    }
}
echo "exported the base to {$target} (no Modules/, empty first-party catalogue)\n";


// docs/API.md: generated from the routes the exported base registers, always. The generator boots the application, so the target gets
// what it needs for the length of the run (vendor/ if absent, a throw-away .env, an empty SQLite file) and loses it again.
$installedVendor = false;
if (! is_file("{$target}/vendor/autoload.php")) {
    passthru('composer install --no-interaction --no-scripts --no-progress --working-dir=' . escapeshellarg($target), $installCode);
    if ($installCode !== 0) {
        fwrite(STDERR, "composer install failed in {$target} (exit {$installCode}); docs/API.md was not generated\n");
        exit(2);
    }
    $installedVendor = true;
}
$envFile = "{$target}/.env";
$hadEnv = is_file($envFile);
$sqlite = "{$target}/database/export-api.sqlite";
if (! $hadEnv) {
    $env = (string) file_get_contents("{$target}/.env.example");
    $set = [
        'APP_KEY' => 'base64:' . base64_encode(random_bytes(32)),
        'APP_URL' => 'http://localhost',
        'DB_CONNECTION' => 'sqlite',
        'DB_DATABASE' => $sqlite,
        'CACHE_DRIVER' => 'file',
        'SESSION_DRIVER' => 'file',
        'QUEUE_CONNECTION' => 'sync',
    ];
    foreach ($set as $k => $v) {
        $env = preg_match("/^{$k}=.*$/m", $env) ? preg_replace("/^{$k}=.*$/m", "{$k}=" . addcslashes($v, '\$'), $env) : $env . "\n{$k}={$v}";
    }
    touch($sqlite);
    file_put_contents($envFile, $env);
}
passthru('php ' . escapeshellarg("{$target}/tools/api-reference.php") . ' --out=docs/API.md', $code);
if (! $hadEnv) {
    @unlink($envFile);
    @unlink($sqlite);
    // what booting the application left behind (the registries and cache files it writes are ignored by git, but the tree stays clean)
    foreach (['modules', 'packages', 'services'] as $cached) {
        @unlink("{$target}/bootstrap/cache/{$cached}.php");
    }
    removeTree("{$target}/storage/framework/cache/data");
}
if ($installedVendor) {
    removeTree("{$target}/vendor");
}
if ($code === 0 && ! is_file("{$target}/docs/API.md")) {
    fwrite(STDERR, "docs/API.md was not written\n");
    $code = 4;
}
exit($code);

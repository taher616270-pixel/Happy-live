<?php

declare(strict_types=1);

/**
 * The phpunit groups to leave out of a run, from the features that are really there.
 *
 * A test that needs another feature carries #[Group('needs:<Module>')] (tools/lib/test-needs.php says how a file is read). needs:browser (a test that
 * measures the panel in a real Chrome) is left out where node or Chrome/Chromium is missing, and needs:ffmpeg where ffmpeg is not on the PATH. Where the module is not
 * installed, is switched off, or is refused by the feature registry (a broken manifest, a requirement that is not there, a bad signature), the group
 * is excluded BEFORE the run, so the test is neither run nor counted as a skip (phpunit.xml has failOnSkipped on).
 *
 *   php tools/test-groups.php                  --exclude-group needs:Mall,needs:Vip      (an empty line when nothing is to be left out)
 *   php tools/test-groups.php --format=list    one group per line
 *   php tools/test-groups.php --format=json    {"installed":[...],"excluded":[...]}
 *   options: --root=<dir>   the application (default: the repository this file is in)
 *            --ask=A,B      modules to answer for besides the ones a test names in a needs: group
 *            --no-boot      do not start the application: a module is there when Modules/<X>/module.json exists and the statuses file
 *                           (--statuses=<file>, default $MODULES_STATUSES_FILE, else <root>/modules_statuses.json) switches it on; the registry's refusals are NOT seen
 *
 * The default starts the application (no database is read) and asks what the tests ask: Module::has + Module::isEnabled, which go through
 * FeatureActivator, and FeatureRegistry::make()->failed(). MODULES_STATUSES_FILE is the loader's, so a run with another statuses file is answered for.
 *
 * Use: vendor/bin/phpunit $(php tools/test-groups.php) Modules/Vip/Tests
 */
require_once __DIR__ . '/lib/test-needs.php';

$opt = ['root' => dirname(__DIR__), 'statuses' => null, 'format' => 'args', 'ask' => '', 'boot' => true];
foreach (array_slice($argv, 1) as $a) {
    if ($a === '--no-boot') {
        $opt['boot'] = false;
    } elseif (preg_match('/^--(root|statuses|format|ask)=(.*)$/', $a, $m)) {
        $opt[$m[1]] = $m[2];
    } else {
        fwrite(STDERR, "unknown argument {$a}\n");
        exit(2);
    }
}
if (! in_array($opt['format'], ['args', 'list', 'json'], true)) {
    fwrite(STDERR, "--format is args, list or json\n");
    exit(2);
}
$root = rtrim(str_replace('\\', '/', $opt['root']), '/');

$asked = [];
foreach (test_needs_files($root) as $file) {
    foreach (test_needs_scan((string) file_get_contents("{$root}/{$file}"))['declared'] as $module) {
        $asked[$module] = true;
    }
}
foreach (array_filter(explode(',', $opt['ask'])) as $module) {
    $asked[trim($module)] = true;
}
ksort($asked);

$there = null;   // module => bool
if ($opt['boot']) {
    chdir($root);
    require "{$root}/vendor/autoload.php";
    $app = require "{$root}/bootstrap/app.php";
    $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
    $refused = App\Features\FeatureRegistry::make()->failed();
    $there = fn (string $m): bool => Nwidart\Modules\Facades\Module::has($m) && Nwidart\Modules\Facades\Module::isEnabled($m) && ! isset($refused[$m]);
} else {
    $statusesFile = $opt['statuses'] ?? (getenv('MODULES_STATUSES_FILE') ?: $root . '/modules_statuses.json');
    $statuses = is_file($statusesFile) ? json_decode((string) file_get_contents($statusesFile), true) : [];
    if (! is_array($statuses)) {
        fwrite(STDERR, "{$statusesFile} is not a JSON object\n");
        exit(2);
    }
    $there = fn (string $m): bool => is_file("{$root}/Modules/{$m}/module.json") && ($statuses[$m] ?? false) === true;
}

$installed = [];
$excluded = [];
foreach (array_keys($asked) as $module) {
    // needs:browser names no module: it is there when node and Chrome/Chromium are (tools/lib/test-needs.php)
    // (REQUIRE_BROWSER_TESTS=1 keeps it in: a run that must measure fails loudly instead of leaving the tests out)
    // needs:ffmpeg and needs:flutter name no module either: each is there when its program is on the PATH
    $present = match ($module) {
        TEST_NEEDS_BROWSER => getenv('REQUIRE_BROWSER_TESTS') === '1' || test_needs_browser() !== null,
        TEST_NEEDS_FFMPEG => test_needs_ffmpeg() !== null,
        TEST_NEEDS_FLUTTER => test_needs_flutter() !== null,
        default => $there((string) $module),
    };
    $present ? $installed[] = $module : $excluded[] = "needs:{$module}";
}

echo match ($opt['format']) {
    'json' => json_encode(['installed' => $installed, 'excluded' => $excluded], JSON_UNESCAPED_SLASHES) . "\n",
    'list' => $excluded === [] ? '' : implode("\n", $excluded) . "\n",
    default => ($excluded === [] ? '' : '--exclude-group ' . implode(',', $excluded)) . "\n",
};

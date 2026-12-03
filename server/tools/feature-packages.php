<?php

declare(strict_types=1);

/**
 * php tools/feature-packages.php [project-dir]
 *
 * The image build runs this after the code is copied and before it dumps the autoloader: every Modules/<Dir>/composer.json must have its
 * packages in composer.lock, otherwise the feature fails on the server with "Class not found". Exit 1 lists the file, the line and the command.
 * Files only: no vendor, no Laravel.
 *
 * php tools/feature-packages.php --update [project-dir]
 *   For a tree that gained a module after its lock was made (a feature copied into the published base, whose lock the export stripped of the
 *   feature packages): runs `composer update <the missing packages> --no-scripts --no-interaction` in the project, then checks again. Run it
 *   BEFORE `composer install`, which refuses a merged package that the lock does not list. Nothing else is upgraded. Exit 0 when the lock is complete.
 */

require __DIR__ . '/../app/Features/FeaturePackages.php';

use App\Features\FeaturePackages;

$update = in_array('--update', $argv, true);
$argv = array_values(array_filter($argv, static fn ($a) => $a !== '--update'));
$root = rtrim(str_replace('\\', '/', $argv[1] ?? dirname(__DIR__)), '/');
if ($update && ($missing = FeaturePackages::missingFromLockInTree($root)) !== []) {
    $cmd = array_merge([getenv('COMPOSER_BIN') ?: (PHP_OS_FAMILY === 'Windows' ? 'composer.bat' : 'composer'), 'update'], $missing, ['--no-scripts', '--no-interaction']);
    fwrite(STDERR, implode(' ', $cmd) . "\n");
    $p = proc_open($cmd, [0 => STDIN, 1 => STDOUT, 2 => STDERR], $pipes, $root);
    $code = is_resource($p) ? proc_close($p) : 1;
    if ($code !== 0) {
        fwrite(STDERR, "composer update failed (exit {$code})\n");
        exit(1);
    }
}
$bad = 0;
foreach (glob($root . '/Modules/*/composer.json') ?: [] as $file) {
    $dir = dirname($file);
    foreach (FeaturePackages::missingFromLock($dir, $root . '/composer.lock') as $r) {
        fwrite(STDERR, 'Modules/' . basename($dir) . '/composer.json:' . $r['line'] . ' ' . FeaturePackages::lockMessage($r['package'], $r['constraint']) . "\n");
        $bad++;
    }
}
if (FeaturePackages::locked($root . '/composer.lock') === null) {
    fwrite(STDERR, "composer.lock is missing or unreadable in {$root}\n");
    exit(1);
}
exit($bad > 0 ? 1 : 0);

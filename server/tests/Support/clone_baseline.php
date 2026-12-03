<?php

declare(strict_types=1);

// Rewrites tests/baselines/clone-ratchet.json: for every UI file, how many of its lines sit inside a copy (see CloneScanner).
// Run it after removing duplication; the ceiling only goes down (NoCopyPasteInUiTest refuses a file that got worse).
require_once __DIR__ . '/CloneScanner.php';

use Tests\Support\CloneScanner;

$root = dirname(__DIR__, 2);
$r = CloneScanner::scan(CloneScanner::uiFiles($root), $root);
$files = [];
foreach ($r['files'] as $f => $c) {
    if ($c['cloned'] > 0) {
        $files[$f] = $c['cloned'];
    }
}
ksort($files);
$t = CloneScanner::total($r['files']);

// the ceiling only goes down: a raise is refused, a reviewer has to ask why --allow-raise
$path = $root . '/tests/baselines/clone-ratchet.json';
$old = is_file($path) ? (json_decode((string) file_get_contents($path), true) ?: []) : [];
$raises = [];
foreach ($files as $f => $cloned) {
    if ($old && $cloned > ($old['files'][$f] ?? 0)) {
        $raises[] = $f . ': ' . ($old['files'][$f] ?? 0) . ' -> ' . $cloned;
    }
}
if ($old && $t['cloned'] > ($old['totals']['cloned'] ?? PHP_INT_MAX)) {
    $raises[] = 'total cloned lines: ' . $old['totals']['cloned'] . ' -> ' . $t['cloned'];
}
if ($raises && ! in_array('--allow-raise', $argv, true)) {
    fwrite(STDERR, "Refusing to raise the copy ratchet (use the kit's component, do not move the ceiling):
  " . implode("
  ", $raises) . "
");
    exit(1);
}
file_put_contents(
    $root . '/tests/baselines/clone-ratchet.json',
    json_encode(['about' => 'Copy-paste ratchet (a feature with duplication is not shipped). Cloned lines per UI file; only goes down, a new file starts at 0. Rebuild with php tests/Support/clone_baseline.php', 'totals' => ['files' => $t['kept'] ? count($r['files']) : 0, 'kept' => $t['kept'], 'cloned' => $t['cloned'], 'ratio' => $t['ratio']], 'identical' => array_map(fn ($g) => implode(' = ', $g), $r['identical']), 'files' => $files], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n"
);
echo json_encode($t), "\n";

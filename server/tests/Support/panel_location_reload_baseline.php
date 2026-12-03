<?php

// Writes tests/baselines/panel-location-reload-ratchet.json from the working tree:
//
//     php tests/Support/panel_location_reload_baseline.php
//
// It refuses to raise a ceiling or add a file; --allow-raise overrides that, and a reviewer should ask why.
// Run it after you REDUCE the sites of a file (a location.reload() became $.pjax.reload('#pjax-container')).
// Never run it to make a failing PanelLocationReloadRatchetTest pass.

require __DIR__ . '/PanelReloadScanner.php';

$measured = \Tests\Support\PanelReloadScanner::measure();
foreach (array_keys(\Tests\Support\PanelReloadScanner::allowed()) as $allowed) {
    unset($measured[$allowed]);
}

$path = dirname(__DIR__) . '/baselines/panel-location-reload-ratchet.json';
$old = is_file($path) ? (json_decode((string) file_get_contents($path), true) ?: []) : [];

$raises = [];
foreach ($measured as $file => $count) {
    if ($old && ! isset($old['files'][$file])) {
        $raises[] = "{$file} is not in the baseline (a new file starts at zero, not at {$count})";
    } elseif ($old && $count > $old['files'][$file]) {
        $raises[] = "{$file} would go from {$old['files'][$file]} up to {$count}";
    }
}
if ($raises && ! in_array('--allow-raise', $argv, true)) {
    fwrite(STDERR, "Refusing to raise the ratchet (fix the code, do not move the ceiling):\n  " . implode("\n  ", $raises) . "\nIf this is really intended: php tests/Support/panel_location_reload_baseline.php --allow-raise\n");
    exit(1);
}

$out = [
    'about' => 'Per-file ceilings for tests/Unit/Audit/PanelLocationReloadRatchetTest: sites of location.reload( in panel files. Counts may go down, never up; the allow-list lives in tests/Support/PanelReloadScanner.php. Regenerate with: php tests/Support/panel_location_reload_baseline.php',
    'total' => array_sum($measured),
    'files' => $measured,
];

file_put_contents($path, json_encode($out, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n");

echo json_encode(['total' => $out['total'], 'files' => count($measured)]), "\n";

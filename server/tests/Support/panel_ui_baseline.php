<?php

// Writes tests/baselines/panel-ui-ratchet.json from the working tree:
//
//     php tests/Support/panel_ui_baseline.php
//
// It refuses to raise a ceiling or add a file; --allow-raise overrides that, and a reviewer should ask why.
//
// Run it after you REDUCE a count (a hardcoded colour moved to a theme token, a string wrapped in __()), so the
// lower number becomes the new ceiling. Never run it to make a failing PanelUiRatchetTest pass.

require __DIR__ . '/PanelUiScanner.php';
require __DIR__ . '/PanelUiBaseline.php';

$measured = \Tests\Support\PanelUiScanner::measure();

ksort($measured);
foreach ($measured as &$files) {
    ksort($files);
}
unset($files);

$path = dirname(__DIR__) . '/baselines/panel-ui-ratchet.json';
$old = is_file($path) ? (json_decode((string) file_get_contents($path), true) ?: []) : [];
$raises = $old ? \Tests\Support\PanelUiBaseline::raises($old, $measured) : [];
if ($raises && !in_array('--allow-raise', $argv, true)) {
    fwrite(STDERR, "Refusing to raise the ratchet (fix the code, do not move the ceiling):
  " . implode("
  ", $raises) . "
If this is really intended: php tests/Support/panel_ui_baseline.php --allow-raise
");
    exit(1);
}

$out = [
    'about' => 'Per-file ceilings for tests/Feature/Audit/PanelUiRatchetTest. Counts may go down, never up. Regenerate with: php tests/Support/panel_ui_baseline.php',
    'totals' => array_map('array_sum', $measured) + [
        'colors_markup_panel' => array_sum(array_diff_key($measured['colors_markup'], \Tests\Support\PanelUiScanner::ownPalette())),
    ],
] + $measured;

if (! is_dir(dirname($path))) {
    mkdir(dirname($path), 0777, true);
}
file_put_contents($path, json_encode($out, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n");

echo json_encode($out['totals']), "\n";

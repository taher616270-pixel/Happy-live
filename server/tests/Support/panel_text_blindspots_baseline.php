<?php

// Writes tests/baselines/panel-text-blindspots-ratchet.json from the working tree:
//
//     php tests/Support/panel_text_blindspots_baseline.php
//
// The metrics are the ones PanelUiScanner could not see (single-word titles, Box('...'), one-word Swal/toastr/confirm,
// the Swal object form, public/js). It refuses to raise a ceiling or add a file; --allow-raise overrides that.
//
// Run it after you REDUCE a count (a literal wrapped in __('...')). Never run it to make a failing
// PanelTextBlindSpotsRatchetTest pass.

require __DIR__ . '/PanelUiScanner.php';
require __DIR__ . '/PanelUiBaseline.php';
require __DIR__ . '/PanelTextBlindSpots.php';

$measured = \Tests\Support\PanelTextBlindSpots::measure();

ksort($measured);
foreach ($measured as &$files) {
    ksort($files);
}
unset($files);

$path = dirname(__DIR__) . '/baselines/panel-text-blindspots-ratchet.json';
$old = is_file($path) ? (json_decode((string) file_get_contents($path), true) ?: []) : [];
$raises = $old ? \Tests\Support\PanelUiBaseline::raises($old, $measured) : [];
if ($raises && !in_array('--allow-raise', $argv, true)) {
    fwrite(STDERR, "Refusing to raise the ratchet (fix the code, do not move the ceiling):\n  " . implode("\n  ", $raises) . "\nIf this is really intended: php tests/Support/panel_text_blindspots_baseline.php --allow-raise\n");
    exit(1);
}

$out = [
    'about' => 'Per-file ceilings for tests/Unit/Audit/PanelTextBlindSpotsRatchetTest. Counts may go down, never up. Regenerate with: php tests/Support/panel_text_blindspots_baseline.php',
    'totals' => array_map('array_sum', $measured),
] + $measured;

file_put_contents($path, json_encode($out, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n");

echo json_encode($out['totals']), "\n";

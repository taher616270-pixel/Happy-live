<?php

// Writes tests/baselines/panel-primitives-ratchet.json from the working tree:
//
//     php tests/Support/panel_primitives_baseline.php
//
// Run it after you REDUCE a count (a hand-made empty state / badge / card moved onto <x-panel.empty|badge|card>).
// It refuses to raise a ceiling or add a file; --allow-raise overrides that, and a reviewer should ask why.

require __DIR__ . '/PanelPrimitivesScanner.php';
require __DIR__ . '/PanelUiBaseline.php';

$measured = \Tests\Support\PanelPrimitivesScanner::measure();
$path = dirname(__DIR__) . '/baselines/panel-primitives-ratchet.json';
$old = is_file($path) ? (json_decode((string) file_get_contents($path), true) ?: []) : [];
unset($old['about'], $old['totals']);
$raises = $old ? \Tests\Support\PanelUiBaseline::raises($old, $measured) : [];
if ($raises && !in_array('--allow-raise', $argv, true)) {
    fwrite(STDERR, "Refusing to raise the ratchet (use the component, do not move the ceiling):\n  " . implode("\n  ", $raises) . "\nIf this is really intended: php tests/Support/panel_primitives_baseline.php --allow-raise\n");
    exit(1);
}

$out = [
    'about' => 'Per-file ceilings for tests/Unit/Audit/PanelPrimitivesRatchetTest. Counts may go down, never up. Regenerate with: php tests/Support/panel_primitives_baseline.php',
    'totals' => array_map('array_sum', $measured),
] + $measured;
file_put_contents($path, json_encode($out, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n");
echo json_encode($out['totals']), "\n";

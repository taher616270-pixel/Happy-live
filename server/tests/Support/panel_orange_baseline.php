<?php

// Writes tests/baselines/panel-orange-ratchet.json: how many orange colour literals each panel CSS file still has.
//
//     php tests/Support/panel_orange_baseline.php
//
// Run it after you REMOVE orange (a literal moved onto var(--accent) / var(--warning)). It refuses to raise a ceiling or add
// a file; --allow-raise overrides that, and a reviewer should ask why.

require __DIR__ . '/OrangeColorScanner.php';
require __DIR__ . '/PanelUiBaseline.php';

$measured = ['orange' => \Tests\Support\OrangeColorScanner::measure()];
$path = dirname(__DIR__) . '/baselines/panel-orange-ratchet.json';
$old = is_file($path) ? (json_decode((string) file_get_contents($path), true) ?: []) : [];
$reasons = $old['reasons'] ?? [];
unset($old['about'], $old['totals'], $old['reasons']);
$raises = $old ? \Tests\Support\PanelUiBaseline::raises($old, $measured) : [];
if ($raises && !in_array('--allow-raise', $argv, true)) {
    fwrite(STDERR, "Refusing to raise the orange ratchet (use a theme token, do not move the ceiling):\n  " . implode("\n  ", $raises) . "\n");
    exit(1);
}
$out = [
    'about' => 'Per-file ceilings of orange colour literals (any spelling) for tests/Unit/Audit/NoOrangeInPanelCssTest. Every file that still has some carries the reason it is allowed to (reasons); a file without a reason fails the test. Counts may go down, never up. Regenerate with: php tests/Support/panel_orange_baseline.php',
    'totals' => ['orange' => array_sum($measured['orange'])],
] + $measured + ['reasons' => array_intersect_key($reasons, $measured['orange'])];
file_put_contents($path, json_encode($out, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n");
echo json_encode($out['totals']), "\n";

<?php

// Writes tests/baselines/panel-table-ratchet.json: how many CSS rules each file still spends on a LOCAL table class.
//
//     php tests/Support/panel_table_baseline.php
//
// Run it after you REMOVE local table styling (a page moved onto `.data-table` / `.empty-table`, the one table the panel has). It refuses to
// raise a ceiling or add a file; --allow-raise overrides that, and a reviewer should ask why. Each remaining file carries a reason.

require __DIR__ . '/PanelTableScanner.php';
require __DIR__ . '/PanelUiBaseline.php';

$measured = ['tables' => \Tests\Support\PanelTableScanner::measure()];
$path = dirname(__DIR__) . '/baselines/panel-table-ratchet.json';
$old = is_file($path) ? (json_decode((string) file_get_contents($path), true) ?: []) : [];
$reasons = $old['reasons'] ?? [];
unset($old['about'], $old['totals'], $old['reasons']);
$raises = $old ? \Tests\Support\PanelUiBaseline::raises($old, $measured) : [];
if ($raises && !in_array('--allow-raise', $argv, true)) {
    fwrite(STDERR, "Refusing to raise the table ratchet (use .data-table / .empty-table, do not add a local table class):\n  " . implode("\n  ", $raises) . "\n");
    exit(1);
}
$out = [
    'about' => 'Per-file ceilings of CSS rules that style a local table class (anything table-named that is not .table*, .grid-table, or the central .data-table/.empty-table in theme-tokens). Every file that still has some carries the reason. Counts may go down, never up. Regenerate with: php tests/Support/panel_table_baseline.php',
    'totals' => ['tables' => array_sum($measured['tables'])],
] + $measured + ['reasons' => array_intersect_key($reasons, $measured['tables'])];
file_put_contents($path, json_encode($out, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n");
echo json_encode($out['totals']), "\n";

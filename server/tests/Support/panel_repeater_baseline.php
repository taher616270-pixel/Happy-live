<?php

// Writes tests/baselines/panel-repeater-ratchet.json from the working tree:
//
//     php tests/Support/panel_repeater_baseline.php
//
// It refuses to raise a ceiling or add a file; --allow-raise overrides that, and a reviewer should ask why.
// Run it after you MOVE a page onto <x-panel.repeater> (its own add-row is gone). Never run it to make a failing PanelRepeaterRatchetTest pass.

require __DIR__ . '/PanelRepeaterScanner.php';

$measured = \Tests\Support\PanelRepeaterScanner::measure();
$path = dirname(__DIR__) . '/baselines/panel-repeater-ratchet.json';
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
    fwrite(STDERR, "Refusing to raise the ratchet (use <x-panel.repeater>, do not move the ceiling):\n  " . implode("\n  ", $raises) . "\n");
    exit(1);
}

file_put_contents($path, json_encode([
    'about' => 'Per-file ceilings for tests/Feature/Admin/PanelRepeaterRatchetTest: own add-row functions, __INDEX__ row templates and BLANK_* constants outside <x-panel.repeater>. Counts may go down, never up. Regenerate with: php tests/Support/panel_repeater_baseline.php',
    'total' => array_sum($measured),
    'files' => $measured,
], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n");
echo 'wrote ' . count($measured) . " files, " . array_sum($measured) . " sites\n";

<?php

// Writes tests/baselines/upload-names-ratchet.json from the working tree:
//
//     php tests/Support/upload_names_baseline.php
//
// It refuses to raise a ceiling or add a file; --allow-raise overrides that, and a reviewer should ask why.
// Run it after you REDUCE the sites of a file. Never run it to make a failing UploadNamesRatchetTest pass.

require __DIR__ . '/UploadNameScanner.php';

$measured = \Tests\Support\UploadNameScanner::measure();
$path = dirname(__DIR__) . '/baselines/upload-names-ratchet.json';
$old = is_file($path) ? (json_decode((string) file_get_contents($path), true) ?: []) : [];

$raises = [];
foreach ($measured as $kind => $files) {
    foreach ($files as $file => $count) {
        $was = $old[$kind]['files'][$file] ?? null;
        if ($old && $was === null) {
            $raises[] = "{$kind}: {$file} is not in the baseline (a new file starts at zero, not at {$count})";
        } elseif ($old && $count > $was) {
            $raises[] = "{$kind}: {$file} would go from {$was} up to {$count}";
        }
    }
}
if ($raises && ! in_array('--allow-raise', $argv, true)) {
    fwrite(STDERR, "Refusing to raise the ratchet (fix the code, do not move the ceiling):\n  " . implode("\n  ", $raises) . "\n");
    exit(1);
}

$out = [
    'about' => 'Per-file ceilings for tests/Unit/Support/UploadNamesRatchetTest (see tests/Support/UploadNameScanner): fixed_write = a store call with a literal file name; coin_path = a literal fixed path of the coin/diamond pictures. Counts may go down, never up; a new file starts at zero. Regenerate with: php tests/Support/upload_names_baseline.php',
    'fixed_write' => ['total' => array_sum($measured['fixed_write']), 'files' => $measured['fixed_write']],
    'coin_path' => ['total' => array_sum($measured['coin_path']), 'files' => $measured['coin_path']],
];
file_put_contents($path, json_encode($out, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n");
echo "fixed_write {$out['fixed_write']['total']} in " . count($measured['fixed_write']) . " files; coin_path {$out['coin_path']['total']} in " . count($measured['coin_path']) . " files\n";

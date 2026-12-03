<?php

// Writes tests/baselines/panel-called-keys-ratchet.json from the working tree and prints the gaps:
//
//     php tests/Support/panel_called_keys_baseline.php [--report=/path/gaps.json]
//
// A "gap" is one (key, language) pair a panel file calls and the language does not really answer (missing, empty,
// array, or an untranslated copy: see PanelCalledKeys). The ceiling is per file and only goes down. The script refuses to
// raise a ceiling or add a file; --allow-raise overrides that and a reviewer should ask why.
//
// Run it after you FIX gaps (a key added to every language file). Never run it to make PanelCalledKeysRatchetTest pass.
// --report writes every gap with its file, key, language and reason, for the package owners.

require __DIR__ . '/PanelCalledKeys.php';

$measured = \Tests\Support\PanelCalledKeys::measure();
$perFile = \Tests\Support\PanelCalledKeys::gapsPerFile($measured['files']);

$byReason = $byLocale = [];
foreach ($measured['files'] as $keys) {
    foreach ($keys as $locales) {
        foreach ($locales as $locale => $why) {
            $byReason[$why] = ($byReason[$why] ?? 0) + 1;
            $byLocale[$locale] = ($byLocale[$locale] ?? 0) + 1;
        }
    }
}
ksort($byReason);
ksort($byLocale);

foreach ($argv as $arg) {
    if (str_starts_with($arg, '--report=')) {
        $rows = [];
        foreach ($measured['files'] as $file => $keys) {
            foreach ($keys as $key => $locales) {
                $rows[] = ['file' => $file, 'key' => $key, 'gaps' => $locales];
            }
        }
        file_put_contents(substr($arg, 9), json_encode($rows, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . "\n");
    }
}

$path = dirname(__DIR__) . '/baselines/panel-called-keys-ratchet.json';
$old = is_file($path) ? (json_decode((string) file_get_contents($path), true) ?: []) : [];
$raises = [];
foreach ($perFile as $file => $count) {
    if ($old && ! isset($old['files'][$file])) {
        $raises[] = "{$file} is not in the baseline (a new file starts at zero, not at {$count})";
    } elseif ($old && $count > $old['files'][$file]) {
        $raises[] = "{$file} would go from {$old['files'][$file]} up to {$count}";
    }
}
if ($raises && ! in_array('--allow-raise', $argv, true)) {
    fwrite(STDERR, "Refusing to raise the ratchet (fix the language files, do not move the ceiling):\n  " . implode("\n  ", $raises) . "\nIf this is really intended: php tests/Support/panel_called_keys_baseline.php --allow-raise\n");
    exit(1);
}

$out = [
    'about' => 'Per-file ceilings for tests/Unit/I18n/PanelCalledKeysRatchetTest: (key, language) pairs a panel file calls that the language does not really answer. Counts may go down, never up. Regenerate with: php tests/Support/panel_called_keys_baseline.php',
    'locales' => \Tests\Support\PanelCalledKeys::locales(),
    'total' => array_sum($perFile),
    'files' => $perFile,
];
file_put_contents($path, json_encode($out, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n");

echo json_encode([
    'files_scanned' => $measured['files_scanned'],
    'distinct_keys' => $measured['keys'],
    'files_with_gaps' => count($perFile),
    'gaps' => $out['total'],
    'by_reason' => $byReason,
    'by_locale' => $byLocale,
    'namespaced_calls_not_measured' => array_sum($measured['namespaced']),
]), "\n";

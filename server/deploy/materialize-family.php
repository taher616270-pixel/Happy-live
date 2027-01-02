<?php
/* Families 1.1.128 binaries travel base64 (push route is text-only) and
 * are written byte for byte before the signed module is read. The mobile
 * asset is written at app build by mobile/tools/materialize_family_assets.py
 * (and by materialize_agency_assets.py, the script the web build runs). */
$serverRoot = dirname(__DIR__);
$dir = $serverRoot . '/app/Support/FamilyBinaries';
$manifest = json_decode((string) file_get_contents($dir . '/manifest.json'), true) ?: [];
foreach ($manifest as $row) {
    if (!str_starts_with($row['path'], 'server/')) continue;
    $target = $serverRoot . '/' . substr($row['path'], strlen('server/'));
    if (is_file($target) && hash_file('sha256', $target) === $row['sha256']) continue;
    $data = base64_decode((string) file_get_contents($dir . '/' . $row['b64']), true);
    if ($data === false || hash('sha256', $data) !== $row['sha256']) {
        fwrite(STDERR, 'family binary corrupt: ' . $row['path'] . "\n");
        exit(1);
    }
    @mkdir(dirname($target), 0777, true);
    file_put_contents($target, $data);
}
echo "family binaries materialized\n";

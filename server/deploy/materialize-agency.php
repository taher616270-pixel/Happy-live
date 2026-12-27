<?php
declare(strict_types=1);
/* Agency 1.8.52 binaries travel base64 (push route is text-only) and are
 * written byte for byte (SHA-256 verified) before artisan reads the signed
 * AgencyApp module. Mobile asset paths in the manifest are skipped here;
 * mobile/tools/materialize_agency_assets.py writes those at app build. */
$serverRoot = dirname(__DIR__);
$repoRoot = dirname($serverRoot);
$dir = $serverRoot . '/app/Support/AgencyBinaries';
$manifest = json_decode((string) file_get_contents($dir . '/manifest.json'), true) ?: [];
foreach ($manifest as $row) {
    if (!str_starts_with($row['path'], 'server/')) continue;
    $target = $repoRoot . '/' . $row['path'];
    if (is_file($target) && hash_file('sha256', $target) === $row['sha256']) continue;
    $data = base64_decode((string) file_get_contents($dir . '/' . $row['b64']), true);
    if ($data === false || hash('sha256', $data) !== $row['sha256']) { fwrite(STDERR, "agency binary corrupt: {$row['path']}\n"); exit(1); }
    @mkdir(dirname($target), 0777, true);
    file_put_contents($target, $data);
}
echo "agency binaries materialized\n";

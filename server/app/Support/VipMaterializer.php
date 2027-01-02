<?php
declare(strict_types=1);
namespace App\Support;
/** Writes vip 1.1.174 server binaries from base64 before the signed
 * Vip module is read (push route is text-only). */
final class VipMaterializer
{
    public static function run(): void
    {
        $dir = base_path('app/Support/VipBinaries');
        $manifest = json_decode((string) @file_get_contents($dir . '/manifest.json'), true) ?: [];
        $changed = false;
        foreach ($manifest as $row) {
            if (!str_starts_with($row['path'], 'server/')) continue;
            // Manifest paths are repo-relative (server/...); in the
            // container the server tree is /app itself, so strip the
            // prefix instead of writing to /server/... where the
            // signed module never sees its binaries and the registry
            // refuses vip on fingerprint.
            $target = base_path(substr($row['path'], strlen('server/')));
            if (is_file($target) && hash_file('sha256', $target) === $row['sha256']) continue;
            $data = base64_decode((string) file_get_contents($dir . '/' . $row['b64']), true);
            if ($data === false || hash('sha256', $data) !== $row['sha256']) throw new \RuntimeException('vip binary corrupt: ' . $row['path']);
            @mkdir(dirname($target), 0777, true);
            file_put_contents($target, $data);
            $changed = true;
        }
        // Drop the frozen registry and cached routes only when this run
        // actually wrote a binary: either can hold the vip refusal from
        // before the folder hashed as the shipped package (same repair
        // as AgencyMaterializer).
        if ($changed) {
            foreach (glob(base_path('bootstrap/cache/features.php')) ?: [] as $cache) {
                @unlink($cache);
            }
            foreach (glob(base_path('bootstrap/cache/routes-*.php')) ?: [] as $cache) {
                @unlink($cache);
            }
        }
    }
}

<?php
declare(strict_types=1);
namespace App\Support;
/** Writes invite-code 1.4.4 server binaries from base64 before the signed
 * Invitation module is read (push route is text-only). */
final class InviteMaterializer
{
    public static function run(): void
    {
        $dir = base_path('app/Support/InviteBinaries');
        $manifest = json_decode((string) @file_get_contents($dir . '/manifest.json'), true) ?: [];
        $changed = false;
        foreach ($manifest as $row) {
            if (!str_starts_with($row['path'], 'server/')) continue;
            $target = base_path(substr($row['path'], strlen('server/')));
            if (is_file($target) && hash_file('sha256', $target) === $row['sha256']) continue;
            $data = base64_decode((string) file_get_contents($dir . '/' . $row['b64']), true);
            if ($data === false || hash('sha256', $data) !== $row['sha256']) throw new \RuntimeException('invite binary corrupt: ' . $row['path']);
            @mkdir(dirname($target), 0777, true);
            file_put_contents($target, $data);
            $changed = true;
        }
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

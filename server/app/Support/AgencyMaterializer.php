<?php
declare(strict_types=1);
namespace App\Support;
/** Writes agency 1.8.52 server binaries from base64 before the signed
 * AgencyApp module is read (push route is text-only). */
final class AgencyMaterializer
{
    public static function run(): void
    {
        $dir = base_path('app/Support/AgencyBinaries');
        $manifest = json_decode((string) @file_get_contents($dir . '/manifest.json'), true) ?: [];
        $changed = false;
        foreach ($manifest as $row) {
            if (!str_starts_with($row['path'], 'server/')) continue;
            $target = dirname(base_path()) . '/' . $row['path'];
            if (is_file($target) && hash_file('sha256', $target) === $row['sha256']) continue;
            $data = base64_decode((string) file_get_contents($dir . '/' . $row['b64']), true);
            if ($data === false || hash('sha256', $data) !== $row['sha256']) throw new \RuntimeException('agency binary corrupt: ' . $row['path']);
            @mkdir(dirname($target), 0777, true);
            file_put_contents($target, $data);
            $changed = true;
        }
        // Drop the frozen registry and cached routes only when this run
        // actually wrote a binary: either can hold the agencies refusal
        // from before the folder hashed as the shipped package, and both
        // are trusted without a rescan while they exist (same repair as
        // VoiceRoomsMaterializer). Dropping them at every boot left no
        // frozen registry once installs skip by database state, so every
        // request rescanned every module folder (panel 502).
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

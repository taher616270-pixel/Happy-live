<?php

declare(strict_types=1);

namespace App\Support;

/**
 * Materialize the voice rooms 1.5.251 binary assets and prune the module
 * folder to exactly the shipped package, in-process.
 *
 * The module is signed: its folder hash must match signature.json or the
 * feature registry refuses it and every rooms route answers 404. The push
 * route is text-only, so five binaries travel base64 in
 * deploy/voice-rooms-binaries and are written here byte for byte
 * (SHA-256 verified). A deploy that overlays the old folder also leaves
 * files the package no longer ships; those break the hash the same way,
 * so anything under Modules/VoiceRooms that files.json does not name is
 * removed.
 *
 * This used to run only as a standalone script reached through exec()
 * (from migrate and from the background install script). On the live host
 * that exec never landed: the folder stayed un-materialized, the registry
 * kept refusing voice_rooms, and the rooms tab stayed gone while every
 * deploy reported success. Running it in-process removes that dependency;
 * deploy/materialize-voice-rooms.php stays as the pre-boot wrapper.
 *
 * The frozen registry is dropped here too: bootstrap/cache/features.php
 * can hold the refusal frozen before the binaries landed, and readCache
 * trusts it whenever the module switches match, so no later boot ever
 * rescans the repaired folder. The cached routes go with it for the same
 * reason. Both are rebuilt by the next boot / feature:cache.
 *
 * Idempotent. Returns the lines a caller may log and whether anything failed.
 */
final class VoiceRoomsMaterializer
{
    /** @return array{failed: bool, lines: list<string>} */
    public static function run(?string $serverRoot = null): array
    {
        $serverRoot ??= base_path();
        $binariesDir = $serverRoot . '/app/Support/VoiceRoomsBinaries';
        $moduleDir = $serverRoot . '/Modules/VoiceRooms';
        $failed = false;
        $changed = false;
        $lines = [];

        $manifest = json_decode((string) @file_get_contents($binariesDir . '/manifest.json'), true);
        foreach (is_array($manifest) ? $manifest : [] as $entry) {
            $data = base64_decode((string) @file_get_contents($serverRoot . '/' . $entry['data']));
            if (hash('sha256', $data) !== $entry['sha256']) {
                $lines[] = "voice-rooms binary sha mismatch: {$entry['path']}";
                $failed = true;
                continue;
            }
            $targets = [$serverRoot . '/' . $entry['path']];
            // The shipped default room background is served from public/;
            // publish the same verified bytes there directly so it answers
            // even when the feature:assets step never runs.
            if (str_contains($entry['path'], '/images/room-defaults/')) {
                $targets[] = $serverRoot . '/public/images/room-defaults/' . basename($entry['path']);
            }
            foreach ($targets as $target) {
                if (! is_dir(dirname($target))) {
                    mkdir(dirname($target), 0775, true);
                }
                if (! is_file($target) || file_get_contents($target) !== $data) {
                    $changed = true;
                    if (file_put_contents($target, $data) === false) {
                        $lines[] = "voice-rooms binary write failed: {$target}";
                        $failed = true;
                    }
                }
            }
        }

        // The mic pictures ship as plain files in the module (mic-defaults,
        // not room-defaults); publish them next to the background.
        foreach (['seat.png', 'lock_seat.png'] as $mic) {
            $src = $moduleDir . '/Resources/public/images/mic-defaults/' . $mic;
            foreach (['/public/images/room-defaults/', '/public/images/mic-defaults/'] as $publicDir) {
                $dst = $serverRoot . $publicDir . $mic;
                if (is_file($src) && (! is_file($dst) || file_get_contents($dst) !== file_get_contents($src))) {
                    if (! is_dir(dirname($dst))) {
                        mkdir(dirname($dst), 0775, true);
                    }
                    @copy($src, $dst);
                }
            }
        }

        $expected = json_decode((string) @file_get_contents($binariesDir . '/files.json'), true);
        if (is_array($expected) && is_dir($moduleDir)) {
            $keep = array_flip($expected);
            $it = new \RecursiveIteratorIterator(
                new \RecursiveDirectoryIterator($moduleDir, \FilesystemIterator::SKIP_DOTS),
                \RecursiveIteratorIterator::CHILD_FIRST
            );
            foreach ($it as $entry) {
                $rel = str_replace('\\', '/', substr($entry->getPathname(), strlen($moduleDir) + 1));
                if ($entry->isDir()) {
                    @rmdir($entry->getPathname()); // only succeeds once empty
                    continue;
                }
                if (! isset($keep[$rel])) {
                    $changed = true;
                    unlink($entry->getPathname());
                    $lines[] = "voice-rooms prune: {$rel}";
                }
            }
        }

        // Drop the frozen registry and cached routes only when this run
        // actually repaired the folder: either can hold the rooms refusal
        // from before the repair, and both are trusted without a rescan
        // while they exist. Dropping them on every migrate (this runs at
        // every boot) left no frozen registry at all once the install
        // script started skipping by database state, so every request on
        // the single Octane worker rescanned and rehashed every module
        // folder and the panel queued into 502.
        if ($changed) {
            foreach (glob($serverRoot . '/bootstrap/cache/features.php') ?: [] as $cache) {
                @unlink($cache);
                $lines[] = "voice-rooms dropped frozen registry: {$cache}";
            }
            foreach (glob($serverRoot . '/bootstrap/cache/routes-*.php') ?: [] as $cache) {
                @unlink($cache);
                $lines[] = "voice-rooms dropped cached routes: {$cache}";
            }
        }

        $lines[] = '=== voice rooms binaries materialized';

        return ['failed' => $failed, 'lines' => $lines];
    }
}

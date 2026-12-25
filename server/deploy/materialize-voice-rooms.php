<?php

declare(strict_types=1);

/*
 * Materialize the voice rooms 1.5.251 binary assets and prune the module
 * folder to exactly the shipped package, BEFORE Octane boots.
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
 * This used to run only inside the background install script, after the
 * web server had already booted with the un-materialized folder: Octane
 * workers held the refusal and the rooms stayed 404 until a reload that
 * the marker-skip path never reached. SyncingMigrateCommand now runs
 * this before migrate (the start command runs migrate before Octane),
 * and the install script keeps calling it for the health-triggered path.
 *
 * The frozen registry is dropped here too: bootstrap/cache/features.php
 * can hold the refusal frozen before the binaries landed, and readCache
 * trusts it whenever the module switches match, so no later boot ever
 * rescans the repaired folder and the rooms tab stays gone. The cached
 * routes go with it for the same reason. Both are rebuilt by the next
 * boot / feature:cache in the install script.
 *
 * Standalone on purpose: no framework, paths relative to this file, so
 * it can run before the app boots. Idempotent.
 */

$serverRoot = dirname(__DIR__);
$binariesDir = $serverRoot . '/app/Support/VoiceRoomsBinaries';
$moduleDir = $serverRoot . '/Modules/VoiceRooms';
$failed = false;

$manifest = json_decode((string) @file_get_contents($binariesDir . '/manifest.json'), true);
foreach (is_array($manifest) ? $manifest : [] as $entry) {
    $data = base64_decode((string) @file_get_contents($serverRoot . '/' . $entry['data']));
    if (hash('sha256', $data) !== $entry['sha256']) {
        fwrite(STDERR, "voice-rooms binary sha mismatch: {$entry['path']}\n");
        $failed = true;
        continue;
    }
    $targets = [$serverRoot . '/' . $entry['path']];
    // The shipped default room background is served from public/; publish
    // the same verified bytes there directly so it answers even when the
    // feature:assets step is skipped by an old install marker.
    if (str_contains($entry['path'], '/images/room-defaults/')) {
        $targets[] = $serverRoot . '/public/images/room-defaults/' . basename($entry['path']);
    }
    foreach ($targets as $target) {
        if (! is_dir(dirname($target))) {
            mkdir(dirname($target), 0775, true);
        }
        if (! is_file($target) || file_get_contents($target) !== $data) {
            if (file_put_contents($target, $data) === false) {
                fwrite(STDERR, "voice-rooms binary write failed: {$target}\n");
                $failed = true;
            }
        }
    }
}

// The mic pictures ship as plain files in the module (mic-defaults, not
// room-defaults); publish them next to the background the same way.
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
    $it = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($moduleDir, FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::CHILD_FIRST
    );
    foreach ($it as $entry) {
        $rel = str_replace('\\', '/', substr($entry->getPathname(), strlen($moduleDir) + 1));
        if ($entry->isDir()) {
            @rmdir($entry->getPathname()); // only succeeds once empty
            continue;
        }
        if (! isset($keep[$rel])) {
            unlink($entry->getPathname());
            echo "voice-rooms prune: {$rel}\n";
        }
    }
}

// Drop the frozen registry and cached routes: either can hold the rooms
// refusal from before the folder was repaired, and both are trusted
// without a rescan while they exist.
foreach (glob($serverRoot . '/bootstrap/cache/features.php') ?: [] as $cache) {
    @unlink($cache);
    echo "voice-rooms dropped frozen registry: {$cache}\n";
}
foreach (glob($serverRoot . '/bootstrap/cache/routes-*.php') ?: [] as $cache) {
    @unlink($cache);
    echo "voice-rooms dropped cached routes: {$cache}\n";
}

echo "=== voice rooms binaries materialized\n";
exit($failed ? 1 : 0);

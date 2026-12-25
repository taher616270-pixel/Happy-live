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
 * Standalone on purpose: no framework, paths relative to this file, so
 * it can run before the app boots. Idempotent.
 */

$serverRoot = dirname(__DIR__);
$binariesDir = __DIR__ . '/voice-rooms-binaries';
$moduleDir = $serverRoot . '/Modules/VoiceRooms';

$manifest = json_decode((string) @file_get_contents($binariesDir . '/manifest.json'), true);
foreach (is_array($manifest) ? $manifest : [] as $entry) {
    $data = base64_decode((string) @file_get_contents($serverRoot . '/' . $entry['data']));
    if (hash('sha256', $data) !== $entry['sha256']) {
        fwrite(STDERR, "voice-rooms binary sha mismatch: {$entry['path']}\n");
        continue;
    }
    $target = $serverRoot . '/' . $entry['path'];
    if (! is_dir(dirname($target))) {
        mkdir(dirname($target), 0775, true);
    }
    if (! is_file($target) || file_get_contents($target) !== $data) {
        file_put_contents($target, $data);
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

echo "=== voice rooms binaries materialized\n";

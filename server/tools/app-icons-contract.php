<?php

declare(strict_types=1);

/**
 * Writes docs/app-icons.json, the contract of the app icons the panel may replace (App\Support\AppIconsContract). Run after a feature's
 * slots.app_icons or one of its default files changed; the app repo copies the file as its reference.
 */
$root = dirname(__DIR__);
require $root . '/vendor/autoload.php';

file_put_contents($root . '/' . \App\Support\AppIconsContract::FILE, \App\Support\AppIconsContract::render(\App\Support\AppIconsContract::build($root)));
fwrite(STDOUT, 'wrote ' . \App\Support\AppIconsContract::FILE . PHP_EOL);

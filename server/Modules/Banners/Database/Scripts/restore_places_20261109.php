<?php

/**
 * Puts back the banner places the migration 2026_11_09_100000 moved, from its two backup tables (see Modules\Banners\Support\PlacesRestore).
 * Run from the project root, with the database of the server in the environment:
 *
 *   php Modules/Banners/Database/Scripts/restore_places_20261109.php           (dry run: says what it would put back)
 *   php Modules/Banners/Database/Scripts/restore_places_20261109.php --apply   (puts it back)
 *
 * A banner or a request made after the migration is not touched, the backups stay, and a second run changes nothing.
 */

use Illuminate\Contracts\Console\Kernel;
use Modules\Banners\Support\PlacesRestore;

require dirname(__DIR__, 4) . '/vendor/autoload.php';
$app = require dirname(__DIR__, 4) . '/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

$apply = in_array('--apply', $argv ?? [], true);
$done = PlacesRestore::run($apply);

echo ($apply ? 'restored' : 'dry run, would restore') . ': ' . json_encode($done) . PHP_EOL;

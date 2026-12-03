<?php

declare(strict_types=1);

// Writes resources/kit-library/usage.json: where every piece of the panel UI kit is used (the Kit Library page shows it). Run it after a screen starts
// or stops using a piece (the file is not in the repository: KitLibrary::usage() writes it when it is missing).
//
// php tools/panel-assets/kit-usage.php

$root = dirname(__DIR__, 2);
require $root . '/vendor/autoload.php';
$app = require $root . '/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use App\Admin\Support\KitLibrary;
use App\Admin\Support\KitUsage;

$pieces = KitUsage::scan($root, KitLibrary::components(), KitLibrary::patternClasses());
$json = json_encode(['about' => 'Where the panel UI kit is used: a scan of the views at build time. Rebuild with php tools/panel-assets/kit-usage.php', 'pieces' => $pieces], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
file_put_contents($root . '/resources/kit-library/usage.json', $json . "\n");

$unused = array_keys(array_filter($pieces, fn ($p) => $p['count'] === 0));
echo count($pieces), " pieces, ", count($unused), " unused", $unused ? ': ' . implode(', ', $unused) : '', "\n";

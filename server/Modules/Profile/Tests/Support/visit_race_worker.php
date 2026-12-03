<?php

declare(strict_types=1);

/**
 * One of two processes that open the same profile at the same moment (VisitsRaceTest): it boots the application, waits for the start
 * file, then records its visit. argv: visitor id, profile owner id, start file, done file.
 */
$root = dirname(__DIR__, 4);
require $root . '/vendor/autoload.php';
$app = require $root . '/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

[, $visitorId, $ownerId, $startFile, $doneFile] = $argv;
$visitor = App\Models\User::query()->findOrFail((int) $visitorId);
$owner = App\Models\User::query()->findOrFail((int) $ownerId);

$until = microtime(true) + 60;
while (! is_file($startFile) && microtime(true) < $until) {
    usleep(200);
}

try {
    app(Modules\Profile\Social\Api\ProfileVisits::class)->recordVisit($visitor, $owner);
    file_put_contents($doneFile, 'ok');
} catch (Throwable $e) {
    file_put_contents($doneFile, 'error: ' . $e->getMessage());
}

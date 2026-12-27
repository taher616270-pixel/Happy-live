<?php

/**
 * One side of "two hosts leave the mic in the same moment" (see Modules\AgencyApp\Tests\Feature\VoiceRooms\MicCloseCountsEverySecondTest). A real process.
 *
 *   php close_timer_worker.php <userId>
 */
$root = dirname(__DIR__, 4);
chdir($root);
require $root . '/vendor/autoload.php';
$app = require $root . '/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

[$self, $userId] = $argv;
Tests\Support\TwoProcessRace::arrive();

try {
    $hours = app(Modules\VoiceRooms\Contracts\HostingHours::class)->closeTodayTimer((int) $userId);
    echo 'ok ' . var_export($hours, true) . "\n";
} catch (Throwable $e) {
    echo get_class($e) . ': ' . substr($e->getMessage(), 0, 200) . "\n";
}

<?php

/**
 * One side of a mic-hours race (see Modules\VoiceRooms\Tests\Feature\MicHoursRaceTest). A real process, released by TwoProcessRace.
 *
 *   php mic_race_worker.php close <userId>     - the user's session ends (leave-mic, the stream webhook, leaving the room: all one closer)
 *   php mic_race_worker.php publish <userId>   - the engine's `track_published` AUDIO webhook of that user
 */
$root = dirname(__DIR__, 4);
chdir($root);
require $root . '/vendor/autoload.php';
$app = require $root . '/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

[$self, $action, $userId] = $argv;
Tests\Support\TwoProcessRace::arrive();

try {
    if ($action === 'close') {
        Modules\VoiceRooms\Services\MicDayTimer::calcTime((int) $userId);
    }
    if ($action === 'publish') {
        $controller = app(Modules\VoiceRooms\Http\Controllers\Api\V1\UtdStreamWebhookController::class);
        $method = new ReflectionMethod($controller, 'handleTrackPublished');
        $method->setAccessible(true);
        $method->invoke($controller, ['participant' => ['identity' => (string) $userId], 'track' => ['type' => 0], 'room' => ['name' => '1']]);
    }
    echo "ok\n";
} catch (Throwable $e) {
    echo get_class($e) . ': ' . substr($e->getMessage(), 0, 160) . "\n";
}

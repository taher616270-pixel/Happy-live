<?php

/**
 * One side of a special message race (see Modules\VoiceRooms\Tests\Feature\SpecialMessage\SpecialMessageRaceTest). A real process, released by
 * TwoProcessRace.
 *
 *   php special_message_race_worker.php <userId> <roomId>         - the user sends one special message in the room
 *   php special_message_race_worker.php <userId> <roomId> <key>   - the same, under this client key; says how many broadcasts this side queued
 */
$root = dirname(__DIR__, 4);
chdir($root);
require $root . '/vendor/autoload.php';
$app = require $root . '/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

[$self, $userId, $roomId] = $argv;
Illuminate\Support\Facades\Queue::fake();
$user = App\Models\User::query()->findOrFail((int) $userId);
Tests\Support\TwoProcessRace::arrive();

try {
    app(Modules\VoiceRooms\SpecialMessage\SpecialMessageService::class)->send($user, ['room_id' => (int) $roomId, 'message' => 'qa-race'], $argv[3] ?? null);
    $flown = Illuminate\Support\Facades\Queue::pushed(Modules\VoiceRooms\Jobs\AllOpeningRoomsZegoRequest::class)->count();
    echo isset($argv[3]) ? "sent {$flown}\n" : "sent\n";
} catch (Modules\Wallet\Exceptions\NotInfMoneyException $e) {
    echo "refused\n";
} catch (Throwable $e) {
    echo get_class($e) . ': ' . substr($e->getMessage(), 0, 160) . "\n";
}

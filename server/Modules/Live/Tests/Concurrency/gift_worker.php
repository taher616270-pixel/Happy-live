<?php
/**
 * One of several processes sending gifts to the same live stream at once (Modules/Live/Tests/Feature/LiveGiftRoomsTest).
 *
 * Usage: php gift_worker.php <database> <streamId> <gifts> <amount>
 * Half of the gifts take the normal send (find + addSession), half the lucky one (incrementSession). Prints "DONE <n>".
 */
$_SERVER['CACHE_DRIVER'] = $_ENV['CACHE_DRIVER'] = 'array';
putenv('CACHE_DRIVER=array');

require __DIR__ . '/../../../../vendor/autoload.php';

$app = require __DIR__ . '/../../../../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

[$database, $streamId, $gifts, $amount] = array_slice($argv, 1);
config(['database.connections.mysql.database' => $database]);
Illuminate\Support\Facades\DB::purge('mysql');

$rooms = app(Modules\VoiceRooms\Gifts\Support\GiftRooms::class);
for ($i = 0; $i < (int) $gifts; $i++) {
    if ($i % 2 === 0) {
        $room = $rooms->find(null, (int) $streamId, 'live');
        $rooms->addSession($room, (int) $amount);
    } else {
        $rooms->incrementSession((int) $streamId, (int) $amount, 'live');
    }
}
echo 'DONE ' . $gifts . "\n";

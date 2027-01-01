<?php

// Worker for SendVipTwiceRaceTest: one PHP PROCESS that sends one users_vips row to one person through VipService::sendVip.
// It stops at the gate right AFTER the first (unlocked) read of the row, so both processes have passed the first check before either writes.
//   php send_vip_race_worker.php <senderId> <userVipId> <toUserId> <barrier>
// Prints "ok" or "EXC <class>" as its last line.

$root = dirname(__DIR__, 4);
chdir($root);
require $root . '/vendor/autoload.php';
$app = require $root . '/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

[$self, $senderId, $rowId, $toId] = $argv;

$sender = App\Models\User::findOrFail((int) $senderId);
$once = false;
Modules\Vip\Entities\UserVip::retrieved(function () use (&$once) {
    if (! $once) {
        $once = true;
        Tests\Support\TwoProcessRace::arrive();
    }
});

$request = Illuminate\Http\Request::create('/x', 'POST', ['vip_id' => (int) $rowId, 'to_user_id' => (int) $toId]);
$request->setUserResolver(fn () => $sender);

try {
    app(Modules\Vip\Services\Api\VipService::class)->sendVip($request);
    echo "ok\n";
} catch (\Throwable $e) {
    echo 'EXC ' . get_class($e) . "\n";
}

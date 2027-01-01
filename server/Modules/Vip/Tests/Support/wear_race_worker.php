<?php

// Worker for WearRaceTest: one PHP PROCESS that waits at a barrier file, then runs ONE wear-side action.
//   php wear_race_worker.php <userId> <action: wear|unwear|deactivate|sendvip> <arg> <barrierFile>
// Prints "ok" or "EXC <class>: <message>" as its last line.

error_reporting(0);
ini_set('display_errors', '0');

$root = dirname(__DIR__, 4);
chdir($root);
require $root . '/vendor/autoload.php';
$app = require $root . '/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

[$self, $userId, $action, $arg, $barrier] = $argv;

$deadline = microtime(true) + 30;
while (! file_exists($barrier) && microtime(true) < $deadline) {
    usleep(200);
}

try {
    $user = App\Models\User::findOrFail((int) $userId);
    $wear = app(Modules\Mall\Services\Wear\WearService::class);
    switch ($action) {
        case 'wear':
            $wear->wear($user, Modules\Mall\Models\Pack::findOrFail((int) $arg), Modules\Mall\Services\Wear\WearSource::Bag);
            break;
        case 'unwear':
            $wear->unwear($user, Modules\Mall\Models\Pack::findOrFail((int) $arg), Modules\Mall\Services\Wear\WearSource::Bag);
            break;
        case 'deactivate':
            Modules\Vip\Helpers\VipCommon::deactivateVip(Modules\Vip\Entities\UserVip::findOrFail((int) $arg));
            break;
        case 'activate':
            Modules\Vip\Helpers\VipCommon::handleVipActivation(Modules\Vip\Entities\UserVip::findOrFail((int) $arg));
            break;
        case 'sendvip':   // arg = "<users_vips.id>:<receiver uid>": the owner hands the subscription (and its staged items) to someone else
            [$vipId, $toUid] = explode(':', $arg);
            $req = Illuminate\Http\Request::create('/x', 'POST', ['vip_id' => (int) $vipId, 'user_id' => $toUid]);
            $req->setUserResolver(fn () => $user);
            app(Modules\Vip\Services\Api\VipService::class)->sendVip($req);
            break;
    }
    echo "ok\n";
} catch (\Throwable $e) {
    echo 'EXC ' . (new ReflectionClass($e))->getShortName() . ': ' . substr($e->getMessage(), 0, 80) . "\n";
}

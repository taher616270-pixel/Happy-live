<?php

// Worker for FamilyRaceProcessesTest: a separate PHP PROCESS that boots the application and plays one family request the way a
// web worker does. Not a test and not loaded by PHPUnit.
//   php family_race_worker.php <create|accept> <go file> <json payload>
// It says it is booted, waits for the go file, runs, and prints one line: RESULT {"ok":bool,"error":string}

error_reporting(E_ALL & ~E_DEPRECATED & ~E_USER_DEPRECATED);
ini_set('display_errors', '0');

$root = dirname(__DIR__, 4);
require $root . '/vendor/autoload.php';

[$self, $scenario, $go, $json] = $argv;
$payload = json_decode($json, true);

$app = require $root . '/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
Illuminate\Support\Facades\Http::fake();

// The test account may not read InnoDB's lock tables, so the worker says itself when it is inside a statement that can wait on a row:
// a locking read or an UPDATE leaves an `inflight` file when it is sent and removes it when the statement returns. A file that stays is a
// worker standing on a lock.
$inflight = $go . '.inflight.' . getmypid();
Illuminate\Support\Facades\DB::beforeExecuting(function ($sql) use ($inflight) {
    $sql = strtolower(ltrim($sql));
    if (str_contains($sql, 'for update') || str_starts_with($sql, 'update ')) {
        touch($inflight);
    }
});
Illuminate\Support\Facades\DB::listen(function () use ($inflight) {
    @unlink($inflight);
});

touch($go . '.ready.' . getmypid());
$giveUpAt = microtime(true) + 90;
while (! file_exists($go)) {
    if (microtime(true) > $giveUpAt) {
        exit(3); // the test died before releasing us: do not stay behind as an orphan
    }
    usleep(500);
}

$result = ['ok' => false, 'error' => 'not run'];
try {
    if ($scenario === 'create') {
        $user = App\Models\User::findOrFail($payload['user_id']);
        $request = Illuminate\Http\Request::create('/', 'POST', ['name' => 'race-' . getmypid(), 'introduce' => 'x', 'notice' => 'y']);
        $request->setUserResolver(fn () => $user);
        app(Modules\Family\Services\FamilyService::class)->create($user, $request, $payload['price']);
    } else {
        // the controller (FamilyController::RequestFamilyAction) opens its transaction BEFORE the service reads anything
        $auth = App\Models\User::findOrFail($payload['auth_id']);
        $request = Illuminate\Http\Request::create('/', 'POST', ['req_id' => $payload['req_id'], 'status' => 1]);
        // MySQL's default, the isolation the product runs on: a test database set to READ COMMITTED would hide the snapshot
        Illuminate\Support\Facades\DB::statement('SET SESSION TRANSACTION ISOLATION LEVEL REPEATABLE READ');
        Illuminate\Support\Facades\DB::beginTransaction();
        app(Modules\Family\Services\FamilyService::class)->actionRequest($request, $auth);
        Illuminate\Support\Facades\DB::commit();
    }
    $result = ['ok' => true, 'error' => ''];
} catch (Throwable $e) {
    while (Illuminate\Support\Facades\DB::transactionLevel() > 0) {
        Illuminate\Support\Facades\DB::rollBack();
    }
    $result = ['ok' => false, 'error' => $e->getMessage()];
}

echo "\nRESULT " . json_encode($result) . "\n";
